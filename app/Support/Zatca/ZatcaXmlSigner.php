<?php

declare(strict_types=1);

namespace App\Support\Zatca;

use DOMDocument;
use DOMElement;
use DOMXPath;
use InvalidArgumentException;
use RuntimeException;

class ZatcaXmlSigner
{
    private const NS_INVOICE = 'urn:oasis:names:specification:ubl:schema:xsd:Invoice-2';
    private const NS_CAC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2';
    private const NS_CBC = 'urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2';
    private const NS_EXT = 'urn:oasis:names:specification:ubl:schema:xsd:CommonExtensionComponents-2';
    private const NS_SIG = 'urn:oasis:names:specification:ubl:schema:xsd:CommonSignatureComponents-2';
    private const NS_SAC = 'urn:oasis:names:specification:ubl:schema:xsd:SignatureAggregateComponents-2';
    private const NS_SBC = 'urn:oasis:names:specification:ubl:schema:xsd:SignatureBasicComponents-2';
    private const NS_DS = 'http://www.w3.org/2000/09/xmldsig#';
    private const NS_XADES = 'http://uri.etsi.org/01903/v1.3.2#';

    private const ALG_C14N11 = 'http://www.w3.org/2006/12/xml-c14n11';
    private const ALG_ECDSA_SHA256 = 'http://www.w3.org/2001/04/xmldsig-more#ecdsa-sha256';
    private const ALG_SHA256 = 'http://www.w3.org/2001/04/xmlenc#sha256';
    private const ALG_XPATH = 'http://www.w3.org/TR/1999/REC-xpath-19991116';

    public function __construct(
        private readonly ZatcaUblXmlBuilder $xmlBuilder,
        private readonly ZatcaTlvEncoder $tlvEncoder,
    ) {
    }

    /**
     * Sign a ZATCA UBL 2.1 XML invoice with XMLDSig (XAdES-BES) inside UBLExtensions,
     * attach cac:Signature, and upgrade the embedded QR TLV to Phase 2 (Tags 1–9).
     *
     * @return array{
     *     signed_xml: string,
     *     invoice_hash: string,
     *     signature_value: string,
     *     signed_properties_hash: string,
     *     cert_hash: string,
     *     qr_tlv_base64: string,
     *     signing_time: string
     * }
     */
    public function sign(
        string $unsignedXml,
        string $privateKeyPem,
        string $certificateOrCsid,
        ?string $signingTime = null,
    ): array {
        $certPem = $this->normalizeCertificateToPem($certificateOrCsid);
        $x509 = @openssl_x509_read($certPem);
        if ($x509 === false) {
            throw new InvalidArgumentException('Invalid X.509 certificate / CSID provided for ZATCA XML signing.');
        }

        $privateKey = @openssl_pkey_get_private($privateKeyPem);
        if ($privateKey === false) {
            throw new InvalidArgumentException('Invalid ECDSA private key PEM provided for ZATCA XML signing.');
        }

        $certParsed = openssl_x509_parse($x509);
        if ($certParsed === false) {
            throw new RuntimeException('Unable to parse X.509 certificate metadata.');
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        $dom->formatOutput = true;
        if (! @$dom->loadXML($unsignedXml) || ! $dom->documentElement) {
            throw new InvalidArgumentException('Invalid UBL XML document provided for signing.');
        }

        $root = $dom->documentElement;
        $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ext', self::NS_EXT);

        // Remove any prior signature/extension nodes before re-signing
        $this->removeExistingSignatureNodes($dom);

        // 1. Canonical invoice hash (excluding UBLExtensions, cac:Signature, and QR)
        $invoiceHash = $this->xmlBuilder->computeInvoiceHash($dom);

        // 2. Certificate metadata & ZATCA CertDigest = base64(hex(sha256(clean_base64_cert)))
        $certBase64Clean = $this->extractPemBody($certPem);
        $certDer = base64_decode($certBase64Clean, true);
        if ($certDer === false || $certDer === '') {
            throw new RuntimeException('Failed to decode X.509 certificate DER bytes.');
        }
        $certHash = base64_encode(hash('sha256', $certBase64Clean, false));
        $issuerName = $this->formatIssuerName($certParsed['issuer'] ?? []);
        $serialNumber = $this->extractDecimalSerialNumber($certParsed);
        $signingTimeUtc = $signingTime ?? now()->utc()->format('Y-m-d\TH:i:s\Z');

        // 3. Build UBLExtensions -> UBLDocumentSignatures -> ds:Signature
        $ublExtensions = $dom->createElementNS(self::NS_EXT, 'ext:UBLExtensions');
        $ublExtension = $dom->createElementNS(self::NS_EXT, 'ext:UBLExtension');
        $extUri = $dom->createElementNS(self::NS_EXT, 'ext:ExtensionURI', 'urn:oasis:names:specification:ubl:dsig:enveloped:xades');
        $extContent = $dom->createElementNS(self::NS_EXT, 'ext:ExtensionContent');

        $docSigs = $dom->createElementNS(self::NS_SIG, 'sig:UBLDocumentSignatures');
        $docSigs->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:sac', self::NS_SAC);
        $docSigs->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:sbc', self::NS_SBC);

        $sigInfo = $dom->createElementNS(self::NS_SAC, 'sac:SignatureInformation');
        $sigInfo->appendChild($dom->createElementNS(self::NS_CBC, 'cbc:ID', 'urn:oasis:names:specification:ubl:signature:1'));
        $sigInfo->appendChild($dom->createElementNS(self::NS_SBC, 'sbc:ReferencedSignatureID', 'urn:oasis:names:specification:ubl:signature:Invoice'));

        $signature = $dom->createElementNS(self::NS_DS, 'ds:Signature');
        $signature->setAttribute('Id', 'signature');

        // Build ds:Object -> xades:QualifyingProperties -> xades:SignedProperties first so we can hash it
        $dsObject = $dom->createElementNS(self::NS_DS, 'ds:Object');
        $qualifyingProps = $dom->createElementNS(self::NS_XADES, 'xades:QualifyingProperties');
        $qualifyingProps->setAttribute('Target', 'signature');

        $signedProps = $dom->createElementNS(self::NS_XADES, 'xades:SignedProperties');
        $signedProps->setAttribute('Id', 'xadesSignedProperties');

        $signedSigProps = $dom->createElementNS(self::NS_XADES, 'xades:SignedSignatureProperties');
        $signedSigProps->appendChild($dom->createElementNS(self::NS_XADES, 'xades:SigningTime', $signingTimeUtc));

        $signingCert = $dom->createElementNS(self::NS_XADES, 'xades:SigningCertificate');
        $certNode = $dom->createElementNS(self::NS_XADES, 'xades:Cert');

        $certDigest = $dom->createElementNS(self::NS_XADES, 'xades:CertDigest');
        $certDigestMethod = $dom->createElementNS(self::NS_DS, 'ds:DigestMethod');
        $certDigestMethod->setAttribute('Algorithm', self::ALG_SHA256);
        $certDigest->appendChild($certDigestMethod);
        $certDigest->appendChild($dom->createElementNS(self::NS_DS, 'ds:DigestValue', $certHash));

        $issuerSerial = $dom->createElementNS(self::NS_XADES, 'xades:IssuerSerial');
        $issuerSerial->appendChild($dom->createElementNS(self::NS_DS, 'ds:X509IssuerName', $issuerName));
        $issuerSerial->appendChild($dom->createElementNS(self::NS_DS, 'ds:X509SerialNumber', $serialNumber));

        $certNode->appendChild($certDigest);
        $certNode->appendChild($issuerSerial);
        $signingCert->appendChild($certNode);
        $signedSigProps->appendChild($signingCert);
        $signedProps->appendChild($signedSigProps);
        $qualifyingProps->appendChild($signedProps);
        $dsObject->appendChild($qualifyingProps);

        // Attach temporary tree to DOM so C14N inherits exact XML namespaces
        $sigInfo->appendChild($signature);
        $docSigs->appendChild($sigInfo);
        $extContent->appendChild($docSigs);
        $ublExtension->appendChild($extUri);
        $ublExtension->appendChild($extContent);
        $ublExtensions->appendChild($ublExtension);
        $root->insertBefore($ublExtensions, $root->firstChild);

        // Build ds:SignedInfo
        $signedInfo = $dom->createElementNS(self::NS_DS, 'ds:SignedInfo');
        $c14nMethod = $dom->createElementNS(self::NS_DS, 'ds:CanonicalizationMethod');
        $c14nMethod->setAttribute('Algorithm', self::ALG_C14N11);
        $signedInfo->appendChild($c14nMethod);

        $sigMethod = $dom->createElementNS(self::NS_DS, 'ds:SignatureMethod');
        $sigMethod->setAttribute('Algorithm', self::ALG_ECDSA_SHA256);
        $signedInfo->appendChild($sigMethod);

        // Reference 1: invoiceSignedData
        $invoiceRef = $dom->createElementNS(self::NS_DS, 'ds:Reference');
        $invoiceRef->setAttribute('Id', 'invoiceSignedData');
        $invoiceRef->setAttribute('URI', '');
        $transforms = $dom->createElementNS(self::NS_DS, 'ds:Transforms');
        foreach ([
            'not(//ancestor-or-self::ext:UBLExtensions)',
            'not(//ancestor-or-self::cac:Signature)',
            "not(//ancestor-or-self::cac:AdditionalDocumentReference[cbc:ID='QR'])",
        ] as $xpathExpr) {
            $t = $dom->createElementNS(self::NS_DS, 'ds:Transform');
            $t->setAttribute('Algorithm', self::ALG_XPATH);
            $t->appendChild($dom->createElementNS(self::NS_DS, 'ds:XPath', $xpathExpr));
            $transforms->appendChild($t);
        }
        $c14nTransform = $dom->createElementNS(self::NS_DS, 'ds:Transform');
        $c14nTransform->setAttribute('Algorithm', self::ALG_C14N11);
        $transforms->appendChild($c14nTransform);
        $invoiceRef->appendChild($transforms);

        $invDigestMethod = $dom->createElementNS(self::NS_DS, 'ds:DigestMethod');
        $invDigestMethod->setAttribute('Algorithm', self::ALG_SHA256);
        $invoiceRef->appendChild($invDigestMethod);
        $invoiceRef->appendChild($dom->createElementNS(self::NS_DS, 'ds:DigestValue', $invoiceHash));
        $signedInfo->appendChild($invoiceRef);

        // Append ds:Object to ds:Signature first so xades:SignedProperties is attached for C14N
        $signatureValueNode = $dom->createElementNS(self::NS_DS, 'ds:SignatureValue', '');
        $keyInfo = $dom->createElementNS(self::NS_DS, 'ds:KeyInfo');
        $x509Data = $dom->createElementNS(self::NS_DS, 'ds:X509Data');
        $x509Data->appendChild($dom->createElementNS(self::NS_DS, 'ds:X509Certificate', $certBase64Clean));
        $keyInfo->appendChild($x509Data);

        $signature->appendChild($signedInfo);
        $signature->appendChild($signatureValueNode);
        $signature->appendChild($keyInfo);
        $signature->appendChild($dsObject);

        // Compute canonical hash of xades:SignedProperties (ZATCA: base64(hex(sha256(c14n))))
        $signedPropsC14n = $signedProps->C14N(false, false);
        if (! is_string($signedPropsC14n) || $signedPropsC14n === '') {
            throw new RuntimeException('Failed to canonicalize xades:SignedProperties.');
        }
        $signedPropsHash = base64_encode(hash('sha256', $signedPropsC14n, false));

        // Reference 2: #xadesSignedProperties
        $propsRef = $dom->createElementNS(self::NS_DS, 'ds:Reference');
        $propsRef->setAttribute('Type', 'http://www.w3.org/2000/09/xmldsig#SignatureProperties');
        $propsRef->setAttribute('URI', '#xadesSignedProperties');
        $propsDigestMethod = $dom->createElementNS(self::NS_DS, 'ds:DigestMethod');
        $propsDigestMethod->setAttribute('Algorithm', self::ALG_SHA256);
        $propsRef->appendChild($propsDigestMethod);
        $propsRef->appendChild($dom->createElementNS(self::NS_DS, 'ds:DigestValue', $signedPropsHash));
        $signedInfo->appendChild($propsRef);

        // 4. Sign canonicalized ds:SignedInfo with ECDSA-SHA256
        $signedInfoC14n = $signedInfo->C14N(false, false);
        if (! is_string($signedInfoC14n) || $signedInfoC14n === '') {
            throw new RuntimeException('Failed to canonicalize ds:SignedInfo.');
        }

        $xmlSignatureRaw = '';
        if (! openssl_sign($signedInfoC14n, $xmlSignatureRaw, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('OpenSSL ECDSA signing of ds:SignedInfo failed.');
        }
        $signatureValueBase64 = base64_encode($xmlSignatureRaw);
        $signatureValueNode->nodeValue = $signatureValueBase64;

        // 5. Insert cac:Signature right before cac:AccountingSupplierParty
        $cacSignature = $dom->createElementNS(self::NS_CAC, 'cac:Signature');
        $cacSignature->appendChild($dom->createElementNS(self::NS_CBC, 'cbc:ID', 'urn:oasis:names:specification:ubl:signature:Invoice'));
        $cacSignature->appendChild($dom->createElementNS(self::NS_CBC, 'cbc:SignatureMethod', 'urn:oasis:names:specification:ubl:dsig:enveloped:xades'));

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('cac', self::NS_CAC);
        $xpath->registerNamespace('cbc', self::NS_CBC);
        $supplierNodes = $xpath->query('//cac:AccountingSupplierParty');
        if ($supplierNodes !== false && $supplierNodes->length > 0 && $supplierNodes->item(0)) {
            $root->insertBefore($cacSignature, $supplierNodes->item(0));
        } else {
            $root->appendChild($cacSignature);
        }

        // 6. Upgrade QR AdditionalDocumentReference with Phase 2 Tags 1–9
        $publicKeyDer = $this->extractPublicKeyDer($x509);
        $certSignatureBytes = $this->extractCertificateSignatureBytes($certDer);

        $qrTlvBase64 = $this->upgradeQrTags($dom, $xpath, $invoiceHash, $signatureValueBase64, $publicKeyDer, $certSignatureBytes);

        $signedXml = $dom->saveXML();
        if ($signedXml === false) {
            throw new RuntimeException('Failed to serialize signed ZATCA UBL XML.');
        }

        return [
            'signed_xml' => $signedXml,
            'invoice_hash' => $invoiceHash,
            'signature_value' => $signatureValueBase64,
            'signed_properties_hash' => $signedPropsHash,
            'cert_hash' => $certHash,
            'qr_tlv_base64' => $qrTlvBase64,
            'signing_time' => $signingTimeUtc,
        ];
    }

    /**
     * Cryptographically verify an XMLDSig (XAdES-BES) signed ZATCA UBL 2.1 XML document.
     *
     * @return array{valid: bool, errors: list<string>}
     */
    public function verify(string $signedXml): array
    {
        $errors = [];

        $dom = new DOMDocument('1.0', 'UTF-8');
        $dom->preserveWhiteSpace = false;
        if (! @$dom->loadXML($signedXml) || ! $dom->documentElement) {
            return ['valid' => false, 'errors' => ['Invalid XML document.']];
        }

        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('ds', self::NS_DS);
        $xpath->registerNamespace('xades', self::NS_XADES);

        $invoiceDigestNode = $xpath->query("//ds:Reference[@Id='invoiceSignedData']/ds:DigestValue")?->item(0);
        $propsDigestNode = $xpath->query("//ds:Reference[@URI='#xadesSignedProperties']/ds:DigestValue")?->item(0);
        $signedPropsNode = $xpath->query("//xades:SignedProperties[@Id='xadesSignedProperties']")?->item(0);
        $signedInfoNode = $xpath->query('//ds:Signature/ds:SignedInfo')?->item(0);
        $signatureValueNode = $xpath->query('//ds:Signature/ds:SignatureValue')?->item(0);
        $certNode = $xpath->query('//ds:Signature/ds:KeyInfo/ds:X509Data/ds:X509Certificate')?->item(0);

        if (! $invoiceDigestNode || ! $propsDigestNode || ! $signedPropsNode || ! $signedInfoNode || ! $signatureValueNode || ! $certNode) {
            return ['valid' => false, 'errors' => ['Missing required XMLDSig / XAdES-BES nodes.']];
        }

        // 1. Verify invoice canonical digest
        $computedInvoiceHash = $this->xmlBuilder->computeInvoiceHash($dom);
        if (! hash_equals(trim($invoiceDigestNode->textContent), $computedInvoiceHash)) {
            $errors[] = 'Invoice canonical SHA-256 digest does not match ds:DigestValue.';
        }

        // 2. Verify xades:SignedProperties digest
        $propsC14n = $signedPropsNode->C14N(false, false);
        $computedPropsHash = is_string($propsC14n) ? base64_encode(hash('sha256', $propsC14n, false)) : '';
        if (! hash_equals(trim($propsDigestNode->textContent), $computedPropsHash)) {
            $errors[] = 'xades:SignedProperties digest does not match ds:DigestValue.';
        }

        // 3. Verify ECDSA signature over canonical ds:SignedInfo using embedded X509Certificate
        $certPem = $this->normalizeCertificateToPem(trim($certNode->textContent));
        $publicKey = @openssl_pkey_get_public($certPem);
        if ($publicKey === false) {
            $errors[] = 'Unable to extract public key from embedded X509Certificate.';
        } else {
            $signedInfoC14n = $signedInfoNode->C14N(false, false);
            $sigBytes = base64_decode(trim($signatureValueNode->textContent), true);
            if (! is_string($signedInfoC14n) || $sigBytes === false) {
                $errors[] = 'Unable to canonicalize ds:SignedInfo or decode ds:SignatureValue.';
            } elseif (openssl_verify($signedInfoC14n, $sigBytes, $publicKey, OPENSSL_ALGO_SHA256) !== 1) {
                $errors[] = 'ECDSA signature verification failed for ds:SignedInfo.';
            }
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
        ];
    }

    /**
     * Check whether a stored CSID / certificate string is a valid X.509 certificate usable for XML signing.
     */
    public function isValidX509Certificate(?string $certificateOrCsid): bool
    {
        if (! is_string($certificateOrCsid) || trim($certificateOrCsid) === '') {
            return false;
        }

        try {
            $pem = $this->normalizeCertificateToPem($certificateOrCsid);

            return @openssl_x509_read($pem) !== false;
        } catch (InvalidArgumentException) {
            return false;
        }
    }

    /**
     * Normalize a PEM certificate, Base64-encoded PEM, or ZATCA binarySecurityToken into a standard PEM string.
     */
    public function normalizeCertificateToPem(string $input): string
    {
        $trimmed = trim($input);
        if ($trimmed === '') {
            throw new InvalidArgumentException('Certificate content cannot be empty.');
        }

        if (str_contains($trimmed, 'BEGIN CERTIFICATE')) {
            return $trimmed;
        }

        $decoded = base64_decode($trimmed, true);
        if ($decoded !== false && str_contains($decoded, 'BEGIN CERTIFICATE')) {
            return trim($decoded);
        }

        // ZATCA binarySecurityToken is often base64(base64(DER))
        if ($decoded !== false && preg_match('/^[A-Za-z0-9+\/\r\n=]+$/', trim($decoded)) === 1) {
            $cleanInner = preg_replace('/\s+/', '', $decoded);
            $candidatePem = "-----BEGIN CERTIFICATE-----\n" . chunk_split((string) $cleanInner, 64, "\n") . "-----END CERTIFICATE-----\n";
            if (@openssl_x509_read($candidatePem) !== false) {
                return $candidatePem;
            }
        }

        // Otherwise treat $trimmed as direct Base64 of DER
        $clean = preg_replace('/\s+/', '', $trimmed);

        return "-----BEGIN CERTIFICATE-----\n" . chunk_split((string) $clean, 64, "\n") . "-----END CERTIFICATE-----\n";
    }

    private function removeExistingSignatureNodes(DOMDocument $dom): void
    {
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('ext', self::NS_EXT);
        $xpath->registerNamespace('cac', self::NS_CAC);

        foreach (['//ext:UBLExtensions', '//cac:Signature'] as $query) {
            $nodes = $xpath->query($query);
            if ($nodes !== false) {
                foreach (iterator_to_array($nodes) as $node) {
                    $node->parentNode?->removeChild($node);
                }
            }
        }
    }

    private function upgradeQrTags(
        DOMDocument $dom,
        DOMXPath $xpath,
        string $invoiceHash,
        string $signatureValueBase64,
        string $publicKeyDer,
        ?string $certSignatureBytes,
    ): string {
        $qrNode = $xpath->query("//cac:AdditionalDocumentReference[cbc:ID='QR']/cac:Attachment/cbc:EmbeddedDocumentBinaryObject")?->item(0);

        $tags = [];
        if ($qrNode && trim($qrNode->textContent) !== '') {
            try {
                $tags = $this->tlvEncoder->decode(trim($qrNode->textContent));
            } catch (InvalidArgumentException) {
                $tags = [];
            }
        }

        $tags[6] = $invoiceHash;
        $tags[7] = $signatureValueBase64;
        $tags[8] = $publicKeyDer;
        if ($certSignatureBytes !== null && $certSignatureBytes !== '') {
            $tags[9] = $certSignatureBytes;
        }

        ksort($tags);
        $upgradedQr = $this->tlvEncoder->encode($tags);

        if ($qrNode) {
            $qrNode->nodeValue = $upgradedQr;
        } else {
            $qrRef = $dom->createElementNS(self::NS_CAC, 'cac:AdditionalDocumentReference');
            $qrRef->appendChild($dom->createElementNS(self::NS_CBC, 'cbc:ID', 'QR'));
            $attachment = $dom->createElementNS(self::NS_CAC, 'cac:Attachment');
            $binary = $dom->createElementNS(self::NS_CBC, 'cbc:EmbeddedDocumentBinaryObject', $upgradedQr);
            $binary->setAttribute('mimeCode', 'text/plain');
            $attachment->appendChild($binary);
            $qrRef->appendChild($attachment);

            $sigNode = $xpath->query('//cac:Signature')?->item(0);
            if ($sigNode && $sigNode->parentNode) {
                $sigNode->parentNode->insertBefore($qrRef, $sigNode);
            } else {
                $dom->documentElement?->appendChild($qrRef);
            }
        }

        return $upgradedQr;
    }

    private function extractPemBody(string $pem): string
    {
        $body = preg_replace('/-----BEGIN [^-]+-----|-----END [^-]+-----|\s+/', '', $pem);

        return (string) $body;
    }

    /**
     * @param  array<string, string|list<string>>  $issuer
     */
    private function formatIssuerName(array $issuer): string
    {
        $parts = [];
        foreach (array_reverse($issuer, true) as $key => $value) {
            if (is_array($value)) {
                foreach (array_reverse($value) as $item) {
                    $parts[] = $key . '=' . $item;
                }
            } else {
                $parts[] = $key . '=' . $value;
            }
        }

        return implode(', ', $parts);
    }

    /**
     * @param  array<string, mixed>  $certParsed
     */
    private function extractDecimalSerialNumber(array $certParsed): string
    {
        if (isset($certParsed['serialNumber']) && is_string($certParsed['serialNumber']) && ctype_digit($certParsed['serialNumber'])) {
            return $certParsed['serialNumber'];
        }

        if (isset($certParsed['serialNumberHex']) && is_string($certParsed['serialNumberHex'])) {
            return $this->hexToDec($certParsed['serialNumberHex']);
        }

        return '0';
    }

    private function hexToDec(string $hex): string
    {
        $clean = ltrim(strtolower(preg_replace('/[^0-9a-f]/i', '', $hex) ?? ''), '0');
        if ($clean === '') {
            return '0';
        }

        $dec = '0';
        $len = strlen($clean);
        for ($i = 0; $i < $len; $i++) {
            $dec = bcadd(bcmul($dec, '16', 0), (string) hexdec($clean[$i]), 0);
        }

        return $dec;
    }

    private function extractPublicKeyDer(\OpenSSLCertificate $x509): string
    {
        $pubKey = openssl_pkey_get_public($x509);
        if ($pubKey === false) {
            throw new RuntimeException('Unable to extract public key from X.509 certificate.');
        }

        $details = openssl_pkey_get_details($pubKey);
        if (! is_array($details) || empty($details['key'])) {
            throw new RuntimeException('Unable to read public key details from X.509 certificate.');
        }

        $der = base64_decode($this->extractPemBody((string) $details['key']), true);
        if ($der === false || $der === '') {
            throw new RuntimeException('Failed to decode public key DER bytes.');
        }

        return $der;
    }

    /**
     * Extract the raw signatureValue BIT STRING bytes from an ASN.1 DER-encoded X.509 certificate.
     */
    private function extractCertificateSignatureBytes(string $certDer): ?string
    {
        $offset = 0;
        $outer = $this->readAsn1Tlv($certDer, $offset);
        if ($outer === null || $outer['tag'] !== 0x30) {
            return null;
        }

        $inner = $outer['value'];
        $innerOffset = 0;

        // 1. tbsCertificate
        if ($this->readAsn1Tlv($inner, $innerOffset) === null) {
            return null;
        }
        // 2. signatureAlgorithm
        if ($this->readAsn1Tlv($inner, $innerOffset) === null) {
            return null;
        }
        // 3. signatureValue (BIT STRING, tag 0x03)
        $sigBitString = $this->readAsn1Tlv($inner, $innerOffset);
        if ($sigBitString === null || $sigBitString['tag'] !== 0x03 || strlen($sigBitString['value']) < 2) {
            return null;
        }

        // First byte of ASN.1 BIT STRING is the number of unused bits (0x00 for full bytes)
        return substr($sigBitString['value'], 1);
    }

    /**
     * @return array{tag: int, value: string}|null
     */
    private function readAsn1Tlv(string $data, int &$offset): ?array
    {
        $total = strlen($data);
        if ($offset + 2 > $total) {
            return null;
        }

        $tag = ord($data[$offset]);
        $offset++;

        $lengthByte = ord($data[$offset]);
        $offset++;

        if (($lengthByte & 0x80) === 0) {
            $length = $lengthByte;
        } else {
            $numBytes = $lengthByte & 0x7F;
            if ($numBytes === 0 || $offset + $numBytes > $total) {
                return null;
            }
            $length = 0;
            for ($i = 0; $i < $numBytes; $i++) {
                $length = ($length << 8) | ord($data[$offset]);
                $offset++;
            }
        }

        if ($offset + $length > $total) {
            return null;
        }

        $value = substr($data, $offset, $length);
        $offset += $length;

        return ['tag' => $tag, 'value' => $value];
    }
}
