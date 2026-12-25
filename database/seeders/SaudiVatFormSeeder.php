<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SaudiVatFormSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $this->seedRulePack($now);
        $this->seedForms($now);
    }

    private function seedRulePack($now): void
    {
        $sourceUri = 'https://zatca.gov.sa/en/HelpCenter/guidelines/Documents/Guideline-on-VAT-Provisions-Related-to-Economic-Activity.pdf';

        DB::table('tax_rule_packs')->upsert(
            [[
                'code' => 'SA-VAT-2026',
                'jurisdiction' => 'SA',
                'tax_year' => 2026,
                'version' => '2026.1',
                'status' => 'approved',
                'source_uri' => $sourceUri,
                'metadata' => json_encode([
                    'authority' => 'ZATCA',
                    'scope' => 'saudi_vat_return_preparation',
                    'automated_government_filing' => false,
                    'fatoora_phase2_included' => false,
                ], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]],
            ['code', 'version'],
            ['jurisdiction', 'tax_year', 'status', 'source_uri', 'metadata', 'updated_at']
        );

        $packId = DB::table('tax_rule_packs')
            ->where('code', 'SA-VAT-2026')
            ->where('version', '2026.1')
            ->value('id');

        $rules = [
            [
                'rule_key' => 'vat.standard_rate',
                'value_type' => 'decimal',
                'numeric_value' => '15.000000000000',
                'text_value' => null,
                'value_json' => null,
                'unit' => 'percent',
                'effective_condition' => 'Standard-rated taxable supplies in KSA unless zero-rated or exempt.',
                'source_uri' => $sourceUri,
                'source_reference' => 'ZATCA VAT Provisions in Economic Activity (v2, May 2026)',
                'requires_legal_review' => false,
            ],
            [
                'rule_key' => 'vat.mandatory_registration_threshold',
                'value_type' => 'decimal',
                'numeric_value' => '375000.000000000000',
                'text_value' => null,
                'value_json' => null,
                'unit' => 'SAR',
                'effective_condition' => 'Taxable supplies over 12 consecutive months requiring mandatory VAT registration.',
                'source_uri' => $sourceUri,
                'source_reference' => 'ZATCA VAT Provisions in Economic Activity (v2, May 2026)',
                'requires_legal_review' => false,
            ],
            [
                'rule_key' => 'vat.monthly_filing_threshold',
                'value_type' => 'decimal',
                'numeric_value' => '40000000.000000000000',
                'text_value' => null,
                'value_json' => null,
                'unit' => 'SAR',
                'effective_condition' => 'Annual taxable turnover above SAR 40,000,000 requires monthly filing; otherwise quarterly.',
                'source_uri' => $sourceUri,
                'source_reference' => 'ZATCA VAT Provisions in Economic Activity (v2, May 2026)',
                'requires_legal_review' => false,
            ],
            [
                'rule_key' => 'vat.filing_due_rule',
                'value_type' => 'text',
                'numeric_value' => null,
                'text_value' => 'Last day of the month following the end of the VAT tax period.',
                'value_json' => null,
                'unit' => 'calendar_rule',
                'effective_condition' => 'Applies to both monthly and quarterly VAT returns on the ZATCA portal.',
                'source_uri' => 'https://zatca.gov.sa/en/eServices/UserManual/Pages/UserManual-009.aspx',
                'source_reference' => 'ZATCA VAT Return User Manual (009)',
                'requires_legal_review' => false,
            ],
        ];

        foreach ($rules as $rule) {
            DB::table('tax_rules')->updateOrInsert(
                ['tax_rule_pack_id' => $packId, 'rule_key' => $rule['rule_key']],
                array_merge($rule, ['created_at' => $now, 'updated_at' => $now])
            );
        }
    }

    private function seedForms($now): void
    {
        $forms = [
            [
                'code' => 'SA-VAT-Q',
                'name' => 'Saudi VAT Return (Quarterly)',
                'jurisdiction' => 'SA',
                'tax_year' => 2026,
                'period_type' => 'quarterly',
                'version' => '2026.1',
                'status' => 'approved',
                'schema_uri' => 'https://zatca.gov.sa/en/eServices/UserManual/Pages/UserManual-009.aspx',
                'business_rules_uri' => 'https://zatca.gov.sa/en/HelpCenter/guidelines/Documents/Guideline-on-VAT-Provisions-Related-to-Economic-Activity.pdf',
                'supported_outputs' => json_encode(['json'], JSON_THROW_ON_ERROR),
                'metadata' => json_encode([
                    'market' => 'sa',
                    'authority' => 'ZATCA',
                    'currency' => 'SAR',
                    'filing_channel' => 'manual_zatca_portal_entry',
                    'automated_government_filing' => false,
                ], JSON_THROW_ON_ERROR),
            ],
            [
                'code' => 'SA-VAT-M',
                'name' => 'Saudi VAT Return (Monthly)',
                'jurisdiction' => 'SA',
                'tax_year' => 2026,
                'period_type' => 'monthly',
                'version' => '2026.1',
                'status' => 'approved',
                'schema_uri' => 'https://zatca.gov.sa/en/eServices/UserManual/Pages/UserManual-009.aspx',
                'business_rules_uri' => 'https://zatca.gov.sa/en/HelpCenter/guidelines/Documents/Guideline-on-VAT-Provisions-Related-to-Economic-Activity.pdf',
                'supported_outputs' => json_encode(['json'], JSON_THROW_ON_ERROR),
                'metadata' => json_encode([
                    'market' => 'sa',
                    'authority' => 'ZATCA',
                    'currency' => 'SAR',
                    'filing_channel' => 'manual_zatca_portal_entry',
                    'automated_government_filing' => false,
                ], JSON_THROW_ON_ERROR),
            ],
        ];

        $fields = [
            // Sales (VAT on Sales)
            ['field_key' => 'standard_rated_sales_amount', 'form_line' => '1', 'label' => 'Standard rated sales (15%) — Amount', 'formula' => null, 'source_fact_keys' => ['sa_vat.output.standard_base'], 'metadata' => ['section' => 'sales']],
            ['field_key' => 'standard_rated_sales_vat', 'form_line' => '1-VAT', 'label' => 'Standard rated sales (15%) — VAT amount', 'formula' => null, 'source_fact_keys' => ['sa_vat.output.standard_tax'], 'metadata' => ['section' => 'sales']],
            ['field_key' => 'citizen_private_healthcare_education_amount', 'form_line' => '2', 'label' => 'Sales to citizens (private healthcare / education / first home) — Amount', 'formula' => null, 'source_fact_keys' => ['sa_vat.output.citizen_special'], 'metadata' => ['section' => 'sales']],
            ['field_key' => 'zero_rated_domestic_sales_amount', 'form_line' => '3', 'label' => 'Zero rated domestic sales — Amount', 'formula' => null, 'source_fact_keys' => ['sa_vat.output.zero_rated_domestic'], 'metadata' => ['section' => 'sales']],
            ['field_key' => 'exports_amount', 'form_line' => '4', 'label' => 'Exports — Amount', 'formula' => null, 'source_fact_keys' => ['sa_vat.output.exports'], 'metadata' => ['section' => 'sales']],
            ['field_key' => 'exempt_sales_amount', 'form_line' => '5', 'label' => 'Exempt sales — Amount', 'formula' => null, 'source_fact_keys' => ['sa_vat.output.exempt'], 'metadata' => ['section' => 'sales']],
            ['field_key' => 'total_sales_amount', 'form_line' => '6', 'label' => 'Total Sales — Amount', 'formula' => 'standard_rated_sales_amount + citizen_private_healthcare_education_amount + zero_rated_domestic_sales_amount + exports_amount + exempt_sales_amount', 'source_fact_keys' => ['sa_vat.output.total_base'], 'metadata' => ['section' => 'sales', 'is_total' => true]],
            ['field_key' => 'total_output_vat', 'form_line' => '6-VAT', 'label' => 'Total Output VAT', 'formula' => 'standard_rated_sales_vat', 'source_fact_keys' => ['sa_vat.output.total_tax'], 'metadata' => ['section' => 'sales', 'is_total' => true]],

            // Purchases (VAT on Purchases)
            ['field_key' => 'standard_rated_purchases_amount', 'form_line' => '7', 'label' => 'Standard rated domestic purchases (15%) — Amount', 'formula' => null, 'source_fact_keys' => ['sa_vat.input.standard_base'], 'metadata' => ['section' => 'purchases']],
            ['field_key' => 'standard_rated_purchases_vat', 'form_line' => '7-VAT', 'label' => 'Standard rated domestic purchases — Recoverable VAT', 'formula' => null, 'source_fact_keys' => ['sa_vat.input.standard_tax'], 'metadata' => ['section' => 'purchases']],
            ['field_key' => 'imports_paid_at_customs_amount', 'form_line' => '8', 'label' => 'Imports subject to VAT paid at customs — Amount', 'formula' => null, 'source_fact_keys' => ['sa_vat.input.imports_customs_base'], 'metadata' => ['section' => 'purchases']],
            ['field_key' => 'imports_paid_at_customs_vat', 'form_line' => '8-VAT', 'label' => 'Imports subject to VAT paid at customs — VAT amount', 'formula' => null, 'source_fact_keys' => ['sa_vat.input.imports_customs_tax'], 'metadata' => ['section' => 'purchases']],
            ['field_key' => 'imports_reverse_charge_amount', 'form_line' => '9', 'label' => 'Imports subject to VAT (reverse charge) — Amount', 'formula' => null, 'source_fact_keys' => ['sa_vat.input.imports_rcm_base'], 'metadata' => ['section' => 'purchases']],
            ['field_key' => 'imports_reverse_charge_vat', 'form_line' => '9-VAT', 'label' => 'Imports subject to VAT (reverse charge) — VAT amount', 'formula' => null, 'source_fact_keys' => ['sa_vat.input.imports_rcm_tax'], 'metadata' => ['section' => 'purchases']],
            ['field_key' => 'zero_rated_purchases_amount', 'form_line' => '10', 'label' => 'Zero rated purchases — Amount', 'formula' => null, 'source_fact_keys' => ['sa_vat.input.zero_rated'], 'metadata' => ['section' => 'purchases']],
            ['field_key' => 'exempt_purchases_amount', 'form_line' => '11', 'label' => 'Exempt purchases — Amount', 'formula' => null, 'source_fact_keys' => ['sa_vat.input.exempt'], 'metadata' => ['section' => 'purchases']],
            ['field_key' => 'total_purchases_amount', 'form_line' => '12', 'label' => 'Total Purchases — Amount', 'formula' => 'standard_rated_purchases_amount + imports_paid_at_customs_amount + imports_reverse_charge_amount + zero_rated_purchases_amount + exempt_purchases_amount', 'source_fact_keys' => ['sa_vat.input.total_base'], 'metadata' => ['section' => 'purchases', 'is_total' => true]],
            ['field_key' => 'total_input_vat', 'form_line' => '12-VAT', 'label' => 'Total Input VAT', 'formula' => 'standard_rated_purchases_vat + imports_paid_at_customs_vat + imports_reverse_charge_vat', 'source_fact_keys' => ['sa_vat.input.total_tax'], 'metadata' => ['section' => 'purchases', 'is_total' => true]],

            // Net VAT
            ['field_key' => 'total_vat_due_current_period', 'form_line' => '13', 'label' => 'Total VAT due for current period', 'formula' => 'total_output_vat - total_input_vat', 'source_fact_keys' => ['sa_vat.net.current_period'], 'metadata' => ['section' => 'net', 'is_total' => true]],
            ['field_key' => 'prior_period_corrections', 'form_line' => '14', 'label' => 'Corrections from previous period (SAR +/- 5,000)', 'formula' => null, 'source_fact_keys' => ['sa_vat.net.prior_corrections'], 'metadata' => ['section' => 'net']],
            ['field_key' => 'vat_credit_carried_forward', 'form_line' => '15', 'label' => 'VAT credit carried forward from previous period(s)', 'formula' => null, 'source_fact_keys' => ['sa_vat.net.credit_carried_forward'], 'metadata' => ['section' => 'net']],
            ['field_key' => 'net_vat_due', 'form_line' => '16', 'label' => 'Net VAT due (or reclaimed)', 'formula' => 'total_vat_due_current_period + prior_period_corrections - vat_credit_carried_forward', 'source_fact_keys' => ['sa_vat.net.due'], 'metadata' => ['section' => 'net', 'is_total' => true]],
        ];

        foreach ($forms as $form) {
            $definition = $form;
            $definition['created_at'] = $now;
            $definition['updated_at'] = $now;

            DB::table('tax_form_definitions')->upsert(
                [$definition],
                ['code', 'tax_year', 'version'],
                ['name', 'jurisdiction', 'period_type', 'status', 'schema_uri', 'business_rules_uri', 'supported_outputs', 'metadata', 'updated_at']
            );

            $definitionId = DB::table('tax_form_definitions')
                ->where('code', $form['code'])
                ->where('tax_year', $form['tax_year'])
                ->where('version', $form['version'])
                ->value('id');

            foreach ($fields as $field) {
                DB::table('tax_form_fields')->updateOrInsert(
                    ['tax_form_definition_id' => $definitionId, 'field_key' => $field['field_key']],
                    [
                        'form_line' => $field['form_line'],
                        'label' => $field['label'],
                        'data_type' => 'decimal',
                        'scale' => 2,
                        'rounding_policy' => 'half_up',
                        'sign_policy' => 'normal',
                        'zero_policy' => 'emit_zero',
                        'is_required' => false,
                        'formula' => $field['formula'],
                        'source_fact_keys' => json_encode($field['source_fact_keys'], JSON_THROW_ON_ERROR),
                        'metadata' => json_encode($field['metadata'], JSON_THROW_ON_ERROR),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
        }
    }
}
