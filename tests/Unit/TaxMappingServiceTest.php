<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\TaxMappingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaxMappingServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_maps_posted_journal_lines_to_form_fields_and_keeps_provenance(): void
    {
        $companyId = DB::table('companies')->insertGetId([
            'name' => 'US Tax Mapping Test',
            'country_code' => 'US',
            'currency' => 'USD',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $userId = DB::table('users')->insertGetId([
            'name' => 'Tax Tester',
            'first_name' => 'Tax',
            'last_name' => 'Tester',
            'email' => 'tax-mapping@example.test',
            'password' => 'secret',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $revenueAccountId = DB::table('accounts')->insertGetId([
            'code' => '4000',
            'name' => 'Revenue',
            'account_type' => 'revenue',
            'company_id' => $companyId,
            'is_active' => true,
            'is_system' => false,
            'balance' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $cashAccountId = DB::table('accounts')->insertGetId([
            'code' => '1000',
            'name' => 'Cash',
            'account_type' => 'asset',
            'company_id' => $companyId,
            'is_active' => true,
            'is_system' => false,
            'balance' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $entryId = DB::table('journal_entries')->insertGetId([
            'entry_number' => 'JE-001',
            'entry_date' => '2026-03-31',
            'description' => 'Revenue entry',
            'entry_type' => 'manual',
            'status' => 'posted',
            'total_debit' => 100.005,
            'total_credit' => 100.005,
            'company_id' => $companyId,
            'created_by' => $userId,
            'posted_by' => $userId,
            'posted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('journal_lines')->insert([
            [
                'journal_entry_id' => $entryId,
                'account_id' => $cashAccountId,
                'description' => 'Cash',
                'debit' => 100.005,
                'credit' => 0,
            ],
            [
                'journal_entry_id' => $entryId,
                'account_id' => $revenueAccountId,
                'description' => 'Revenue',
                'debit' => 0,
                'credit' => 100.005,
            ],
        ]);

        $definitionId = DB::table('tax_form_definitions')->insertGetId([
            'code' => 'US-TEST-RETURN',
            'name' => 'Test return',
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
            'is_required' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tax_form_field_account_mappings')->insert([
            'tax_form_field_id' => $fieldId,
            'company_id' => null,
            'account_id' => $revenueAccountId,
            'tax_tag' => 'us_income.gross_receipts',
            'direction' => 'both',
            'mapping_mode' => 'include',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $calculation = app(TaxMappingService::class)->calculateForm(
            $companyId,
            $definitionId,
            '2026-01-01',
            '2026-03-31'
        );

        $this->assertSame('100.005000000000', $calculation['fields']['gross_receipts']['raw_value']);
        $this->assertSame('100.01', $calculation['fields']['gross_receipts']['reported_value']);
        $this->assertSame('100.005000000000', $calculation['facts']['us_income.gross_receipts']);
        $this->assertSame([1], [count($calculation['fields']['gross_receipts']['provenance']['journal_line_ids'])]);
        $this->assertSame([], $calculation['validations']);
    }

    public function test_it_persists_return_values_facts_and_validation_status(): void
    {
        $companyId = DB::table('companies')->insertGetId([
            'name' => 'Persistence Test',
            'country_code' => 'DE',
            'currency' => 'EUR',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $userId = DB::table('users')->insertGetId([
            'name' => 'Tax Tester 2',
            'first_name' => 'Tax',
            'last_name' => 'Tester 2',
            'email' => 'tax-mapping-2@example.test',
            'password' => 'secret',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $accountId = DB::table('accounts')->insertGetId([
            'code' => '4000',
            'name' => 'Revenue',
            'account_type' => 'revenue',
            'company_id' => $companyId,
            'is_active' => true,
            'is_system' => false,
            'balance' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $definitionId = DB::table('tax_form_definitions')->insertGetId([
            'code' => 'DE-TEST-RETURN',
            'name' => 'Test return',
            'jurisdiction' => 'DE',
            'tax_year' => 2026,
            'period_type' => 'quarter',
            'version' => '1.0',
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $fieldId = DB::table('tax_form_fields')->insertGetId([
            'tax_form_definition_id' => $definitionId,
            'field_key' => 'vat_base',
            'form_line' => '81',
            'label' => 'VAT base',
            'data_type' => 'decimal',
            'scale' => 2,
            'rounding_policy' => 'half_up',
            'sign_policy' => 'normal',
            'zero_policy' => 'omit',
            'is_required' => true,
            'validation_rules' => json_encode(['min' => '1']),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tax_form_field_account_mappings')->insert([
            'tax_form_field_id' => $fieldId,
            'account_id' => $accountId,
            'tax_tag' => 'de.vat.base',
            'direction' => 'both',
            'mapping_mode' => 'include',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $runId = DB::table('tax_return_runs')->insertGetId([
            'company_id' => $companyId,
            'tax_form_definition_id' => $definitionId,
            'run_type' => 'original',
            'status' => 'draft',
            'period_start' => '2026-01-01',
            'period_end' => '2026-03-31',
            'idempotency_key' => 'de-test-run-1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(TaxMappingService::class);
        $calculation = $service->calculateForm($companyId, $definitionId, '2026-01-01', '2026-03-31');
        $service->persistCalculation($runId, $calculation);

        $this->assertDatabaseHas('tax_return_runs', ['id' => $runId, 'status' => 'validation_failed']);
        $this->assertDatabaseHas('tax_return_values', ['tax_return_run_id' => $runId, 'tax_form_field_id' => $fieldId]);
        $this->assertDatabaseHas('tax_facts', ['company_id' => $companyId, 'fact_key' => 'de.vat.base']);
        $this->assertDatabaseHas('tax_validations', ['tax_return_run_id' => $runId, 'rule_code' => 'required_non_zero']);
    }

    public function test_required_field_without_account_mapping_is_blocked_instead_of_silently_zeroed(): void
    {
        $companyId = DB::table('companies')->insertGetId([
            'name' => 'Unmapped Tax Field Company',
            'country_code' => 'SA',
            'currency' => 'SAR',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $definitionId = DB::table('tax_form_definitions')->insertGetId([
            'code' => 'SA-UNMAPPED-TEST',
            'name' => 'Unmapped Saudi test return',
            'jurisdiction' => 'SA',
            'tax_year' => 2026,
            'period_type' => 'quarter',
            'version' => '1.0',
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tax_form_fields')->insert([
            'tax_form_definition_id' => $definitionId,
            'field_key' => 'standard_rated_sales',
            'form_line' => 'test-line',
            'label' => 'Standard rated sales',
            'data_type' => 'decimal',
            'scale' => 2,
            'rounding_policy' => 'half_up',
            'sign_policy' => 'normal',
            'zero_policy' => 'emit_zero',
            'is_required' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $calculation = app(TaxMappingService::class)->calculateForm(
            $companyId,
            $definitionId,
            '2026-01-01',
            '2026-03-31'
        );

        $this->assertSame('0.00', $calculation['fields']['standard_rated_sales']['reported_value']);
        $this->assertSame('required_mapping_missing', $calculation['validations'][0]['rule_code']);
        $this->assertSame('error', $calculation['validations'][0]['severity']);
    }

    public function test_it_evaluates_nested_formulas_with_decimal_precision(): void
    {
        $companyId = DB::table('companies')->insertGetId([
            'name' => 'Formula Precision Test Co',
            'country_code' => 'SA',
            'currency' => 'SAR',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $userId = DB::table('users')->insertGetId([
            'name' => 'Formula Tester',
            'first_name' => 'Formula',
            'last_name' => 'Tester',
            'email' => 'formula-tester@example.test',
            'password' => 'secret',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $outputAccountId = DB::table('accounts')->insertGetId([
            'code' => '2105',
            'name' => 'Output VAT',
            'account_type' => 'liability',
            'company_id' => $companyId,
            'is_active' => true,
            'is_system' => true,
            'balance' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $inputAccountId = DB::table('accounts')->insertGetId([
            'code' => '1107',
            'name' => 'Input VAT',
            'account_type' => 'asset',
            'company_id' => $companyId,
            'is_active' => true,
            'is_system' => true,
            'balance' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $entryId = DB::table('journal_entries')->insertGetId([
            'entry_number' => 'JE-FORMULA-1',
            'entry_date' => '2026-02-15',
            'description' => 'VAT test entry',
            'entry_type' => 'manual',
            'status' => 'posted',
            'total_debit' => 1500.00,
            'total_credit' => 1500.00,
            'company_id' => $companyId,
            'created_by' => $userId,
            'posted_by' => $userId,
            'posted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('journal_lines')->insert([
            ['journal_entry_id' => $entryId, 'account_id' => $outputAccountId, 'description' => 'Output VAT', 'debit' => 0, 'credit' => 1500.005],
            ['journal_entry_id' => $entryId, 'account_id' => $inputAccountId, 'description' => 'Input VAT', 'debit' => 600.002, 'credit' => 0],
        ]);

        $definitionId = DB::table('tax_form_definitions')->insertGetId([
            'code' => 'SA-FORMULA-TEST',
            'name' => 'Formula test form',
            'jurisdiction' => 'SA',
            'tax_year' => 2026,
            'period_type' => 'quarterly',
            'version' => '1.0',
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $outFieldId = DB::table('tax_form_fields')->insertGetId([
            'tax_form_definition_id' => $definitionId,
            'field_key' => 'output_vat',
            'form_line' => '1',
            'label' => 'Output VAT',
            'data_type' => 'decimal',
            'scale' => 2,
            'rounding_policy' => 'half_up',
            'sign_policy' => 'normal',
            'zero_policy' => 'emit_zero',
            'is_required' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $inFieldId = DB::table('tax_form_fields')->insertGetId([
            'tax_form_definition_id' => $definitionId,
            'field_key' => 'input_vat',
            'form_line' => '2',
            'label' => 'Input VAT',
            'data_type' => 'decimal',
            'scale' => 2,
            'rounding_policy' => 'half_up',
            'sign_policy' => 'normal',
            'zero_policy' => 'emit_zero',
            'is_required' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tax_form_fields')->insert([
            'tax_form_definition_id' => $definitionId,
            'field_key' => 'net_vat',
            'form_line' => '3',
            'label' => 'Net VAT',
            'data_type' => 'decimal',
            'scale' => 2,
            'rounding_policy' => 'half_up',
            'sign_policy' => 'normal',
            'zero_policy' => 'emit_zero',
            'is_required' => true,
            'formula' => 'output_vat - input_vat',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tax_form_field_account_mappings')->insert([
            ['tax_form_field_id' => $outFieldId, 'company_id' => $companyId, 'account_id' => $outputAccountId, 'tax_tag' => 'out', 'direction' => 'both', 'mapping_mode' => 'include', 'created_at' => now(), 'updated_at' => now()],
            ['tax_form_field_id' => $inFieldId, 'company_id' => $companyId, 'account_id' => $inputAccountId, 'tax_tag' => 'in', 'direction' => 'both', 'mapping_mode' => 'include', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $calculation = app(TaxMappingService::class)->calculateForm($companyId, $definitionId, '2026-01-01', '2026-03-31');

        $this->assertSame('1500.01', $calculation['fields']['output_vat']['reported_value']);
        $this->assertSame('600.00', $calculation['fields']['input_vat']['reported_value']);
        $this->assertSame('900.003000000000', $calculation['fields']['net_vat']['raw_value']);
        $this->assertSame('900.00', $calculation['fields']['net_vat']['reported_value']);
        $this->assertSame('output_vat - input_vat', $calculation['fields']['net_vat']['provenance']['formula']);
        $this->assertSame([], $calculation['validations']);
    }
}
