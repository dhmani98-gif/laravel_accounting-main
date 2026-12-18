<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Http\Controllers\TaxFormController;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaxFormControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_api_creates_a_return_exposes_fields_and_records_manual_overrides(): void
    {
        $companyId = DB::table('companies')->insertGetId([
            'name' => 'Tax API Test Company',
            'country_code' => 'US',
            'currency' => 'USD',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = User::create([
            'name' => 'Tax API Owner',
            'first_name' => 'Tax',
            'last_name' => 'Owner',
            'email' => 'tax-api-owner@example.test',
            'password' => 'secret',
            'role' => 'owner',
            'company_id' => $companyId,
            'must_change_password' => false,
            'is_active' => true,
        ]);
        $taxProfileId = DB::table('tax_profiles')->insertGetId([
            'company_id' => $companyId,
            'jurisdiction' => 'US-FED',
            'entity_type' => 'sole_proprietor',
            'tax_year' => 2026,
            'filing_frequency' => 'annual',
            'currency' => 'USD',
            'registrations' => json_encode(['state' => 'CA']),
            'settings' => json_encode(['profile_configuration_status' => 'configured']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $definitionId = DB::table('tax_form_definitions')->insertGetId([
            'code' => 'US-API-TEST',
            'name' => 'API test return',
            'jurisdiction' => 'US-FED',
            'tax_year' => 2026,
            'period_type' => 'quarter',
            'version' => '1.0',
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $fieldId = DB::table('tax_form_fields')->insertGetId([
            'tax_form_definition_id' => $definitionId,
            'field_key' => 'gross_receipts',
            'form_line' => '1a',
            'label' => 'Gross receipts',
            'data_type' => 'decimal',
            'scale' => 2,
            'rounding_policy' => 'half_up',
            'sign_policy' => 'normal',
            'zero_policy' => 'emit_zero',
            'is_required' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user);
        $this->postJson("/api/tax/forms/{$definitionId}/runs", [
            'period_start' => '2025-10-01',
            'period_end' => '2025-12-31',
        ])->assertStatus(422);
        $this->postJson("/api/tax/forms/{$definitionId}/runs", [
            'period_start' => '2026-04-01',
            'period_end' => '2026-05-31',
        ])->assertStatus(422);

        $create = $this->withHeader('Idempotency-Key', 'tax-api-return-1')->postJson(
            "/api/tax/forms/{$definitionId}/runs",
            [
                'period_start' => '2026-01-01',
                'period_end' => '2026-03-31',
                'tax_profile_id' => $taxProfileId,
            ]
        );
        $create->assertCreated()
            ->assertJsonPath('data.run.form.code', 'US-API-TEST')
            ->assertJsonPath('data.fields.0.field_key', 'gross_receipts')
            ->assertJsonPath('data.can_edit', true);

        $this->withHeader('Idempotency-Key', 'tax-api-return-1')->postJson(
            "/api/tax/forms/{$definitionId}/runs",
            [
                'period_start' => '2026-01-01',
                'period_end' => '2026-03-31',
                'tax_profile_id' => $taxProfileId,
            ]
        )->assertOk();

        $this->withHeader('Idempotency-Key', 'tax-api-return-1')->postJson(
            "/api/tax/forms/{$definitionId}/runs",
            [
                'period_start' => '2026-04-01',
                'period_end' => '2026-06-30',
                'tax_profile_id' => $taxProfileId,
            ]
        )->assertStatus(409);

        $runId = $create->json('data.run.id');
        $this->getJson("/api/tax/runs/{$runId}")
            ->assertOk()
            ->assertJsonPath('data.fields.0.provenance.period_start', '2026-01-01');

        $this->patchJson("/api/tax/runs/{$runId}/fields/{$fieldId}", [
            'reported_value' => '125.50',
            'override_reason' => 'Approved adjustment from tax reviewer.',
        ])->assertOk()
            ->assertJsonPath('data.fields.0.reported_value', '125.50')
            ->assertJsonPath('data.fields.0.is_overridden', true)
            ->assertJsonPath('data.run.status', 'ready_for_review');

        $this->assertDatabaseHas('tax_audit_events', [
            'tax_return_run_id' => $runId,
            'event_type' => 'tax_field_overridden',
            'entity_id' => $fieldId,
        ]);
    }

    public function test_api_rejects_short_override_reasons(): void
    {
        $companyId = DB::table('companies')->insertGetId([
            'name' => 'Tax API Validation Company',
            'country_code' => 'DE',
            'currency' => 'EUR',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = User::create([
            'name' => 'Tax API Owner 2',
            'first_name' => 'Tax',
            'last_name' => 'Owner 2',
            'email' => 'tax-api-owner-2@example.test',
            'password' => 'secret',
            'role' => 'owner',
            'company_id' => $companyId,
            'must_change_password' => false,
            'is_active' => true,
        ]);
        $taxProfileId = DB::table('tax_profiles')->insertGetId([
            'company_id' => $companyId,
            'jurisdiction' => 'DE',
            'entity_type' => 'gmbh',
            'tax_year' => 2026,
            'filing_frequency' => 'quarterly',
            'currency' => 'EUR',
            'registrations' => json_encode(['municipality' => 'Berlin']),
            'settings' => json_encode(['profile_configuration_status' => 'configured']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $definitionId = DB::table('tax_form_definitions')->insertGetId([
            'code' => 'DE-API-TEST',
            'name' => 'API validation return',
            'jurisdiction' => 'DE',
            'tax_year' => 2026,
            'period_type' => 'quarter',
            'version' => '1.0',
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user);
        $response = $this->postJson("/api/tax/forms/{$definitionId}/runs", [
            'period_start' => '2026-01-01',
            'period_end' => '2026-03-31',
            'tax_profile_id' => $taxProfileId,
        ]);
        $runId = $response->json('data.run.id');

        $response = $this->patchJson("/api/tax/runs/{$runId}/fields/999", [
            'reported_value' => '10',
            'override_reason' => 'short',
        ]);

        $response->assertStatus(422)->assertJsonValidationErrors(['override_reason']);

        $this->patchJson("/api/tax/runs/{$runId}/fields/999", [
            'reported_value' => '1e3',
            'override_reason' => 'This reason is long enough to pass validation.',
        ])->assertStatus(422)->assertJsonValidationErrors(['reported_value']);
    }

    public function test_api_rejects_draft_and_foreign_jurisdiction_forms(): void
    {
        $companyId = DB::table('companies')->insertGetId([
            'name' => 'Saudi Tax Form Gate Company',
            'country_code' => 'SA',
            'currency' => 'SAR',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = User::create([
            'name' => 'Saudi Tax Form Owner',
            'first_name' => 'Saudi',
            'last_name' => 'Owner',
            'email' => 'saudi-tax-form-owner@example.test',
            'password' => 'secret',
            'role' => 'owner',
            'company_id' => $companyId,
            'must_change_password' => false,
            'is_active' => true,
        ]);
        $draftId = DB::table('tax_form_definitions')->insertGetId([
            'code' => 'SA-VAT-DRAFT-TEST',
            'name' => 'Saudi VAT draft test',
            'jurisdiction' => 'SA',
            'tax_year' => 2026,
            'period_type' => 'quarter',
            'version' => '1.0',
            'status' => 'draft',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $foreignId = DB::table('tax_form_definitions')->insertGetId([
            'code' => 'US-FED-TEST-FORM',
            'name' => 'Foreign form test',
            'jurisdiction' => 'US-FED',
            'tax_year' => 2026,
            'period_type' => 'annual',
            'version' => '1.0',
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user);
        $period = ['period_start' => '2026-01-01', 'period_end' => '2026-03-31'];

        $this->postJson("/api/tax/forms/{$draftId}/runs", $period)->assertStatus(409);
        $this->postJson("/api/tax/forms/{$foreignId}/runs", $period)->assertStatus(422);
    }

    public function test_us_and_german_runs_require_a_configured_tax_profile(): void
    {
        $companyId = DB::table('companies')->insertGetId([
            'name' => 'Unconfigured US Company',
            'country_code' => 'US',
            'currency' => 'USD',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = User::create([
            'name' => 'Unconfigured Tax Owner',
            'first_name' => 'Unconfigured',
            'last_name' => 'Owner',
            'email' => 'unconfigured-tax-owner@example.test',
            'password' => 'secret',
            'role' => 'owner',
            'company_id' => $companyId,
            'must_change_password' => false,
            'is_active' => true,
        ]);
        $definitionId = DB::table('tax_form_definitions')->insertGetId([
            'code' => 'US-PROFILE-GATE-TEST',
            'name' => 'Profile gate test',
            'jurisdiction' => 'US-FED',
            'tax_year' => 2026,
            'period_type' => 'annual',
            'version' => '1.0',
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $profileId = DB::table('tax_profiles')->insertGetId([
            'company_id' => $companyId,
            'jurisdiction' => 'US-FED',
            'entity_type' => 'unclassified',
            'tax_year' => 2026,
            'filing_frequency' => 'undetermined',
            'currency' => 'USD',
            'settings' => json_encode(['profile_configuration_status' => 'incomplete']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user);
        $period = ['period_start' => '2026-01-01', 'period_end' => '2026-12-31'];
        $this->postJson("/api/tax/forms/{$definitionId}/runs", $period)->assertStatus(422);
        $this->postJson("/api/tax/forms/{$definitionId}/runs", $period + ['tax_profile_id' => $profileId])->assertStatus(422);
        DB::table('tax_profiles')->where('id', $profileId)->update(['settings' => json_encode([])]);
        $this->postJson("/api/tax/forms/{$definitionId}/runs", $period + ['tax_profile_id' => $profileId])->assertStatus(422);
        $this->assertDatabaseCount('tax_return_runs', 0);
    }

    public function test_decimal_formatter_preserves_large_high_precision_values_without_float_conversion(): void
    {
        $controller = (new \ReflectionClass(TaxFormController::class))->newInstanceWithoutConstructor();
        $formatter = (new \ReflectionClass(TaxFormController::class))->getMethod('decimalString');
        $formatter->setAccessible(true);

        $this->assertSame('999999999999.123456', $formatter->invoke($controller, '999999999999.123456', 6));
        $this->assertSame('-12.35', $formatter->invoke($controller, '-12.349', 2));
        $this->assertSame('0.00', $formatter->invoke($controller, '-0.004', 2));
    }
}
