<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Zatca\ZatcaTlvEncoder;
use App\Support\Zatca\ZatcaUblXmlBuilder;
use App\Support\Zatca\ZatcaXmlSigner;
use PHPUnit\Framework\TestCase;

class ZatcaXmlSignerTest extends TestCase
{
    public function test_it_signs_verifies_upgrades_qr_tags_and_detects_tampering(): void
    {
        [$privateKeyPem, $certPem] = $this->createEcdsaKeyAndCertificate();

        $tlv = new ZatcaTlvEncoder();
        $builder = new ZatcaUblXmlBuilder($tlv);
        $signer = new ZatcaXmlSigner($builder, $tlv);

        $initialQr = $tlv->encode([
            1 => 'شركة تقنية الرياض',
            2 => '300123456700003',
            3 => '2026-03-15T12:00:00Z',
            4 => '1150.00',
            5 => '150.00',
        ]);

        $unsignedXml = <<<XML
<?xml version="1.0" encoding="UTF-8"?>
<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"
         xmlns:cac="urn:oasis:names:specification:ubl:schema:xsd:CommonAggregateComponents-2"
         xmlns:cbc="urn:oasis:names:specification:ubl:schema:xsd:CommonBasicComponents-2">
  <cbc:ProfileID>reporting:1.0</cbc:ProfileID>
  <cbc:ID>INV-SIGN-001</cbc:ID>
  <cbc:UUID>11111111-2222-4333-8444-555555555555</cbc:UUID>
  <cbc:IssueDate>2026-03-15</cbc:IssueDate>
  <cbc:IssueTime>12:00:00</cbc:IssueTime>
  <cbc:InvoiceTypeCode name="0200000">388</cbc:InvoiceTypeCode>
  <cbc:DocumentCurrencyCode>SAR</cbc:DocumentCurrencyCode>
  <cac:AdditionalDocumentReference>
    <cbc:ID>QR</cbc:ID>
    <cac:Attachment>
      <cbc:EmbeddedDocumentBinaryObject mimeCode="text/plain">{$initialQr}</cbc:EmbeddedDocumentBinaryObject>
    </cac:Attachment>
  </cac:AdditionalDocumentReference>
  <cac:AccountingSupplierParty>
    <cac:Party>
      <cac:PartyLegalEntity>
        <cbc:RegistrationName>شركة تقنية الرياض</cbc:RegistrationName>
      </cac:PartyLegalEntity>
    </cac:Party>
  </cac:AccountingSupplierParty>
  <cac:LegalMonetaryTotal>
    <cbc:PayableAmount currencyID="SAR">1150.00</cbc:PayableAmount>
  </cac:LegalMonetaryTotal>
</Invoice>
XML;

        // Sign using ZATCA binarySecurityToken style (Base64 of PEM)
        $result = $signer->sign(
            unsignedXml: $unsignedXml,
            privateKeyPem: $privateKeyPem,
            certificateOrCsid: base64_encode($certPem),
            signingTime: '2026-03-15T12:05:00Z',
        );

        $signedXml = $result['signed_xml'];

        // Verify XAdES-BES & UBL signature structure
        $this->assertStringContainsString('ext:UBLExtensions', $signedXml);
        $this->assertStringContainsString('sig:UBLDocumentSignatures', $signedXml);
        $this->assertStringContainsString('sac:SignatureInformation', $signedXml);
        $this->assertStringContainsString('ds:Signature', $signedXml);
        $this->assertStringContainsString('ds:SignatureValue', $signedXml);
        $this->assertStringContainsString('xades:QualifyingProperties', $signedXml);
        $this->assertStringContainsString('xades:SignedProperties', $signedXml);
        $this->assertStringContainsString('<xades:SigningTime>2026-03-15T12:05:00Z</xades:SigningTime>', $signedXml);
        $this->assertStringContainsString('<cac:Signature>', $signedXml);

        // Cryptographic verification must pass
        $verification = $signer->verify($signedXml);
        $this->assertTrue($verification['valid'], implode('; ', $verification['errors']));
        $this->assertSame([], $verification['errors']);

        // Phase 2 QR TLV must contain Tags 1 through 9
        $decodedQr = $tlv->decode($result['qr_tlv_base64']);
        for ($tag = 1; $tag <= 9; $tag++) {
            $this->assertArrayHasKey($tag, $decodedQr, "Missing QR TLV Tag {$tag}");
            $this->assertNotSame('', $decodedQr[$tag], "Empty QR TLV Tag {$tag}");
        }
        $this->assertSame($result['invoice_hash'], $decodedQr[6]);
        $this->assertSame($result['signature_value'], $decodedQr[7]);

        // Tampering with the invoice total must invalidate verification
        $tamperedAmountXml = str_replace('1150.00', '9999.00', $signedXml);
        $tamperedResult = $signer->verify($tamperedAmountXml);
        $this->assertFalse($tamperedResult['valid']);
        $this->assertNotEmpty($tamperedResult['errors']);

        // Tampering with SigningTime must invalidate verification
        $tamperedTimeXml = str_replace('2026-03-15T12:05:00Z', '2026-03-15T12:06:00Z', $signedXml);
        $tamperedTimeResult = $signer->verify($tamperedTimeXml);
        $this->assertFalse($tamperedTimeResult['valid']);
        $this->assertNotEmpty($tamperedTimeResult['errors']);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function createEcdsaKeyAndCertificate(): array
    {
        $key = null;
        foreach (['secp256k1', 'prime256v1'] as $curve) {
            $candidate = @openssl_pkey_new([
                'private_key_type' => OPENSSL_KEYTYPE_EC,
                'curve_name' => $curve,
            ]);
            if ($candidate !== false) {
                $key = $candidate;
                break;
            }
        }
        $this->assertNotNull($key, 'OpenSSL ECDSA key generation failed.');

        $dn = [
            'countryName' => 'SA',
            'organizationName' => 'Riyadh Tech LLC',
            'organizationalUnitName' => 'Main Branch',
            'commonName' => 'SmartBooks-EGS-Test',
        ];

        $csr = openssl_csr_new($dn, $key, ['digest_alg' => 'sha256']);
        $this->assertNotFalse($csr);

        $x509 = openssl_csr_sign($csr, null, $key, 365, ['digest_alg' => 'sha256']);
        $this->assertNotFalse($x509);

        $privateKeyPem = '';
        $certPem = '';
        openssl_pkey_export($key, $privateKeyPem);
        openssl_x509_export($x509, $certPem);

        return [$privateKeyPem, $certPem];
    }
}
