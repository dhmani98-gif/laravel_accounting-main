<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Support\SaaS\SubscriptionService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MoyasarAndZatcaUiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_moyasar_webhook_verifies_secret_activates_subscription_and_is_idempotent(): void
    {
        config()->set('moyasar.webhook_secret', 'whsec_saudi_test_123');

        $company = Company::create([
            'name' => 'Moyasar Test Co',
            'country_code' => 'SA',
            'currency' => 'SAR',
            'tax_number' => '300123456700003',
            'city' => 'Riyadh',
        ]);

        $service = app(SubscriptionService::class);
        $created = $service->subscribe($company, 'growth', 'monthly', null, 'moyasar', null, false);
        $invoice = $created['invoice'];
        $expectedHalalas = (int) round(((float) $invoice->total) * 100);

        $this->assertSame('pending', $invoice->status);

        $payload = [
            'id' => 'evt_moyasar_001',
            'type' => 'payment_paid',
            'data' => [
                'id' => 'pay_moyasar_999',
                'status' => 'paid',
                'amount' => $expectedHalalas,
                'currency' => 'SAR',
                'source' => [
                    'type' => 'creditcard',
                    'company' => 'mada',
                    'number' => '420132XXXXXX1234',
                ],
                'metadata' => [
                    'subscription_invoice_id' => $invoice->id,
                    'invoice_number' => $invoice->invoice_number,
                ],
            ],
        ];

        // 1. Invalid secret is rejected with 401
        $this->postJson('/api/webhooks/moyasar', $payload, ['X-Moyasar-Secret' => 'wrong_secret'])
            ->assertStatus(401);

        // 2. Valid secret processes payment & activates subscription
        $this->postJson('/api/webhooks/moyasar', $payload, ['X-Moyasar-Secret' => 'whsec_saudi_test_123'])
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.duplicate', false);

        $this->assertDatabaseHas('subscription_invoices', [
            'id' => $invoice->id,
            'status' => 'paid',
            'payment_reference' => 'pay_moyasar_999',
        ]);

        $this->assertDatabaseHas('payment_transactions', [
            'external_payment_id' => 'pay_moyasar_999',
            'status' => 'paid',
            'card_brand' => 'mada',
            'card_last4' => '1234',
        ]);

        $this->assertSame('active', $company->fresh()->subscription_status);

        // 3. Duplicate webhook is ignored idempotently
        $this->postJson('/api/webhooks/moyasar', $payload, ['X-Moyasar-Secret' => 'whsec_saudi_test_123'])
            ->assertOk()
            ->assertJsonPath('data.duplicate', true);
    }

    public function test_moyasar_callback_verifies_payment_server_side_and_blocks_amount_mismatch(): void
    {
        config()->set('moyasar.secret_key', 'sk_test_123');

        $company = Company::create([
            'name' => 'Callback Co',
            'country_code' => 'SA',
            'currency' => 'SAR',
            'tax_number' => '300123456700003',
            'city' => 'Jeddah',
        ]);

        $user = User::create([
            'name' => 'Owner',
            'first_name' => 'Owner',
            'last_name' => 'User',
            'email' => 'callback-owner@example.test',
            'password' => 'secret',
            'role' => 'owner',
            'company_id' => $company->id,
            'must_change_password' => false,
            'is_active' => true,
        ]);

        $service = app(SubscriptionService::class);
        $created = $service->subscribe($company, 'growth', 'monthly', null, 'moyasar', null, false);
        $invoice = $created['invoice'];

        // Simulate tampered amount (100 halalas instead of full amount)
        Http::fake([
            'https://api.moyasar.com/v1/payments/pay_tampered' => Http::response([
                'id' => 'pay_tampered',
                'status' => 'paid',
                'amount' => 100,
                'currency' => 'SAR',
                'source' => ['type' => 'applepay'],
            ], 200),
        ]);

        $this->actingAs($user)
            ->get('/billing/moyasar/callback?id=pay_tampered&invoice=' . $invoice->invoice_number)
            ->assertRedirect(route('billing.index'));

        $this->assertDatabaseHas('subscription_invoices', [
            'id' => $invoice->id,
            'status' => 'failed',
        ]);
    }

    public function test_zatca_console_ui_renders_for_growth_plan_and_redirects_starter_plan(): void
    {
        $company = Company::create([
            'name' => 'ZATCA UI Co',
            'country_code' => 'SA',
            'currency' => 'SAR',
            'tax_number' => '300123456700003',
            'city' => 'Riyadh',
        ]);

        $user = User::create([
            'name' => 'ZATCA UI Owner',
            'first_name' => 'ZATCA',
            'last_name' => 'Owner',
            'email' => 'zatca-ui@example.test',
            'password' => 'secret',
            'role' => 'owner',
            'company_id' => $company->id,
            'language' => 'ar',
            'must_change_password' => false,
            'is_active' => true,
        ]);

        $service = app(SubscriptionService::class);
        $service->subscribe($company, 'starter', 'monthly', null, 'manual', null, true);

        $this->actingAs($user)
            ->get('/zatca')
            ->assertRedirect(route('billing.index'));

        $service->subscribe($company, 'growth', 'monthly', null, 'manual', null, true);

        $this->actingAs($user)
            ->get('/zatca')
            ->assertOk()
            ->assertSee('مركز الفوترة الإلكترونية')
            ->assertSee('saas-ui.css');
    }
}
