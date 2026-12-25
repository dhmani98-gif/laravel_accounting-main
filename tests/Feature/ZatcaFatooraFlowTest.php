<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Support\Zatca\ZatcaTlvEncoder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Tests\TestCase;

class ZatcaFatooraFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_zatca_egs_onboarding_ubl_generation_icv_pih_chaining_reporting_and_clearance(): void
    {
        $issuedCertBase64 = null;
        $caKey = @openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'secp256k1'])
            ?: openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);

        Http::fake([
            '*/compliance' => function (HttpClientRequest $request) use ($caKey, &$issuedCertBase64) {
                $csrPem = base64_decode((string) ($request->data()['csr'] ?? ''), true) ?: '';
                $x509 = openssl_csr_sign($csrPem, null, $caKey, 365, ['digest_alg' => 'sha256']);
                $certPem = '';
                openssl_x509_export($x509, $certPem);
                $issuedCertBase64 = base64_encode($certPem);

                return Http::response([
                    'requestID' => 1234567890,
                    'binarySecurityToken' => $issuedCertBase64,
                    'secret' => 'mock-compliance-secret',
                ], 200);
            },
            '*/production/csids' => function () use (&$issuedCertBase64) {
                return Http::response([
                    'requestID' => 9876543210,
                    'binarySecurityToken' => $issuedCertBase64,
                    'secret' => 'mock-production-secret',
                ], 200);
            },
            '*/invoices/reporting/single' => Http::response([
                'reportingStatus' => 'REPORTED',
                'validationResults' => [
                    'status' => 'PASS',
                    'warningMessages' => [],
                    'errorMessages' => [],
                ],
            ], 200),
            '*/invoices/clearance/single' => Http::response([
                'clearanceStatus' => 'CLEARED',
                'clearedInvoice' => base64_encode('<Invoice xmlns="urn:oasis:names:specification:ubl:schema:xsd:Invoice-2"><Cleared>true</Cleared></Invoice>'),
                'validationResults' => [
                    'status' => 'PASS',
                    'warningMessages' => [],
                    'errorMessages' => [],
                ],
            ], 200),
        ]);

        $companyId = DB::table('companies')->insertGetId([
            'name' => 'Riyadh Tech LLC',
            'name_ar' => 'شركة تقنية الرياض',
            'country_code' => 'SA',
            'currency' => 'SAR',
            'tax_number' => '300123456700003',
            'commercial_reg' => '1010123456',
            'address' => 'King Fahd Road',
            'city' => 'Riyadh',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::create([
            'name' => 'ZATCA Admin',
            'first_name' => 'ZATCA',
            'last_name' => 'Admin',
            'email' => 'zatca-admin@example.test',
            'password' => 'secret',
            'role' => 'owner',
            'company_id' => $companyId,
            'must_change_password' => false,
            'is_active' => true,
        ]);

        $b2cCustomerId = DB::table('customers')->insertGetId([
            'company_id' => $companyId,
            'name' => 'Walk-in Customer',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $b2bCustomerId = DB::table('customers')->insertGetId([
            'company_id' => $companyId,
            'name' => 'Al-Noor Trading Co',
            'name_ar' => 'شركة النور للتجارة',
            'tax_number' => '310987654300003',
            'address' => 'Olaya Street',
            'city' => 'Riyadh',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $b2cInvoiceId = $this->createInvoiceWithItem($companyId, $b2cCustomerId, $user->id, 'INV-SA-001', 1000.00, 150.00, 1150.00);
        $b2bInvoiceId = $this->createInvoiceWithItem($companyId, $b2bCustomerId, $user->id, 'INV-SA-002', 2000.00, 300.00, 2300.00);

        $this->actingAs($user);

        // 1. Configure EGS device and verify CSR is generated + private key is encrypted at rest
        $this->putJson('/api/zatca/device', [
            'environment' => 'sandbox',
            'organization_identifier' => '300123456700003',
            'common_name' => 'SmartBooks-EGS-01',
        ])->assertOk()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.has_csr', true)
            ->assertJsonPath('data.last_icv', 0);

        $rawDevice = DB::table('zatca_devices')->where('company_id', $companyId)->first();
        $this->assertNotNull($rawDevice->private_key_encrypted);
        $this->assertStringNotContainsString('BEGIN PRIVATE KEY', (string) $rawDevice->private_key_encrypted);

        // 2. Onboard Compliance CSID with OTP & promote to Production CSID
        $this->postJson('/api/zatca/device/compliance-csid', [
            'otp' => '123456',
            'environment' => 'sandbox',
        ])->assertOk()
            ->assertJsonPath('data.ok', true)
            ->assertJsonPath('data.device.status', 'compliance_csid_issued')
            ->assertJsonPath('data.device.has_compliance_csid', true);

        $this->postJson('/api/zatca/device/production-csid', [
            'environment' => 'sandbox',
        ])->assertOk()
            ->assertJsonPath('data.ok', true)
            ->assertJsonPath('data.device.status', 'production_csid_issued')
            ->assertJsonPath('data.device.has_production_csid', true);

        // 3. Generate B2C Simplified Invoice #1 (ICV=1, PIH=genesis)
        $gen1 = $this->postJson("/api/zatca/invoices/{$b2cInvoiceId}/generate");
        $gen1->assertCreated()
            ->assertJsonPath('data.icv', 1)
            ->assertJsonPath('data.pih', config('zatca.genesis_pih'))
            ->assertJsonPath('data.invoice_type', 'simplified')
            ->assertJsonPath('data.invoice_subtype', '0200000')
            ->assertJsonPath('data.is_signed', true)
            ->assertJsonPath('data.status', 'generated');

        $hash1 = (string) $gen1->json('data.invoice_hash');
        $qr1 = (string) $gen1->json('data.qr_tlv_base64');
        $decodedQr1 = (new ZatcaTlvEncoder())->decode($qr1);
        $this->assertSame('شركة تقنية الرياض', $decodedQr1[1]);
        $this->assertSame('300123456700003', $decodedQr1[2]);
        $this->assertSame('1150.00', $decodedQr1[4]);
        $this->assertSame('150.00', $decodedQr1[5]);
        $this->assertSame($hash1, $decodedQr1[6]);
        $this->assertNotEmpty($decodedQr1[7]);
        $this->assertNotEmpty($decodedQr1[8]);
        $this->assertNotEmpty($decodedQr1[9]);

        // Verify XMLDSig (XAdES-BES) cryptographic signature via API
        $this->getJson("/api/zatca/invoices/{$b2cInvoiceId}/verify")
            ->assertOk()
            ->assertJsonPath('data.valid', true);

        // Download UBL 2.1 XML
        $xmlResp = $this->get("/api/zatca/invoices/{$b2cInvoiceId}/xml");
        $xmlResp->assertOk();
        $this->assertStringContainsString('application/xml', (string) $xmlResp->headers->get('Content-Type'));
        $this->assertStringContainsString('urn:oasis:names:specification:ubl:schema:xsd:Invoice-2', $xmlResp->getContent());
        $this->assertStringContainsString('ext:UBLExtensions', $xmlResp->getContent());
        $this->assertStringContainsString('ds:SignatureValue', $xmlResp->getContent());
        $this->assertStringContainsString('xades:SignedProperties', $xmlResp->getContent());
        $this->assertStringContainsString('<cac:Signature>', $xmlResp->getContent());
        $this->assertStringContainsString('<cbc:ID>ICV</cbc:ID>', $xmlResp->getContent());
        $this->assertStringContainsString('<cbc:ID>QR</cbc:ID>', $xmlResp->getContent());

        // 4. Generate B2B Standard Invoice #2 (ICV=2, PIH=hash1) — proves cryptographic chaining!
        $gen2 = $this->postJson("/api/zatca/invoices/{$b2bInvoiceId}/generate");
        $gen2->assertCreated()
            ->assertJsonPath('data.icv', 2)
            ->assertJsonPath('data.pih', $hash1)
            ->assertJsonPath('data.invoice_type', 'standard')
            ->assertJsonPath('data.invoice_subtype', '0100000');

        // 5. Submit B2C Simplified Invoice -> Reporting
        $this->postJson("/api/zatca/invoices/{$b2cInvoiceId}/submit", ['mode' => 'auto'])
            ->assertOk()
            ->assertJsonPath('data.status', 'reported')
            ->assertJsonPath('data.reporting_status', 'REPORTED');

        // 6. Submit B2B Standard Invoice -> Clearance
        $this->postJson("/api/zatca/invoices/{$b2bInvoiceId}/submit", ['mode' => 'auto'])
            ->assertOk()
            ->assertJsonPath('data.status', 'cleared')
            ->assertJsonPath('data.clearance_status', 'CLEARED');

        $this->assertDatabaseHas('tax_audit_events', ['event_type' => 'zatca_invoice_reporting']);
        $this->assertDatabaseHas('tax_audit_events', ['event_type' => 'zatca_invoice_clearance']);
    }

    public function test_zatca_generation_rejects_invalid_saudi_vat_number(): void
    {
        $companyId = DB::table('companies')->insertGetId([
            'name' => 'Invalid VAT Co',
            'country_code' => 'SA',
            'currency' => 'SAR',
            'tax_number' => '12345',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::create([
            'name' => 'Invalid VAT User',
            'first_name' => 'Invalid',
            'last_name' => 'User',
            'email' => 'invalid-vat@example.test',
            'password' => 'secret',
            'role' => 'owner',
            'company_id' => $companyId,
            'must_change_password' => false,
            'is_active' => true,
        ]);

        $customerId = DB::table('customers')->insertGetId([
            'company_id' => $companyId,
            'name' => 'Customer',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $invoiceId = $this->createInvoiceWithItem($companyId, $customerId, $user->id, 'INV-BAD-1', 100.00, 15.00, 115.00);

        $this->actingAs($user);
        $this->postJson("/api/zatca/invoices/{$invoiceId}/generate")
            ->assertStatus(422);
    }

    private function createInvoiceWithItem(
        int $companyId,
        int $customerId,
        int $userId,
        string $invoiceNumber,
        float $subtotal,
        float $taxAmount,
        float $total,
    ): int {
        $invoiceId = DB::table('invoices')->insertGetId([
            'invoice_number' => $invoiceNumber,
            'customer_id' => $customerId,
            'user_id' => $userId,
            'company_id' => $companyId,
            'invoice_date' => '2026-03-15',
            'due_date' => '2026-04-15',
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'total' => $total,
            'paid_amount' => 0,
            'balance_due' => $total,
            'status' => 'sent',
            'payment_status' => 'unpaid',
            'currency' => 'SAR',
            'exchange_rate' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('invoice_items')->insert([
            'invoice_id' => $invoiceId,
            'description' => 'Consulting Service',
            'quantity' => 1,
            'unit_price' => $subtotal,
            'tax_rate' => 15.00,
            'tax_amount' => $taxAmount,
            'total' => $total,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $invoiceId;
    }
}
