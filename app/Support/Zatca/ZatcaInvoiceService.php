<?php

declare(strict_types=1);

namespace App\Support\Zatca;

use App\Models\Company;
use App\Models\Invoice;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

class ZatcaInvoiceService
{
    public function __construct(
        private readonly ZatcaComplianceValidator $validator,
        private readonly ZatcaUblXmlBuilder $xmlBuilder,
        private readonly ZatcaGatewayClient $gatewayClient,
        private readonly ZatcaXmlSigner $xmlSigner,
    ) {
    }

    /**
     * Create or update a company's ZATCA EGS device profile and generate an ECDSA CSR + encrypted private key.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function configureDevice(Company $company, array $attributes = []): object
    {
        $environment = strtolower((string) ($attributes['environment'] ?? config('zatca.default_environment', 'sandbox')));
        if (! in_array($environment, ['sandbox', 'simulation', 'production'], true)) {
            throw new InvalidArgumentException('Invalid ZATCA environment.');
        }

        $vatNumber = preg_replace('/\s+/', '', (string) ($attributes['organization_identifier'] ?? $company->tax_number ?? ''));
        if (! $this->validator->isValidSaudiVatNumber($vatNumber)) {
            throw new InvalidArgumentException('A valid 15-digit Saudi VAT number (starting and ending with 3) is required.');
        }

        $existing = DB::table('zatca_devices')
            ->where('company_id', $company->id)
            ->where('environment', $environment)
            ->first();

        $commonName = trim((string) ($attributes['common_name'] ?? ('SmartBooks-' . $vatNumber)));
        $orgUnit = trim((string) ($attributes['organization_unit_name'] ?? ($company->name ?: 'Main Branch')));
        $egsSerial = trim((string) ($attributes['egs_serial_number'] ?? ($existing->egs_serial_number ?? ('1-SMARTBOOKS|2-V1|3-' . Str::uuid()->toString()))));
        $invoiceTypeCode = (string) ($attributes['invoice_type_code'] ?? ($existing->invoice_type_code ?? '1100'));
        $location = trim((string) ($attributes['location_address'] ?? ($company->city ?: 'Riyadh')));
        $industry = trim((string) ($attributes['industry_business_category'] ?? 'General Trading'));

        $regenerateKeys = (bool) ($attributes['regenerate_csr'] ?? false) || ! $existing || empty($existing->csr_pem);
        $csrPem = $existing->csr_pem ?? null;
        $privateKeyEncrypted = $existing->private_key_encrypted ?? null;

        if ($regenerateKeys) {
            [$csrPem, $privateKeyPem] = $this->generateEcdsaCsr($commonName, $orgUnit, $company->name ?: 'SmartBooks Company');
            $privateKeyEncrypted = Crypt::encryptString($privateKeyPem);
        }

        $now = now();

        if ($existing) {
            DB::table('zatca_devices')->where('id', $existing->id)->update([
                'egs_serial_number' => $egsSerial,
                'organization_identifier' => $vatNumber,
                'organization_unit_name' => $orgUnit,
                'common_name' => $commonName,
                'invoice_type_code' => $invoiceTypeCode,
                'location_address' => $location,
                'industry_business_category' => $industry,
                'csr_pem' => $csrPem,
                'private_key_encrypted' => $privateKeyEncrypted,
                'updated_at' => $now,
            ]);

            return DB::table('zatca_devices')->where('id', $existing->id)->first();
        }

        $id = DB::table('zatca_devices')->insertGetId([
            'company_id' => $company->id,
            'egs_serial_number' => $egsSerial,
            'organization_identifier' => $vatNumber,
            'organization_unit_name' => $orgUnit,
            'common_name' => $commonName,
            'environment' => $environment,
            'invoice_type_code' => $invoiceTypeCode,
            'location_address' => $location,
            'industry_business_category' => $industry,
            'status' => 'pending',
            'csr_pem' => $csrPem,
            'private_key_encrypted' => $privateKeyEncrypted,
            'last_icv' => 0,
            'last_pih' => (string) config('zatca.genesis_pih'),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('zatca_devices')->where('id', $id)->first();
    }

    /**
     * Request a Compliance CSID from ZATCA using an OTP from the FATOORA portal.
     *
     * @return array{device: object, gateway_status: int, ok: bool, response: array<string, mixed>}
     */
    public function onboardComplianceCsid(Company $company, string $otp, ?string $environment = null): array
    {
        $env = $environment ?? (string) config('zatca.default_environment', 'sandbox');
        $device = DB::table('zatca_devices')
            ->where('company_id', $company->id)
            ->where('environment', $env)
            ->first();

        if (! $device) {
            $device = $this->configureDevice($company, ['environment' => $env]);
        }

        $result = $this->gatewayClient->requestComplianceCsid(
            environment: $device->environment,
            csrBase64: base64_encode((string) $device->csr_pem),
            otp: $otp,
        );

        if ($result['ok'] && isset($result['body']['binarySecurityToken'], $result['body']['secret'])) {
            DB::table('zatca_devices')->where('id', $device->id)->update([
                'status' => 'compliance_csid_issued',
                'compliance_request_id' => isset($result['body']['requestID']) ? (string) $result['body']['requestID'] : null,
                'compliance_csid_encrypted' => Crypt::encryptString((string) $result['body']['binarySecurityToken']),
                'compliance_secret_encrypted' => Crypt::encryptString((string) $result['body']['secret']),
                'onboarded_at' => now(),
                'updated_at' => now(),
            ]);
            $device = DB::table('zatca_devices')->where('id', $device->id)->first();
        }

        return [
            'device' => $device,
            'gateway_status' => $result['status'],
            'ok' => $result['ok'],
            'response' => $result['body'],
        ];
    }

    /**
     * Promote a Compliance CSID to a Production CSID.
     *
     * @return array{device: object, gateway_status: int, ok: bool, response: array<string, mixed>}
     */
    public function promoteToProductionCsid(Company $company, ?string $environment = null): array
    {
        $env = $environment ?? (string) config('zatca.default_environment', 'sandbox');
        $device = DB::table('zatca_devices')
            ->where('company_id', $company->id)
            ->where('environment', $env)
            ->first();

        if (! $device || empty($device->compliance_csid_encrypted) || empty($device->compliance_secret_encrypted) || empty($device->compliance_request_id)) {
            throw new RuntimeException('Compliance CSID must be onboarded before requesting a Production CSID.');
        }

        $result = $this->gatewayClient->requestProductionCsid(
            environment: $device->environment,
            complianceCsid: Crypt::decryptString((string) $device->compliance_csid_encrypted),
            complianceSecret: Crypt::decryptString((string) $device->compliance_secret_encrypted),
            complianceRequestId: (string) $device->compliance_request_id,
        );

        if ($result['ok'] && isset($result['body']['binarySecurityToken'], $result['body']['secret'])) {
            DB::table('zatca_devices')->where('id', $device->id)->update([
                'status' => 'production_csid_issued',
                'production_request_id' => isset($result['body']['requestID']) ? (string) $result['body']['requestID'] : null,
                'production_csid_encrypted' => Crypt::encryptString((string) $result['body']['binarySecurityToken']),
                'production_secret_encrypted' => Crypt::encryptString((string) $result['body']['secret']),
                'updated_at' => now(),
            ]);
            $device = DB::table('zatca_devices')->where('id', $device->id)->first();
        }

        return [
            'device' => $device,
            'gateway_status' => $result['status'],
            'ok' => $result['ok'],
            'response' => $result['body'],
        ];
    }

    /**
     * Generate ZATCA UBL 2.1 XML, TLV QR, UUID, and chained ICV/PIH for an invoice.
     * Idempotent: returns the existing ZATCA invoice record if already generated.
     */
    public function generateForInvoice(
        Invoice $invoice,
        ?string $invoiceType = null,
        string $documentTypeCode = '388',
        ?string $environment = null,
    ): object {
        $invoice->loadMissing(['company', 'customer', 'items']);
        $company = $invoice->company;

        if (! $company) {
            throw new InvalidArgumentException('Invoice does not belong to a valid company.');
        }

        $existing = DB::table('zatca_invoices')
            ->where('invoice_id', $invoice->id)
            ->first();

        if ($existing) {
            return $existing;
        }

        $resolvedType = $invoiceType
            ?? (filled($invoice->customer?->tax_number) ? 'standard' : 'simplified');

        if (! in_array($resolvedType, ['standard', 'simplified'], true)) {
            throw new InvalidArgumentException('Invoice type must be either standard or simplified.');
        }

        if (! in_array($documentTypeCode, ['388', '381', '383'], true)) {
            throw new InvalidArgumentException('Document type code must be 388 (Invoice), 381 (Credit Note), or 383 (Debit Note).');
        }

        $validation = $this->validator->validate($company, $invoice, $resolvedType);
        if (! $validation['valid']) {
            throw new InvalidArgumentException(implode(' ', $validation['errors']));
        }

        $env = $environment ?? (string) config('zatca.default_environment', 'sandbox');

        return DB::transaction(function () use ($company, $invoice, $resolvedType, $documentTypeCode, $env, $validation): object {
            $device = DB::table('zatca_devices')
                ->where('company_id', $company->id)
                ->where('environment', $env)
                ->lockForUpdate()
                ->first();

            if (! $device) {
                $device = $this->configureDevice($company, ['environment' => $env]);
                $device = DB::table('zatca_devices')->where('id', $device->id)->lockForUpdate()->first();
            }

            $icv = ((int) $device->last_icv) + 1;
            $pih = (string) ($device->last_pih ?: config('zatca.genesis_pih'));
            $uuid = Str::uuid()->toString();

            $built = $this->xmlBuilder->build(
                company: $company,
                invoice: $invoice,
                uuid: $uuid,
                icv: $icv,
                pih: $pih,
                invoiceType: $resolvedType,
                documentTypeCode: $documentTypeCode,
            );

            $signedXml = null;
            $invoiceHash = $built['invoice_hash'];
            $qrTlvBase64 = $built['qr_tlv_base64'];
            $signedResult = $this->trySignWithDevice($device, $built['xml']);
            if ($signedResult !== null) {
                $signedXml = $signedResult['signed_xml'];
                $invoiceHash = $signedResult['invoice_hash'];
                $qrTlvBase64 = $signedResult['qr_tlv_base64'];
            }

            $now = now();
            $recordId = DB::table('zatca_invoices')->insertGetId([
                'company_id' => $company->id,
                'invoice_id' => $invoice->id,
                'zatca_device_id' => $device->id,
                'uuid' => $uuid,
                'icv' => $icv,
                'pih' => $pih,
                'invoice_hash' => $invoiceHash,
                'invoice_type' => $resolvedType,
                'document_type_code' => $documentTypeCode,
                'invoice_subtype' => $resolvedType === 'standard' ? '0100000' : '0200000',
                'qr_tlv_base64' => $qrTlvBase64,
                'xml_content' => $built['xml'],
                'signed_xml_content' => $signedXml,
                'status' => 'generated',
                'zatca_warnings' => ! empty($validation['warnings']) ? json_encode($validation['warnings'], JSON_THROW_ON_ERROR) : null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('zatca_devices')->where('id', $device->id)->update([
                'last_icv' => $icv,
                'last_pih' => $invoiceHash,
                'updated_at' => $now,
            ]);

            return DB::table('zatca_invoices')->where('id', $recordId)->first();
        });
    }

    /**
     * Submit a generated ZATCA invoice to the FATOORA gateway (compliance check, reporting, or clearance).
     */
    public function submitToZatca(Invoice $invoice, int $userId, string $mode = 'auto'): object
    {
        $record = DB::table('zatca_invoices')->where('invoice_id', $invoice->id)->first();
        if (! $record) {
            $record = $this->generateForInvoice($invoice);
        }

        if (in_array($record->status, ['reported', 'cleared'], true)) {
            return $record;
        }

        $device = DB::table('zatca_devices')->where('id', $record->zatca_device_id)->first();
        if (! $device) {
            throw new RuntimeException('No ZATCA EGS device is linked to this invoice.');
        }

        if (empty($record->signed_xml_content)) {
            $signedResult = $this->trySignWithDevice($device, (string) $record->xml_content);
            if ($signedResult !== null) {
                DB::table('zatca_invoices')->where('id', $record->id)->update([
                    'signed_xml_content' => $signedResult['signed_xml'],
                    'qr_tlv_base64' => $signedResult['qr_tlv_base64'],
                    'updated_at' => now(),
                ]);
                $record = DB::table('zatca_invoices')->where('id', $record->id)->first();
            }
        }

        $resolvedMode = $mode === 'auto'
            ? ($record->invoice_type === 'standard' ? 'clearance' : 'reporting')
            : strtolower($mode);

        if (! in_array($resolvedMode, ['compliance', 'reporting', 'clearance'], true)) {
            throw new InvalidArgumentException('Invalid ZATCA submission mode.');
        }

        if ($resolvedMode === 'compliance') {
            if (empty($device->compliance_csid_encrypted) || empty($device->compliance_secret_encrypted)) {
                throw new RuntimeException('Compliance CSID is not configured for this ZATCA device.');
            }
            $csid = Crypt::decryptString((string) $device->compliance_csid_encrypted);
            $secret = Crypt::decryptString((string) $device->compliance_secret_encrypted);
        } else {
            if (! empty($device->production_csid_encrypted) && ! empty($device->production_secret_encrypted)) {
                $csid = Crypt::decryptString((string) $device->production_csid_encrypted);
                $secret = Crypt::decryptString((string) $device->production_secret_encrypted);
            } elseif (! empty($device->compliance_csid_encrypted) && ! empty($device->compliance_secret_encrypted) && $device->environment !== 'production') {
                $csid = Crypt::decryptString((string) $device->compliance_csid_encrypted);
                $secret = Crypt::decryptString((string) $device->compliance_secret_encrypted);
            } else {
                throw new RuntimeException('Production CSID is required before reporting or clearing invoices.');
            }
        }

        $xmlBase64 = base64_encode((string) ($record->signed_xml_content ?: $record->xml_content));

        $response = match ($resolvedMode) {
            'compliance' => $this->gatewayClient->checkComplianceInvoice(
                $device->environment,
                $csid,
                $secret,
                (string) $record->invoice_hash,
                (string) $record->uuid,
                $xmlBase64,
            ),
            'clearance' => $this->gatewayClient->clearStandardInvoice(
                $device->environment,
                $csid,
                $secret,
                (string) $record->invoice_hash,
                (string) $record->uuid,
                $xmlBase64,
            ),
            'reporting' => $this->gatewayClient->reportSimplifiedInvoice(
                $device->environment,
                $csid,
                $secret,
                (string) $record->invoice_hash,
                (string) $record->uuid,
                $xmlBase64,
            ),
        };

        $body = $response['body'];
        $clearanceStatus = $body['clearanceStatus'] ?? null;
        $reportingStatus = $body['reportingStatus'] ?? null;
        $warnings = $body['validationResults']['warningMessages'] ?? [];
        $errors = $body['validationResults']['errorMessages'] ?? [];
        $clearedXml = isset($body['clearedInvoice']) && is_string($body['clearedInvoice'])
            ? base64_decode($body['clearedInvoice'], true)
            : null;

        $newStatus = match (true) {
            $response['ok'] && $resolvedMode === 'clearance' && $clearanceStatus === 'CLEARED' => 'cleared',
            $response['ok'] && $resolvedMode === 'reporting' && $reportingStatus === 'REPORTED' => 'reported',
            $response['ok'] && $resolvedMode === 'compliance' => 'compliance_checked',
            $response['status'] >= 400 && $response['status'] < 500 => 'rejected',
            default => 'error',
        };

        $now = now();
        DB::transaction(function () use ($record, $userId, $resolvedMode, $newStatus, $clearanceStatus, $reportingStatus, $warnings, $errors, $body, $clearedXml, $now): void {
            DB::table('zatca_invoices')->where('id', $record->id)->update([
                'status' => $newStatus,
                'clearance_status' => is_string($clearanceStatus) ? $clearanceStatus : null,
                'reporting_status' => is_string($reportingStatus) ? $reportingStatus : null,
                'signed_xml_content' => is_string($clearedXml) && $clearedXml !== '' ? $clearedXml : $record->signed_xml_content,
                'zatca_warnings' => json_encode($warnings, JSON_THROW_ON_ERROR),
                'zatca_errors' => json_encode($errors, JSON_THROW_ON_ERROR),
                'zatca_response' => json_encode($body, JSON_THROW_ON_ERROR),
                'submitted_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('tax_audit_events')->insert([
                'company_id' => $record->company_id,
                'tax_return_run_id' => null,
                'user_id' => $userId,
                'event_type' => 'zatca_invoice_' . $resolvedMode,
                'entity_type' => 'zatca_invoice',
                'entity_id' => $record->id,
                'payload_hash' => hash('sha256', (string) $record->invoice_hash . '|' . $newStatus),
                'before_snapshot' => json_encode(['status' => $record->status], JSON_THROW_ON_ERROR),
                'after_snapshot' => json_encode([
                    'status' => $newStatus,
                    'clearance_status' => $clearanceStatus,
                    'reporting_status' => $reportingStatus,
                ], JSON_THROW_ON_ERROR),
                'reason' => 'ZATCA FATOORA ' . $resolvedMode . ' submission.',
                'occurred_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        });

        return DB::table('zatca_invoices')->where('id', $record->id)->first();
    }

    /**
     * Sign an already-generated ZATCA invoice using the linked EGS device's private key and X.509 CSID.
     */
    public function signInvoice(Invoice $invoice): object
    {
        $record = DB::table('zatca_invoices')->where('invoice_id', $invoice->id)->first();
        if (! $record) {
            $record = $this->generateForInvoice($invoice);
        }

        $device = DB::table('zatca_devices')->where('id', $record->zatca_device_id)->first();
        if (! $device || empty($device->private_key_encrypted)) {
            throw new RuntimeException('ZATCA EGS device private key is not configured.');
        }

        $certificate = $this->resolveDeviceCertificate($device);
        if ($certificate === null || ! $this->xmlSigner->isValidX509Certificate($certificate)) {
            throw new RuntimeException('A valid X.509 Compliance or Production CSID is required to sign the invoice XML.');
        }

        $signed = $this->xmlSigner->sign(
            unsignedXml: (string) $record->xml_content,
            privateKeyPem: Crypt::decryptString((string) $device->private_key_encrypted),
            certificateOrCsid: $certificate,
        );

        DB::table('zatca_invoices')->where('id', $record->id)->update([
            'signed_xml_content' => $signed['signed_xml'],
            'qr_tlv_base64' => $signed['qr_tlv_base64'],
            'updated_at' => now(),
        ]);

        return DB::table('zatca_invoices')->where('id', $record->id)->first();
    }

    /**
     * Verify the XMLDSig (XAdES-BES) signature on a stored ZATCA invoice.
     *
     * @return array{valid: bool, errors: list<string>}
     */
    public function verifyInvoiceSignature(Invoice $invoice): array
    {
        $record = DB::table('zatca_invoices')->where('invoice_id', $invoice->id)->first();
        if (! $record || empty($record->signed_xml_content)) {
            return ['valid' => false, 'errors' => ['Invoice does not have a signed UBL XML document.']];
        }

        return $this->xmlSigner->verify((string) $record->signed_xml_content);
    }

    /**
     * @return array{signed_xml: string, invoice_hash: string, qr_tlv_base64: string}|null
     */
    private function trySignWithDevice(object $device, string $unsignedXml): ?array
    {
        if (empty($device->private_key_encrypted)) {
            return null;
        }

        $certificate = $this->resolveDeviceCertificate($device);
        if ($certificate === null || ! $this->xmlSigner->isValidX509Certificate($certificate)) {
            return null;
        }

        $signed = $this->xmlSigner->sign(
            unsignedXml: $unsignedXml,
            privateKeyPem: Crypt::decryptString((string) $device->private_key_encrypted),
            certificateOrCsid: $certificate,
        );

        return [
            'signed_xml' => $signed['signed_xml'],
            'invoice_hash' => $signed['invoice_hash'],
            'qr_tlv_base64' => $signed['qr_tlv_base64'],
        ];
    }

    private function resolveDeviceCertificate(object $device): ?string
    {
        if (! empty($device->production_csid_encrypted)) {
            return Crypt::decryptString((string) $device->production_csid_encrypted);
        }

        if (! empty($device->compliance_csid_encrypted)) {
            return Crypt::decryptString((string) $device->compliance_csid_encrypted);
        }

        return null;
    }

    /**
     * Generate an ECDSA keypair and CSR PEM using OpenSSL (secp256k1 preferred per ZATCA, prime256v1 fallback).
     *
     * @return array{0: string, 1: string}
     */
    private function generateEcdsaCsr(string $commonName, string $orgUnit, string $organization): array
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

        if ($key === null) {
            throw new RuntimeException('OpenSSL ECDSA key generation is not available in this PHP runtime.');
        }

        $dn = [
            'countryName' => 'SA',
            'organizationName' => Str::limit($organization, 64, ''),
            'organizationalUnitName' => Str::limit($orgUnit, 64, ''),
            'commonName' => Str::limit($commonName, 64, ''),
        ];

        $csr = @openssl_csr_new($dn, $key, ['digest_alg' => 'sha256']);
        if ($csr === false) {
            throw new RuntimeException('Failed to generate ZATCA EGS CSR.');
        }

        $csrPem = '';
        $privateKeyPem = '';
        if (! openssl_csr_export($csr, $csrPem) || ! openssl_pkey_export($key, $privateKeyPem)) {
            throw new RuntimeException('Failed to export ZATCA EGS CSR or private key.');
        }

        return [$csrPem, $privateKeyPem];
    }
}
