<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class USAndGermanyTaxFoundationSeeder extends Seeder
{
    /**
     * Seed a source-linked, non-executable catalog of tax modules and selected
     * statutory facts. Every pack remains a draft until reviewed for its scope.
     */
    public function run(): void
    {
        $reviewedAt = '2026-12-18';
        $packs = [
            [
                'code' => 'US-FEDERAL-TAX',
                'jurisdiction' => 'US-FED',
                'tax_year' => 2026,
                'version' => '2026.1',
                'source_uri' => 'https://www.irs.gov/taxtopics/tc407',
                'effective_from' => '2026-01-01 00:00:00',
                'effective_to' => '2026-12-31 23:59:59',
                'metadata' => [
                    'scope' => 'federal_tax_module_catalog',
                    'implementation_state' => 'catalog_only',
                    'source_reviewed_at' => $reviewedAt,
                    'sources' => [
                        'https://www.irs.gov/taxtopics/tc407',
                        'https://www.irs.gov/businesses/small-businesses-self-employed/self-employed-individuals-tax-center',
                        'https://www.irs.gov/businesses/small-businesses-self-employed/s-corporations',
                        'https://www.irs.gov/publications/p15',
                    ],
                    'legal_review_required' => true,
                    'not_for_return_calculation' => true,
                ],
                'rules' => [
                    [
                        'rule_key' => 'federal.income.entity_classification',
                        'value_type' => 'json',
                        'value_json' => ['dimensions' => ['legal_entity', 'number_of_owners', 'federal_tax_election'], 'paths' => ['individual_or_disregarded_entity', 'partnership', 'C_corporation', 'S_corporation']],
                        'unit' => 'classification_requirements',
                        'effective_condition' => 'Classification and return form require confirmed ownership and elections for the tax year.',
                        'source_uri' => 'https://www.irs.gov/taxtopics/tc407',
                        'source_reference' => 'IRS Topic 407; entity classification and form references',
                    ],
                    [
                        'rule_key' => 'federal.self_employment.tax_module',
                        'value_type' => 'json',
                        'value_json' => ['modules' => ['individual_income_tax', 'self_employment_social_security_and_medicare', 'estimated_payments'], 'amounts_and_thresholds_are_year_specific' => true],
                        'unit' => 'module_catalog',
                        'effective_condition' => 'Applicability depends on the taxpayer and annual facts; verify current-year instructions.',
                        'source_uri' => 'https://www.irs.gov/businesses/small-businesses-self-employed/self-employed-individuals-tax-center',
                        'source_reference' => 'IRS Self-employed individuals tax center',
                    ],
                    [
                        'rule_key' => 'federal.employer_withholding_and_employment_taxes',
                        'value_type' => 'json',
                        'value_json' => ['modules' => ['federal_income_tax_withholding', 'social_security', 'medicare', 'FUTA'], 'publication' => 'Publication 15', 'annual_update_required' => true],
                        'unit' => 'module_catalog',
                        'effective_condition' => 'Employer duties, rates, wage bases, deposits, and forms vary by tax year and worker facts.',
                        'source_uri' => 'https://www.irs.gov/publications/p15',
                        'source_reference' => 'IRS Publication 15, Employer Tax Guide',
                    ],
                    [
                        'rule_key' => 'federal.s_corporation.election_and_reporting',
                        'value_type' => 'json',
                        'value_json' => ['election_required' => true, 'return_form' => '1120-S', 'shareholder_schedule' => 'Schedule K-1', 'payroll_obligations_may_apply' => true],
                        'unit' => 'entity_rules',
                        'effective_condition' => 'Use only after confirming valid S election and eligibility for the relevant tax year.',
                        'source_uri' => 'https://www.irs.gov/businesses/small-businesses-self-employed/s-corporations',
                        'source_reference' => 'IRS S corporations; eligibility and filing requirements',
                    ],
                ],
            ],
            [
                'code' => 'US-STATE-LOCAL-SALES-USE',
                'jurisdiction' => 'US-STATE',
                'tax_year' => 2026,
                'version' => '2026.1',
                'source_uri' => 'https://www.gao.gov/assets/gao-23-105359.pdf',
                'effective_from' => '2026-01-01 00:00:00',
                'effective_to' => '2026-12-31 23:59:59',
                'metadata' => [
                    'scope' => 'state_and_local_sales_use_tax_architecture',
                    'implementation_state' => 'catalog_only',
                    'source_reviewed_at' => $reviewedAt,
                    'sources' => [
                        'https://www.gao.gov/assets/gao-23-105359.pdf',
                        'https://www.streamlinedsalestax.org/docs/default-source/agreement/ssuta/ssuta-as-amended-through-10-08-24-with-hyperlinks-and-compiler-notes-at-end--clean---final-10-30-24.pdf?sfvrsn=6dfbf558_4',
                    ],
                    'source_freshness' => 'state_law_and_rate_data_not_yet_collected_for_2026',
                    'legal_review_required' => true,
                    'not_for_return_calculation' => true,
                ],
                'rules' => [
                    [
                        'rule_key' => 'sales_use.required_jurisdiction_facts',
                        'value_type' => 'json',
                        'value_json' => ['dimensions' => ['state', 'local_jurisdiction', 'seller_nexus', 'transaction_location', 'product_or_service_taxability', 'sourcing', 'exemption_certificate', 'marketplace_facilitator', 'filing_frequency', 'effective_dates']],
                        'unit' => 'required_configuration_dimensions',
                        'effective_condition' => 'Must be resolved from the selected state and local law; there is no single nationwide rate or threshold.',
                        'source_uri' => 'https://www.gao.gov/assets/gao-23-105359.pdf',
                        'source_reference' => 'GAO-23-105359; historical landscape through 2022, not current rate data',
                    ],
                    [
                        'rule_key' => 'sales_use.remote_seller_nexus',
                        'value_type' => 'json',
                        'value_json' => ['nexus_types' => ['physical', 'economic'], 'thresholds_and_measurement_period' => 'state_specific', 'marketplace_facilitator_rules' => 'state_specific'],
                        'unit' => 'jurisdiction_dependent',
                        'effective_condition' => 'Verify current statute, state department guidance, threshold and effective date for every configured state.',
                        'source_uri' => 'https://www.gao.gov/assets/gao-23-105359.pdf',
                        'source_reference' => 'GAO-23-105359; remote seller requirements and state variation',
                    ],
                    [
                        'rule_key' => 'sales_use.streamlined_agreement_scope',
                        'value_type' => 'json',
                        'value_json' => ['agreement_scope' => 'member_states_only', 'state_taxing_authority_preserved' => true, 'national_rate_table' => false],
                        'unit' => 'scope_constraint',
                        'effective_condition' => 'Agreement provisions apply within member-state scope; verify current membership and state-specific departures.',
                        'source_uri' => 'https://www.streamlinedsalestax.org/docs/default-source/agreement/ssuta/ssuta-as-amended-through-10-08-24-with-hyperlinks-and-compiler-notes-at-end--clean---final-10-30-24.pdf?sfvrsn=6dfbf558_4',
                        'source_reference' => 'SSUTA, amended through 2024-10-08, Sections 102–104',
                    ],
                ],
            ],
            [
                'code' => 'DE-NATIONAL-TAX',
                'jurisdiction' => 'DE',
                'tax_year' => 2026,
                'version' => '2026.1',
                'source_uri' => 'https://www.gesetze-im-internet.de/ustg_1980/',
                'effective_from' => '2026-01-01 00:00:00',
                'effective_to' => '2026-12-31 23:59:59',
                'metadata' => [
                    'scope' => 'german_national_tax_catalog',
                    'implementation_state' => 'catalog_only',
                    'source_reviewed_at' => $reviewedAt,
                    'sources' => [
                        'https://www.gesetze-im-internet.de/ustg_1980/__12.html',
                        'https://www.gesetze-im-internet.de/ustg_1980/__15.html',
                        'https://www.gesetze-im-internet.de/ustg_1980/__18.html',
                        'https://www.gesetze-im-internet.de/kstg_1977/__23.html',
                        'https://www.gesetze-im-internet.de/estg/',
                        'https://www.gesetze-im-internet.de/solzg_1995/__4.html',
                        'https://www.elster.de/eportal/formulare-leistungen/alleformulare',
                    ],
                    'legal_review_required' => true,
                    'not_for_return_calculation' => true,
                ],
                'rules' => [
                    [
                        'rule_key' => 'vat.rate.standard',
                        'value_type' => 'numeric',
                        'numeric_value' => '19.000000000000',
                        'unit' => 'percent',
                        'effective_condition' => 'Standard rate under UStG §12(1) for taxable supplies; supply classification, place/time rules, exemptions and special regimes still apply.',
                        'source_uri' => 'https://www.gesetze-im-internet.de/ustg_1980/__12.html',
                        'source_reference' => 'UStG §12(1); corroborated by BMF VAT glossary',
                    ],
                    [
                        'rule_key' => 'vat.rate.reduced',
                        'value_type' => 'numeric',
                        'numeric_value' => '7.000000000000',
                        'unit' => 'percent',
                        'effective_condition' => 'Only supplies enumerated in UStG §12(2) and associated annexes qualify; never infer from a generic product category.',
                        'source_uri' => 'https://www.gesetze-im-internet.de/ustg_1980/__12.html',
                        'source_reference' => 'UStG §12(2)',
                    ],
                    [
                        'rule_key' => 'vat.rate.zero_solar_scope',
                        'value_type' => 'json',
                        'value_json' => ['rate_percent' => '0', 'scope' => 'specified photovoltaic supplies and installation meeting statutory conditions'],
                        'unit' => 'conditional_rate',
                        'effective_condition' => 'Limited to UStG §12(3) statutory conditions; not a general zero rate for exports or other supplies.',
                        'source_uri' => 'https://www.gesetze-im-internet.de/ustg_1980/__12.html',
                        'source_reference' => 'UStG §12(3)',
                    ],
                    [
                        'rule_key' => 'vat.input_tax.deduction',
                        'value_type' => 'text',
                        'text_value' => 'Input VAT (Vorsteuer) deduction requires a separate eligibility and evidence assessment; a recorded purchase-tax amount is not automatically deductible.',
                        'unit' => 'eligibility_review_required',
                        'effective_condition' => 'Apply UStG §15 and related restrictions to transaction facts and supporting documents.',
                        'source_uri' => 'https://www.gesetze-im-internet.de/ustg_1980/__15.html',
                        'source_reference' => 'UStG §15',
                    ],
                    [
                        'rule_key' => 'vat.advance_return_periods',
                        'value_type' => 'json',
                        'value_json' => ['baseline' => 'calendar_quarter', 'monthly_if_previous_year_tax_exceeds_eur' => '9000', 'possible_exemption_if_previous_year_tax_not_exceeding_eur' => '2000', 'startup_and_special_rules_apply' => true],
                        'unit' => 'conditional_period_rule',
                        'effective_condition' => 'UStG §18(2) includes conditions, choices, startup rules and a temporary rule for tax periods 2021–2026; determine the taxpayer-specific period from the current law and assessment.',
                        'source_uri' => 'https://www.gesetze-im-internet.de/ustg_1980/__18.html',
                        'source_reference' => 'UStG §18(1)–(3), version reviewed 2026-12-18',
                    ],
                    [
                        'rule_key' => 'corporate_income_tax.rate_schedule',
                        'value_type' => 'json',
                        'value_json' => ['2026' => '15', '2027' => '15', '2028' => '14', '2029' => '13', '2030' => '12', '2031' => '11', '2032_onward' => '10', 'unit' => 'percent_of_taxable_income'],
                        'unit' => 'year_specific_rate_schedule',
                        'effective_condition' => 'Select the rate by assessment period under KStG §23; do not apply future rates to 2026.',
                        'source_uri' => 'https://www.gesetze-im-internet.de/kstg_1977/__23.html',
                        'source_reference' => 'KStG §23(1), text reviewed 2026-12-18',
                    ],
                    [
                        'rule_key' => 'trade_tax.municipal_factor_required',
                        'value_type' => 'json',
                        'value_json' => ['national_base_rate_percent' => '3.5', 'municipal_multiplier_required' => true, 'statutory_default_if_municipality_has_not_set_higher_rate_percent' => '280'],
                        'unit' => 'municipality_and_year_dependent',
                        'effective_condition' => 'Tax calculation also depends on the municipality, taxable trade income adjustments and taxpayer-specific allowances; collect the legally relevant business location(s).',
                        'source_uri' => 'https://www.gesetze-im-internet.de/gewstg/__11.html',
                        'source_reference' => 'GewStG §§11 and 16; local multiplier is set by the municipality',
                    ],
                    [
                        'rule_key' => 'payroll.wage_tax_withholding',
                        'value_type' => 'json',
                        'value_json' => ['category' => 'withholding_obligation', 'calculation_inputs_include_employee_tax_data' => true, 'submission_channel' => 'ELSTER forms listed; integration not established'],
                        'unit' => 'employer_withholding',
                        'effective_condition' => 'Not a corporate income-tax rate; calculation and reporting require employee-specific current tax features and payroll-period rules.',
                        'source_uri' => 'https://www.gesetze-im-internet.de/estg/__41a.html',
                        'source_reference' => 'EStG §§38–41a; ELSTER Lohnsteuer-Anmeldung',
                    ],
                    [
                        'rule_key' => 'solidarity_surcharge.rate_and_base',
                        'value_type' => 'json',
                        'value_json' => ['rate_percent' => '5.5', 'base' => 'statutory_assessment_base', 'conditions_and_caps_apply' => true],
                        'unit' => 'percent_of_assessment_base',
                        'effective_condition' => 'Apply SolzG §4 with its tax-base, threshold and limitation rules; do not treat as 5.5% of business revenue.',
                        'source_uri' => 'https://www.gesetze-im-internet.de/solzg_1995/__4.html',
                        'source_reference' => 'SolzG 1995 §4',
                    ],
                ],
            ],
            [
                'code' => 'DE-MUNICIPAL-TAX',
                'jurisdiction' => 'DE-LOCAL',
                'tax_year' => 2026,
                'version' => '2026.1',
                'source_uri' => 'https://www.gesetze-im-internet.de/gewstg/__16.html',
                'effective_from' => '2026-01-01 00:00:00',
                'effective_to' => '2026-12-31 23:59:59',
                'metadata' => [
                    'scope' => 'german_municipal_tax_configuration',
                    'implementation_state' => 'configuration_required',
                    'source_reviewed_at' => $reviewedAt,
                    'sources' => ['https://www.gesetze-im-internet.de/gewstg/__4.html', 'https://www.gesetze-im-internet.de/gewstg/__16.html', 'https://www.elster.de/eportal/formulare-leistungen/alleformulare'],
                    'legal_review_required' => true,
                    'not_for_return_calculation' => true,
                ],
                'rules' => [
                    [
                        'rule_key' => 'trade_tax.local_hebesatz',
                        'value_type' => 'text',
                        'text_value' => 'Municipal Hebesatz must be sourced for the correct municipality and tax year; no single national municipal multiplier is seeded.',
                        'unit' => 'municipality_and_year_required',
                        'effective_condition' => 'The municipality determines the rate under GewStG §16; verify the municipality that is entitled to levy tax and any multi-location allocation.',
                        'source_uri' => 'https://www.gesetze-im-internet.de/gewstg/__16.html',
                        'source_reference' => 'GewStG §§4, 16, 28–33; ELSTER also lists a trade-tax declaration and apportionment form',
                    ],
                ],
            ],
        ];

        foreach ($packs as $pack) {
            $rules = $pack['rules'];
            unset($pack['rules']);
            $pack['status'] = 'draft';
            $pack['source_hash'] = null;
            $pack['approved_by'] = null;
            $pack['approved_at'] = null;
            $pack['metadata'] = json_encode($pack['metadata'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            $pack['created_at'] = now();
            $pack['updated_at'] = now();

            DB::table('tax_rule_packs')->updateOrInsert(
                ['code' => $pack['code'], 'version' => $pack['version']],
                $pack,
            );

            $packId = DB::table('tax_rule_packs')
                ->where('code', $pack['code'])
                ->where('version', $pack['version'])
                ->value('id');

            foreach ($rules as $rule) {
                $rule['tax_rule_pack_id'] = $packId;
                $rule['numeric_value'] = $rule['numeric_value'] ?? null;
                $rule['text_value'] = $rule['text_value'] ?? null;
                $rule['value_json'] = array_key_exists('value_json', $rule)
                    ? json_encode($rule['value_json'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)
                    : null;
                $rule['requires_legal_review'] = true;
                $rule['created_at'] = now();
                $rule['updated_at'] = now();

                DB::table('tax_rules')->updateOrInsert(
                    ['tax_rule_pack_id' => $packId, 'rule_key' => $rule['rule_key']],
                    $rule,
                );
            }
        }
    }
}
