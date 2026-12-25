<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Support\SaaS\SubscriptionService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SaasSubscriptionFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_new_company_registration_starts_14_day_trial_subscription_and_hides_disabled_modules(): void
    {
        $response = $this->post('/register', [
            'email' => 'founder@saudi-saas.test',
            'password' => 'secret123',
            'password_confirmation' => 'secret123',
            'first_name' => 'Abdulrahman',
            'last_name' => 'Founder',
            'company_name' => 'شركة النمو السعودية',
            'country_code' => 'SA',
            'city' => 'الرياض',
            'language' => 'ar',
        ]);

        $response->assertRedirect(route('dashboard'));

        $company = Company::query()->where('name', 'شركة النمو السعودية')->firstOrFail();
        $this->assertSame('growth', $company->subscription_plan);
        $this->assertSame('trial', $company->subscription_status);

        $this->assertDatabaseHas('company_subscriptions', [
            'company_id' => $company->id,
            'status' => 'trial',
        ]);

        // Billing page renders cleanly and shows Arabic/English switcher without German
        $billing = $this->get('/billing');
        $billing->assertOk();
        $billing->assertSee('الاشتراك والباقات');
        $billing->assertDontSee('Deutsch');

        // Disabled HR module returns 404
        $this->get('/hr')->assertNotFound();
        $this->get('/employees')->assertNotFound();
    }

    public function test_starter_plan_enforces_feature_gates_and_quotas_and_upgrade_with_coupon_unlocks_zatca(): void
    {
        $company = Company::create([
            'name' => 'Starter Est',
            'country_code' => 'SA',
            'currency' => 'SAR',
            'tax_number' => '300123456700003',
            'city' => 'Riyadh',
        ]);

        $user = User::create([
            'name' => 'Owner User',
            'first_name' => 'Owner',
            'last_name' => 'User',
            'email' => 'starter-owner@example.test',
            'password' => 'secret',
            'role' => 'owner',
            'company_id' => $company->id,
            'must_change_password' => false,
            'is_active' => true,
        ]);

        $service = app(SubscriptionService::class);
        $service->subscribe($company, 'starter', 'monthly', null, 'manual', null, true);

        // Starter plan limit: max_users = 1 (owner already uses 1/1)
        $quota = $service->checkQuota($company, 'max_users');
        $this->assertFalse($quota['allowed']);
        $this->assertSame(1, $quota['current']);
        $this->assertSame(1, $quota['limit']);

        $this->actingAs($user);

        // Starter plan blocks ZATCA Phase 2 API with 402 Payment Required
        $this->getJson('/api/zatca/device')
            ->assertStatus(402)
            ->assertJsonPath('required_feature', 'zatca_phase2');

        // Starter plan redirects Sales Channels web page to /billing
        $this->get('/sales-channels')
            ->assertRedirect(route('billing.index'));

        // Create a 20% discount coupon
        DB::table('subscription_coupons')->insert([
            'code' => 'LAUNCH20',
            'discount_type' => 'percent',
            'discount_value' => 20.00,
            'max_redemptions' => 10,
            'times_redeemed' => 0,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // Upgrade to Growth plan (349.00 SAR - 20% = 279.20 SAR + 15% VAT = 321.08 SAR)
        $upgrade = $this->postJson('/api/billing/subscribe', [
            'plan_code' => 'growth',
            'billing_cycle' => 'monthly',
            'coupon_code' => 'LAUNCH20',
            'payment_method' => 'moyasar',
            'payment_reference' => 'pay_test_123',
            'mark_paid' => true,
        ]);

        $upgrade->assertCreated()
            ->assertJsonPath('data.subscription.status', 'active')
            ->assertJsonPath('data.invoice.subtotal', '349.00')
            ->assertJsonPath('data.invoice.discount_amount', '69.80')
            ->assertJsonPath('data.invoice.vat_amount', '41.88')
            ->assertJsonPath('data.invoice.total', '321.08')
            ->assertJsonPath('data.invoice.status', 'paid');

        // After upgrading to Growth, ZATCA Phase 2 API is unlocked!
        $this->getJson('/api/zatca/device')->assertOk();

        // Growth plan allows up to 5 users
        $newQuota = $service->checkQuota($company->fresh(), 'max_users');
        $this->assertTrue($newQuota['allowed']);
        $this->assertSame(5, $newQuota['limit']);
    }
}
