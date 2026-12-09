<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class MarketTaxFormSeeder extends Seeder
{
    public function run(): void
    {
        $forms = [
            ['code' => 'US-1040', 'name' => 'U.S. Individual Income Tax Return', 'jurisdiction' => 'US-FED', 'tax_year' => 2026, 'period_type' => 'annual', 'version' => '2026.1', 'status' => 'draft', 'supported_outputs' => json_encode(['json', 'pdf']), 'metadata' => json_encode(['market' => 'us', 'legal_review_required' => true])],
            ['code' => 'US-1120', 'name' => 'U.S. Corporation Income Tax Return', 'jurisdiction' => 'US-FED', 'tax_year' => 2026, 'period_type' => 'annual', 'version' => '2026.1', 'status' => 'draft', 'supported_outputs' => json_encode(['json', 'pdf']), 'metadata' => json_encode(['market' => 'us', 'legal_review_required' => true])],
            ['code' => 'DE-UStVA', 'name' => 'Umsatzsteuer-Voranmeldung', 'jurisdiction' => 'DE', 'tax_year' => 2026, 'period_type' => 'monthly', 'version' => '2026.1', 'status' => 'draft', 'supported_outputs' => json_encode(['json', 'pdf']), 'metadata' => json_encode(['market' => 'eu', 'legal_review_required' => true, 'elster_required' => true])],
        ];

        $fields = [
            'US-1040' => [
                ['field_key' => 'wages', 'form_line' => '1', 'label' => 'Wages, salaries, tips', 'data_type' => 'decimal', 'source_fact_keys' => ['income.wages']],
                ['field_key' => 'business_income', 'form_line' => '8', 'label' => 'Business income or loss', 'data_type' => 'decimal', 'source_fact_keys' => ['income.business']],
                ['field_key' => 'federal_tax_withheld', 'form_line' => '25a', 'label' => 'Federal income tax withheld', 'data_type' => 'decimal', 'source_fact_keys' => ['payroll.federal_withholding']],
            ],
            'US-1120' => [
                ['field_key' => 'gross_receipts', 'form_line' => '1a', 'label' => 'Gross receipts or sales', 'data_type' => 'decimal', 'source_fact_keys' => ['revenue.gross_receipts']],
                ['field_key' => 'cost_of_goods_sold', 'form_line' => '2', 'label' => 'Cost of goods sold', 'data_type' => 'decimal', 'source_fact_keys' => ['cogs.total']],
                ['field_key' => 'taxable_income', 'form_line' => '30', 'label' => 'Taxable income', 'data_type' => 'decimal', 'source_fact_keys' => ['tax.taxable_income']],
            ],
            'DE-UStVA' => [
                ['field_key' => 'taxable_sales_standard_rate', 'form_line' => '81', 'label' => 'Steuerpflichtige Umsätze zum Regelsteuersatz', 'data_type' => 'decimal', 'source_fact_keys' => ['vat.output.standard_base']],
                ['field_key' => 'output_vat_standard_rate', 'form_line' => '83', 'label' => 'Umsatzsteuer zum Regelsteuersatz', 'data_type' => 'decimal', 'source_fact_keys' => ['vat.output.standard_tax']],
                ['field_key' => 'input_vat_deductible', 'form_line' => '66', 'label' => 'Abziehbare Vorsteuerbeträge', 'data_type' => 'decimal', 'source_fact_keys' => ['vat.input.deductible']],
            ],
        ];

        foreach ($forms as $form) {
            $now = now();
            $definition = $form;
            $definition['created_at'] = $now;
            $definition['updated_at'] = $now;
            DB::table('tax_form_definitions')->upsert([$definition], ['code', 'tax_year', 'version'], ['name', 'jurisdiction', 'period_type', 'status', 'supported_outputs', 'metadata', 'updated_at']);
            $definitionId = DB::table('tax_form_definitions')->where('code', $form['code'])->where('tax_year', $form['tax_year'])->where('version', $form['version'])->value('id');
            foreach ($fields[$form['code']] as $field) {
                DB::table('tax_form_fields')->updateOrInsert(
                    ['tax_form_definition_id' => $definitionId, 'field_key' => $field['field_key']],
                    array_merge($field, ['scale' => 2, 'rounding_policy' => 'half_up', 'sign_policy' => 'normal', 'zero_policy' => 'emit_zero', 'is_required' => false, 'source_fact_keys' => json_encode($field['source_fact_keys']), 'created_at' => $now, 'updated_at' => $now])
                );
            }
        }
    }
}
