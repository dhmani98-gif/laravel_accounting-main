<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use RuntimeException;

class TaxMappingService
{
    /**
     * Calculate a tax form from posted journal lines and persisted field mappings.
     *
     * The returned payload is deliberately framework-friendly and contains:
     * - fields: rounded values ready for rendering;
     * - facts: unrounded account/tag aggregates;
     * - validations: blocking and warning messages;
     * - provenance: journal-line sources for every calculated field.
     */
    public function calculateForm(
        int $companyId,
        int $taxFormDefinitionId,
        string $periodStart,
        string $periodEnd,
        ?int $taxProfileId = null,
    ): array {
        if ($periodStart > $periodEnd) {
            throw new InvalidArgumentException('The tax period start must be before or equal to its end.');
        }

        $definition = DB::table('tax_form_definitions')
            ->where('id', $taxFormDefinitionId)
            ->first();

        if (! $definition) {
            throw new InvalidArgumentException('The requested tax form definition does not exist.');
        }

        $fields = DB::table('tax_form_fields')
            ->where('tax_form_definition_id', $taxFormDefinitionId)
            ->orderBy('id')
            ->get();

        $this->ensureDefaultSaudiVatMappings($companyId, $definition, $fields);

        $mappings = DB::table('tax_form_field_account_mappings as mapping')
            ->join('accounts', 'accounts.id', '=', 'mapping.account_id')
            ->whereIn('mapping.tax_form_field_id', $fields->pluck('id'))
            ->where('accounts.company_id', $companyId)
            ->where(function ($query) use ($companyId): void {
                $query->whereNull('mapping.company_id')
                    ->orWhere('mapping.company_id', $companyId);
            })
            ->select([
                'mapping.id as mapping_id',
                'mapping.tax_form_field_id',
                'mapping.company_id as mapping_company_id',
                'mapping.tax_tag',
                'mapping.direction',
                'mapping.allocation_percent',
                'mapping.mapping_mode',
                'accounts.id as account_id',
                'accounts.code as account_code',
                'accounts.name as account_name',
                'accounts.account_type',
            ])
            ->get();

        $accountIds = $mappings->pluck('account_id')->unique()->values();
        $lines = $this->journalLines($companyId, $periodStart, $periodEnd, $accountIds);
        $fieldsById = $fields->keyBy('id');
        $mappingsByField = $this->effectiveMappings($mappings, $companyId);

        $result = [
            'form' => [
                'id' => (int) $definition->id,
                'code' => $definition->code,
                'name' => $definition->name,
                'jurisdiction' => $definition->jurisdiction,
                'tax_year' => (int) $definition->tax_year,
                'version' => $definition->version,
                'company_id' => $companyId,
                'tax_profile_id' => $taxProfileId,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
            ],
            'fields' => [],
            'facts' => [],
            'validations' => [],
        ];

        $currency = $taxProfileId
            ? $this->profileCurrency($taxProfileId)
            : DB::table('companies')->where('id', $companyId)->value('currency');

        $formulaFields = [];

        foreach ($fields as $field) {
            $formula = trim((string) ($field->formula ?? ''));
            if ($formula !== '') {
                $formulaFields[] = $field;

                continue;
            }

            $fieldMappings = $mappingsByField->get($field->id, collect());
            $fieldLines = collect();
            $rawValue = '0';
            $fieldFacts = [];

            if ((bool) $field->is_required && $fieldMappings->isEmpty()) {
                $result['validations'][] = [
                    'rule_code' => 'required_mapping_missing',
                    'severity' => 'error',
                    'field_key' => $field->field_key,
                    'message' => 'A required tax field has no account mapping and cannot be calculated reliably.',
                ];
            }

            foreach ($fieldMappings as $mapping) {
                $mappingLines = $lines->where('account_id', (int) $mapping->account_id);
                $amount = $this->amountForMapping($mappingLines, $mapping);

                if ($mapping->mapping_mode === 'exclude') {
                    $amount = $this->decimalMultiply($amount, '-1');
                }

                if ($mapping->allocation_percent !== null) {
                    $amount = $this->decimalMultiply(
                        $amount,
                        $this->decimalDivide((string) $mapping->allocation_percent, '100')
                    );
                }

                $rawValue = $this->decimalAdd($rawValue, $amount);
                $fieldLines = $fieldLines->merge($mappingLines);

                $factKey = $mapping->tax_tag ?: 'account.' . $mapping->account_code;
                $result['facts'][$factKey] = $this->decimalAdd(
                    $result['facts'][$factKey] ?? '0',
                    $amount
                );
                $fieldFacts[] = [
                    'fact_key' => $factKey,
                    'mapping_id' => (int) $mapping->mapping_id,
                    'account_id' => (int) $mapping->account_id,
                    'account_code' => $mapping->account_code,
                    'amount' => $amount,
                ];
            }

            $scale = max(0, min(12, (int) $field->scale));
            $reportedValue = $this->decimalRound($rawValue, $scale, (string) $field->rounding_policy);
            $roundingDifference = $this->decimalSubtract($reportedValue, $rawValue);
            $validationMessages = $this->validateField($field, $reportedValue);

            if (
                strtoupper((string) $definition->jurisdiction) === 'SA'
                && $field->field_key === 'standard_rated_purchases_vat'
                && $this->decimalCompare($reportedValue, '0') > 0
            ) {
                $validationMessages[] = [
                    'rule_code' => 'input_vat_eligibility_review',
                    'severity' => 'warning',
                    'message' => 'Verify input VAT deduction eligibility and supporting ZATCA-compliant tax invoices before filing.',
                    'context' => ['reported_value' => $reportedValue],
                ];
            }

            foreach ($validationMessages as $validation) {
                $result['validations'][] = array_merge($validation, [
                    'field_key' => $field->field_key,
                ]);
            }

            $result['fields'][$field->field_key] = [
                'field_id' => (int) $field->id,
                'form_line' => $field->form_line,
                'label' => $field->label,
                'raw_value' => $rawValue,
                'reported_value' => $reportedValue,
                'rounding_difference' => $roundingDifference,
                'currency' => $currency,
                'provenance' => [
                    'period_start' => $periodStart,
                    'period_end' => $periodEnd,
                    'tax_profile_id' => $taxProfileId,
                    'mappings' => $fieldFacts,
                    'journal_line_ids' => $fieldLines->pluck('journal_line_id')->unique()->values()->all(),
                ],
            ];
        }

        $this->evaluateFormulaFields($formulaFields, $result, $periodStart, $periodEnd, $taxProfileId, $currency);

        return $result;
    }

    /**
     * Recalculate non-overridden formula fields for an existing run after a manual override.
     */
    public function recalculateFormulaFieldsForRun(int $taxReturnRunId): void
    {
        $run = DB::table('tax_return_runs')->where('id', $taxReturnRunId)->first();
        if (! $run) {
            return;
        }

        $rows = DB::table('tax_return_values as value')
            ->join('tax_form_fields as field', 'field.id', '=', 'value.tax_form_field_id')
            ->where('value.tax_return_run_id', $taxReturnRunId)
            ->select([
                'value.id as value_id',
                'value.reported_numeric_value',
                'value.is_overridden',
                'field.field_key',
                'field.formula',
                'field.scale',
                'field.rounding_policy',
            ])
            ->orderBy('field.id')
            ->get();

        $currentValues = [];
        $pending = [];

        foreach ($rows as $row) {
            $formula = trim((string) ($row->formula ?? ''));
            if ($formula !== '' && ! (bool) $row->is_overridden) {
                $pending[] = $row;
            } else {
                $currentValues[$row->field_key] = (string) ($row->reported_numeric_value ?? '0');
            }
        }

        $maxPasses = count($pending) + 1;
        for ($pass = 0; $pass < $maxPasses && ! empty($pending); $pass++) {
            $remaining = [];
            $progressed = false;

            foreach ($pending as $row) {
                $refs = $this->extractFormulaReferences((string) $row->formula);
                $ready = true;
                foreach ($refs as $ref) {
                    if (! array_key_exists($ref, $currentValues)) {
                        $ready = false;
                        break;
                    }
                }

                if (! $ready) {
                    $remaining[] = $row;
                    continue;
                }

                $rawValue = $this->evaluateFormula((string) $row->formula, $currentValues);
                $scale = max(0, min(12, (int) $row->scale));
                $reportedValue = $this->decimalRound($rawValue, $scale, (string) $row->rounding_policy);
                $roundingDifference = $this->decimalSubtract($reportedValue, $rawValue);

                DB::table('tax_return_values')->where('id', $row->value_id)->update([
                    'raw_numeric_value' => $rawValue,
                    'reported_numeric_value' => $reportedValue,
                    'rounding_difference' => $roundingDifference,
                    'updated_at' => now(),
                ]);

                $currentValues[$row->field_key] = $reportedValue;
                $progressed = true;
            }

            $pending = $remaining;
            if (! $progressed) {
                break;
            }
        }
    }

    /**
     * Persist calculated fields and facts for an existing TaxReturnRun.
     * Existing values for the same run are replaced atomically.
     */
    public function persistCalculation(int $taxReturnRunId, array $calculation): void
    {
        if (! isset($calculation['form']['period_start'], $calculation['form']['period_end'])) {
            throw new InvalidArgumentException('A calculation payload must include its tax period.');
        }

        DB::transaction(function () use ($taxReturnRunId, $calculation): void {
            $run = DB::table('tax_return_runs')->where('id', $taxReturnRunId)->lockForUpdate()->first();
            if (! $run) {
                throw new InvalidArgumentException('The requested tax return run does not exist.');
            }

            DB::table('tax_return_values')->where('tax_return_run_id', $taxReturnRunId)->delete();
            DB::table('tax_validations')->where('tax_return_run_id', $taxReturnRunId)->delete();

            foreach ($calculation['fields'] as $field) {
                DB::table('tax_return_values')->insert([
                    'tax_return_run_id' => $taxReturnRunId,
                    'tax_form_field_id' => $field['field_id'],
                    'raw_numeric_value' => $field['raw_value'],
                    'reported_numeric_value' => $field['reported_value'],
                    'text_value' => null,
                    'currency' => $field['currency'],
                    'rounding_difference' => $field['rounding_difference'],
                    'provenance' => json_encode($field['provenance'], JSON_THROW_ON_ERROR),
                    'calculation_trace' => json_encode([
                        'form' => $calculation['form'],
                        'field_key' => $field['label'],
                    ], JSON_THROW_ON_ERROR),
                    'is_overridden' => false,
                    'overridden_by' => null,
                    'override_reason' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            foreach ($calculation['validations'] as $validation) {
                DB::table('tax_validations')->insert([
                    'tax_return_run_id' => $taxReturnRunId,
                    'rule_code' => $validation['rule_code'],
                    'severity' => $validation['severity'],
                    'status' => 'open',
                    'field_key' => $validation['field_key'] ?? null,
                    'message' => $validation['message'],
                    'context' => json_encode($validation['context'] ?? [], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $currency = collect($calculation['fields'])
                ->pluck('currency')
                ->filter()
                ->first();

            foreach ($calculation['facts'] as $factKey => $factValue) {
                DB::table('tax_facts')->insert([
                    'company_id' => $calculation['form']['company_id'],
                    'tax_profile_id' => $calculation['form']['tax_profile_id'] ?? null,
                    'fact_key' => $factKey,
                    'value_type' => 'decimal',
                    'numeric_value' => $factValue,
                    'text_value' => null,
                    'value_json' => null,
                    'currency' => $currency,
                    'period_start' => $calculation['form']['period_start'],
                    'period_end' => $calculation['form']['period_end'],
                    'source_hash' => null,
                    'provenance' => json_encode([
                        'tax_return_run_id' => $taxReturnRunId,
                        'form' => $calculation['form'],
                    ], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            $hasBlockingErrors = collect($calculation['validations'])
                ->contains(fn (array $validation): bool => ($validation['severity'] ?? 'error') === 'error');

            DB::table('tax_return_runs')->where('id', $taxReturnRunId)->update([
                'status' => $hasBlockingErrors ? 'validation_failed' : 'calculated',
                'summary' => json_encode([
                    'field_count' => count($calculation['fields']),
                    'fact_count' => count($calculation['facts']),
                    'validation_count' => count($calculation['validations']),
                    'error_count' => collect($calculation['validations'])->where('severity', 'error')->count(),
                    'warning_count' => collect($calculation['validations'])->where('severity', 'warning')->count(),
                ], JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
        });
    }

    private function journalLines(int $companyId, string $periodStart, string $periodEnd, $accountIds)
    {
        if ($accountIds->isEmpty()) {
            return collect();
        }

        return DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where('journal_entries.company_id', $companyId)
            ->where('journal_entries.status', 'posted')
            ->whereBetween('journal_entries.entry_date', [$periodStart, $periodEnd])
            ->whereIn('journal_lines.account_id', $accountIds)
            ->select([
                'journal_lines.id as journal_line_id',
                'journal_lines.account_id',
                'journal_lines.debit',
                'journal_lines.credit',
                'journal_entries.entry_date',
                'journal_entries.entry_number',
            ])
            ->orderBy('journal_lines.id')
            ->get();
    }

    private function effectiveMappings($mappings, int $companyId)
    {
        return $mappings
            ->groupBy('tax_form_field_id')
            ->map(function ($fieldMappings) use ($companyId) {
                $companyMappings = $fieldMappings->where('mapping_company_id', $companyId);

                return $companyMappings->isNotEmpty()
                    ? $companyMappings->values()
                    : $fieldMappings->whereNull('mapping_company_id')->values();
            });
    }

    private function amountForMapping($lines, object $mapping): string
    {
        $direction = strtolower((string) ($mapping->direction ?: 'both'));
        $amount = '0';

        foreach ($lines as $line) {
            $value = match ($direction) {
                'debit' => (string) $line->debit,
                'credit' => (string) $line->credit,
                'net' => $this->decimalSubtract((string) $line->debit, (string) $line->credit),
                default => $this->normalBalanceAmount($line, (string) $mapping->account_type),
            };
            $amount = $this->decimalAdd($amount, $value);
        }

        return $amount;
    }

    private function normalBalanceAmount(object $line, string $accountType): string
    {
        $debitAccounts = ['asset', 'expense', 'cogs'];
        return in_array($accountType, $debitAccounts, true)
            ? $this->decimalSubtract((string) $line->debit, (string) $line->credit)
            : $this->decimalSubtract((string) $line->credit, (string) $line->debit);
    }

    private function validateField(object $field, string $value): array
    {
        $rules = json_decode((string) ($field->validation_rules ?? '[]'), true) ?: [];
        $validations = [];

        if (($field->is_required ?? false)
            && $this->decimalCompare($value, '0') === 0
            && ($field->zero_policy ?? 'emit_zero') === 'omit') {
            $validations[] = [
                'rule_code' => 'required_non_zero',
                'severity' => 'error',
                'message' => 'The required tax field must contain a non-zero value.',
            ];
        }

        if (isset($rules['min']) && $this->decimalCompare($value, (string) $rules['min']) < 0) {
            $validations[] = [
                'rule_code' => 'field_minimum',
                'severity' => $rules['min_severity'] ?? 'error',
                'message' => 'The calculated value is below the configured minimum.',
                'context' => ['min' => $rules['min'], 'value' => $value],
            ];
        }

        if (isset($rules['max']) && $this->decimalCompare($value, (string) $rules['max']) > 0) {
            $validations[] = [
                'rule_code' => 'field_maximum',
                'severity' => $rules['max_severity'] ?? 'error',
                'message' => 'The calculated value exceeds the configured maximum.',
                'context' => ['max' => $rules['max'], 'value' => $value],
            ];
        }

        return $validations;
    }

    private function profileCurrency(int $taxProfileId): ?string
    {
        return DB::table('tax_profiles')->where('id', $taxProfileId)->value('currency');
    }

    private function ensureDefaultSaudiVatMappings(int $companyId, object $definition, $fields): void
    {
        if (strtoupper((string) $definition->jurisdiction) !== 'SA' || ! str_starts_with((string) $definition->code, 'SA-VAT-')) {
            return;
        }

        $defaults = [
            'standard_rated_sales_amount' => ['code' => '4101', 'include_children' => true, 'tax_tag' => 'sa_vat.output.standard_base', 'direction' => 'both'],
            'standard_rated_sales_vat' => ['code' => '2105', 'include_children' => false, 'tax_tag' => 'sa_vat.output.standard_tax', 'direction' => 'both'],
            'standard_rated_purchases_amount' => ['code' => '5101', 'include_children' => true, 'tax_tag' => 'sa_vat.input.standard_base', 'direction' => 'both'],
            'standard_rated_purchases_vat' => ['code' => '1107', 'include_children' => false, 'tax_tag' => 'sa_vat.input.standard_tax', 'direction' => 'both'],
        ];

        $fieldsByKey = $fields->keyBy('field_key');

        foreach ($defaults as $fieldKey => $spec) {
            $field = $fieldsByKey->get($fieldKey);
            if (! $field) {
                continue;
            }

            $hasCompanyMapping = DB::table('tax_form_field_account_mappings')
                ->where('tax_form_field_id', $field->id)
                ->where('company_id', $companyId)
                ->exists();

            if ($hasCompanyMapping) {
                continue;
            }

            $rootAccount = DB::table('accounts')
                ->where('company_id', $companyId)
                ->where('code', $spec['code'])
                ->first();

            if (! $rootAccount) {
                continue;
            }

            $accountIds = collect([(int) $rootAccount->id]);
            if ($spec['include_children']) {
                $childIds = DB::table('accounts')
                    ->where('company_id', $companyId)
                    ->where('parent_id', $rootAccount->id)
                    ->pluck('id')
                    ->map(fn ($id): int => (int) $id);
                $accountIds = $accountIds->merge($childIds)->unique()->values();
            }

            $now = now();
            foreach ($accountIds as $accountId) {
                DB::table('tax_form_field_account_mappings')->updateOrInsert(
                    [
                        'tax_form_field_id' => $field->id,
                        'company_id' => $companyId,
                        'account_id' => $accountId,
                        'tax_tag' => $spec['tax_tag'],
                    ],
                    [
                        'direction' => $spec['direction'],
                        'allocation_percent' => null,
                        'mapping_mode' => 'include',
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }
        }
    }

    private function evaluateFormulaFields(
        array $formulaFields,
        array &$result,
        string $periodStart,
        string $periodEnd,
        ?int $taxProfileId,
        ?string $currency,
    ): void {
        if (empty($formulaFields)) {
            return;
        }

        $rawValues = [];
        foreach ($result['fields'] as $key => $fieldData) {
            $rawValues[$key] = (string) $fieldData['raw_value'];
        }

        $pending = $formulaFields;
        $maxPasses = count($pending) + 1;

        for ($pass = 0; $pass < $maxPasses && ! empty($pending); $pass++) {
            $remaining = [];
            $progressed = false;

            foreach ($pending as $field) {
                $formula = trim((string) $field->formula);
                $refs = $this->extractFormulaReferences($formula);
                $ready = true;
                foreach ($refs as $ref) {
                    if (! array_key_exists($ref, $rawValues)) {
                        $ready = false;
                        break;
                    }
                }

                if (! $ready) {
                    $remaining[] = $field;
                    continue;
                }

                $rawValue = $this->evaluateFormula($formula, $rawValues);
                $scale = max(0, min(12, (int) $field->scale));
                $reportedValue = $this->decimalRound($rawValue, $scale, (string) $field->rounding_policy);
                $roundingDifference = $this->decimalSubtract($reportedValue, $rawValue);
                $validationMessages = $this->validateField($field, $reportedValue);

                foreach ($validationMessages as $validation) {
                    $result['validations'][] = array_merge($validation, [
                        'field_key' => $field->field_key,
                    ]);
                }

                $journalLineIds = collect($refs)
                    ->flatMap(fn (string $ref): array => $result['fields'][$ref]['provenance']['journal_line_ids'] ?? [])
                    ->unique()
                    ->values()
                    ->all();

                $result['fields'][$field->field_key] = [
                    'field_id' => (int) $field->id,
                    'form_line' => $field->form_line,
                    'label' => $field->label,
                    'raw_value' => $rawValue,
                    'reported_value' => $reportedValue,
                    'rounding_difference' => $roundingDifference,
                    'currency' => $currency,
                    'provenance' => [
                        'period_start' => $periodStart,
                        'period_end' => $periodEnd,
                        'tax_profile_id' => $taxProfileId,
                        'formula' => $formula,
                        'referenced_fields' => $refs,
                        'mappings' => [],
                        'journal_line_ids' => $journalLineIds,
                    ],
                ];

                $rawValues[$field->field_key] = $rawValue;
                $progressed = true;
            }

            $pending = $remaining;
            if (! $progressed) {
                break;
            }
        }

        if (! empty($pending)) {
            $unresolved = implode(', ', array_map(fn (object $f): string => (string) $f->field_key, $pending));
            throw new RuntimeException('Unresolvable or cyclic tax form formulas for fields: ' . $unresolved);
        }
    }

    /**
     * @return list<string>
     */
    private function extractFormulaReferences(string $formula): array
    {
        preg_match_all('/[a-zA-Z_][a-zA-Z0-9_]*/', $formula, $matches);

        return array_values(array_unique($matches[0] ?? []));
    }

    /**
     * Safe arbitrary-precision arithmetic parser supporting +, -, *, /, parentheses, numbers, and field references.
     *
     * @param  array<string, string>  $variables
     */
    private function evaluateFormula(string $formula, array $variables): string
    {
        $tokens = $this->tokenizeFormula($formula);
        $position = 0;
        $value = $this->parseAdditive($tokens, $position, $variables);

        if ($position !== count($tokens)) {
            throw new InvalidArgumentException('Unexpected token in tax form formula: ' . ($tokens[$position]['value'] ?? ''));
        }

        return $value;
    }

    /**
     * @return list<array{type: string, value: string}>
     */
    private function tokenizeFormula(string $formula): array
    {
        $tokens = [];
        $length = strlen($formula);
        $i = 0;

        while ($i < $length) {
            $char = $formula[$i];
            if (ctype_space($char)) {
                $i++;
                continue;
            }

            if (in_array($char, ['+', '-', '*', '/', '(', ')'], true)) {
                $tokens[] = ['type' => $char, 'value' => $char];
                $i++;
                continue;
            }

            if (preg_match('/\G\d+(?:\.\d+)?/', $formula, $match, 0, $i) === 1) {
                $tokens[] = ['type' => 'number', 'value' => $match[0]];
                $i += strlen($match[0]);
                continue;
            }

            if (preg_match('/\G[a-zA-Z_][a-zA-Z0-9_]*/', $formula, $match, 0, $i) === 1) {
                $tokens[] = ['type' => 'ident', 'value' => $match[0]];
                $i += strlen($match[0]);
                continue;
            }

            throw new InvalidArgumentException('Invalid character in tax form formula: ' . $char);
        }

        return $tokens;
    }

    private function parseAdditive(array $tokens, int &$position, array $variables): string
    {
        $left = $this->parseMultiplicative($tokens, $position, $variables);

        while ($position < count($tokens) && in_array($tokens[$position]['type'], ['+', '-'], true)) {
            $op = $tokens[$position]['type'];
            $position++;
            $right = $this->parseMultiplicative($tokens, $position, $variables);
            $left = $op === '+' ? $this->decimalAdd($left, $right) : $this->decimalSubtract($left, $right);
        }

        return $left;
    }

    private function parseMultiplicative(array $tokens, int &$position, array $variables): string
    {
        $left = $this->parseUnary($tokens, $position, $variables);

        while ($position < count($tokens) && in_array($tokens[$position]['type'], ['*', '/'], true)) {
            $op = $tokens[$position]['type'];
            $position++;
            $right = $this->parseUnary($tokens, $position, $variables);
            $left = $op === '*' ? $this->decimalMultiply($left, $right) : $this->decimalDivide($left, $right);
        }

        return $left;
    }

    private function parseUnary(array $tokens, int &$position, array $variables): string
    {
        if ($position < count($tokens) && in_array($tokens[$position]['type'], ['+', '-'], true)) {
            $op = $tokens[$position]['type'];
            $position++;
            $operand = $this->parseUnary($tokens, $position, $variables);

            return $op === '-' ? $this->decimalMultiply($operand, '-1') : $operand;
        }

        return $this->parsePrimary($tokens, $position, $variables);
    }

    private function parsePrimary(array $tokens, int &$position, array $variables): string
    {
        if ($position >= count($tokens)) {
            throw new InvalidArgumentException('Unexpected end of tax form formula.');
        }

        $token = $tokens[$position];

        if ($token['type'] === 'number') {
            $position++;

            return $this->decimalAdd($token['value'], '0');
        }

        if ($token['type'] === 'ident') {
            $position++;
            if (! array_key_exists($token['value'], $variables)) {
                throw new InvalidArgumentException('Unknown field reference in tax form formula: ' . $token['value']);
            }

            return $this->decimalAdd((string) $variables[$token['value']], '0');
        }

        if ($token['type'] === '(') {
            $position++;
            $value = $this->parseAdditive($tokens, $position, $variables);
            if ($position >= count($tokens) || $tokens[$position]['type'] !== ')') {
                throw new InvalidArgumentException('Unclosed parenthesis in tax form formula.');
            }
            $position++;

            return $value;
        }

        throw new InvalidArgumentException('Unexpected token in tax form formula: ' . $token['value']);
    }

    private function decimalAdd(string $left, string $right): string
    {
        return bcadd($left, $right, 12);
    }

    private function decimalSubtract(string $left, string $right): string
    {
        return bcsub($left, $right, 12);
    }

    private function decimalMultiply(string $left, string $right): string
    {
        return bcmul($left, $right, 12);
    }

    private function decimalDivide(string $left, string $right): string
    {
        if (bccomp($right, '0', 12) === 0) {
            throw new RuntimeException('Cannot divide a tax mapping amount by zero.');
        }

        return bcdiv($left, $right, 12);
    }

    private function decimalCompare(string $left, string $right): int
    {
        return bccomp($left, $right, 12);
    }

    private function decimalRound(string $value, int $scale, string $policy): string
    {
        if ($policy !== 'half_up') {
            throw new InvalidArgumentException('Unsupported tax rounding policy: ' . $policy);
        }

        $negative = bccomp($value, '0', 12) < 0;
        $absolute = $negative ? bcmul($value, '-1', 12) : $value;
        $factor = bcpow('10', (string) $scale, 12);
        $scaled = bcmul($absolute, $factor, 12);
        $rounded = bcadd($scaled, '0.5', 0);
        $result = bcdiv($rounded, $factor, $scale);

        return $negative && bccomp($result, '0', $scale) !== 0 ? '-' . $result : $result;
    }
}
