<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\TaxMappingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

class TaxFormController extends Controller
{
    public function __construct(
        private readonly TaxMappingService $taxMappingService,
    ) {
    }

    public function page(Request $request)
    {
        $companyId = $this->companyId($request);
        $company = DB::table('companies')
            ->where('id', $companyId)
            ->select(['id', 'name', 'country_code', 'currency', 'tax_number'])
            ->first();

        $definitions = DB::table('tax_form_definitions')
            ->where('status', '!=', 'retired')
            ->orderByDesc('tax_year')
            ->orderBy('jurisdiction')
            ->orderBy('code')
            ->get();

        $runs = DB::table('tax_return_runs as run')
            ->join('tax_form_definitions as form', 'form.id', '=', 'run.tax_form_definition_id')
            ->where('run.company_id', $companyId)
            ->select([
                'run.id',
                'run.status',
                'run.period_start',
                'run.period_end',
                'run.updated_at',
                'form.code as form_code',
                'form.name as form_name',
                'form.jurisdiction',
                'form.period_type',
            ])
            ->orderByDesc('run.id')
            ->limit(20)
            ->get();

        return view('tax.forms', [
            'company' => $company,
            'definitions' => $definitions,
            'runs' => $runs,
            'canManageAccounts' => (bool) $request->user()?->hasPermission('manage_accounts'),
            'currencies' => config('payment.currencies', []),
            'gateways' => config('payment.gateways', []),
        ]);
    }

    public function definitions(Request $request): JsonResponse
    {
        $query = DB::table('tax_form_definitions')
            ->where('status', '!=', 'retired')
            ->orderByDesc('tax_year')
            ->orderBy('jurisdiction')
            ->orderBy('code');

        if ($request->filled('jurisdiction')) {
            $query->where('jurisdiction', $request->string('jurisdiction')->toString());
        }

        if ($request->filled('tax_year')) {
            $query->where('tax_year', $request->integer('tax_year'));
        }

        return response()->json([
            'data' => $query->get()->map(fn (object $definition): array => [
                'id' => (int) $definition->id,
                'code' => $definition->code,
                'name' => $definition->name,
                'jurisdiction' => $definition->jurisdiction,
                'tax_year' => (int) $definition->tax_year,
                'period_type' => $definition->period_type,
                'version' => $definition->version,
                'status' => $definition->status,
                'supported_outputs' => $this->decodeJson($definition->supported_outputs, []),
            ])->values(),
        ]);
    }

    public function createRun(Request $request, int $taxFormDefinitionId): JsonResponse
    {
        $validated = $request->validate([
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'tax_profile_id' => ['nullable', 'integer', 'gt:0'],
        ]);

        $companyId = $this->companyId($request);
        $definition = DB::table('tax_form_definitions')->where('id', $taxFormDefinitionId)->first();

        abort_if(! $definition, 404, 'Tax form definition not found.');
        abort_unless(
            in_array($definition->status, ['approved', 'active', 'published'], true),
            409,
            'This tax form is not approved for return preparation.'
        );

        $companyCountry = strtoupper((string) DB::table('companies')->where('id', $companyId)->value('country_code'));
        $formCountry = strtoupper(substr((string) $definition->jurisdiction, 0, 2));
        abort_unless(
            $companyCountry !== '' && $companyCountry === $formCountry,
            422,
            'The tax form jurisdiction does not match the current company.'
        );

        $periodStart = Carbon::parse($validated['period_start'])->toDateString();
        $periodEnd = Carbon::parse($validated['period_end'])->toDateString();
        $this->assertPeriodMatchesDefinition($definition, $periodStart, $periodEnd);
        $taxProfileId = isset($validated['tax_profile_id']) ? (int) $validated['tax_profile_id'] : null;
        $requiresConfiguredProfile = in_array($formCountry, ['US', 'DE'], true);
        abort_if(
            $requiresConfiguredProfile && $taxProfileId === null,
            422,
            'A configured tax profile is required for U.S. and German tax return preparation.'
        );

        if ($taxProfileId !== null) {
            $profile = DB::table('tax_profiles')
                ->where('id', $taxProfileId)
                ->where('company_id', $companyId)
                ->first();
            abort_unless($profile, 422, 'The tax profile does not belong to the current company.');
            abort_unless(
                $profile->jurisdiction === $definition->jurisdiction,
                422,
                'The tax profile jurisdiction does not match the selected form.'
            );
            abort_unless(
                (int) $profile->tax_year === (int) $definition->tax_year,
                422,
                'The tax profile year does not match the selected form.'
            );

            if ($requiresConfiguredProfile) {
                $profileSettings = $this->decodeJson($profile->settings ?? null, []);
                abort_unless(
                    ($profileSettings['profile_configuration_status'] ?? null) === 'configured',
                    422,
                    'Complete the entity, jurisdiction, tax year, and filing-period settings before preparing this return.'
                );
            }
        }

        $idempotencyKey = trim((string) $request->header('Idempotency-Key', ''));
        abort_if(mb_strlen($idempotencyKey) > 160, 422, 'The Idempotency-Key header may not exceed 160 characters.');
        $idempotencyKey = $idempotencyKey !== ''
            ? $idempotencyKey
            : sprintf('tax-run:%d:%d:%s:%s', $companyId, $taxFormDefinitionId, $periodStart, $periodEnd);

        [$runId, $created] = DB::transaction(function () use (
            $request,
            $companyId,
            $taxFormDefinitionId,
            $taxProfileId,
            $periodStart,
            $periodEnd,
            $idempotencyKey,
        ): array {
            $existing = DB::table('tax_return_runs')
                ->where('idempotency_key', $idempotencyKey)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                abort_unless((int) $existing->company_id === $companyId, 409, 'This Idempotency-Key has already been used.');

                $existingProfileId = $existing->tax_profile_id === null ? null : (int) $existing->tax_profile_id;
                abort_unless(
                    (int) $existing->tax_form_definition_id === $taxFormDefinitionId
                        && $existingProfileId === $taxProfileId
                        && $existing->period_start === $periodStart
                        && $existing->period_end === $periodEnd,
                    409,
                    'This Idempotency-Key was already used for a different tax return request.'
                );

                return [(int) $existing->id, false];
            }

            $runId = DB::table('tax_return_runs')->insertGetId([
                'company_id' => $companyId,
                'tax_profile_id' => $taxProfileId,
                'tax_form_definition_id' => $taxFormDefinitionId,
                'run_type' => 'original',
                'status' => 'draft',
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'idempotency_key' => $idempotencyKey,
                'prepared_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $calculation = $this->taxMappingService->calculateForm(
                $companyId,
                $taxFormDefinitionId,
                $periodStart,
                $periodEnd,
                $taxProfileId,
            );
            $this->taxMappingService->persistCalculation($runId, $calculation);

            return [(int) $runId, true];
        });

        return $this->showRun($request, $runId, $created ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    private function assertPeriodMatchesDefinition(object $definition, string $periodStart, string $periodEnd): void
    {
        $start = Carbon::parse($periodStart);
        $end = Carbon::parse($periodEnd);
        $taxYear = (int) $definition->tax_year;

        abort_unless(
            $start->year === $taxYear && $end->year === $taxYear,
            422,
            'The tax return period must fall within the form tax year.'
        );

        $matchesPeriodType = match (strtolower((string) $definition->period_type)) {
            'annual', 'year', 'yearly' => $start->format('m-d') === '01-01' && $end->format('m-d') === '12-31',
            'monthly', 'month' => $start->format('Y-m') === $end->format('Y-m')
                && $start->day === 1
                && $end->isLastOfMonth(),
            'quarter', 'quarterly' => in_array($start->month, [1, 4, 7, 10], true)
                && $start->day === 1
                && $end->toDateString() === $start->copy()->addMonths(3)->subDay()->toDateString(),
            default => false,
        };

        abort_unless(
            $matchesPeriodType,
            422,
            'The tax return period does not match the form period type.'
        );
    }

    public function showRun(Request $request, int $taxReturnRunId, int $status = Response::HTTP_OK): JsonResponse
    {
        $run = $this->runForCompany($request, $taxReturnRunId);
        $values = DB::table('tax_return_values as value')
            ->join('tax_form_fields as field', 'field.id', '=', 'value.tax_form_field_id')
            ->where('value.tax_return_run_id', $run->id)
            ->select([
                'field.id as field_id',
                'field.field_key',
                'field.form_line',
                'field.label',
                'field.data_type',
                'field.scale',
                'field.formula',
                'value.raw_numeric_value',
                'value.reported_numeric_value',
                'value.text_value',
                'value.currency',
                'value.rounding_difference',
                'value.provenance',
                'value.calculation_trace',
                'value.is_overridden',
                'value.override_reason',
            ])
            ->orderBy('field.id')
            ->get()
            ->map(fn (object $value): array => [
                'field_id' => (int) $value->field_id,
                'field_key' => $value->field_key,
                'form_line' => $value->form_line,
                'label' => $value->label,
                'data_type' => $value->data_type,
                'scale' => (int) $value->scale,
                'formula' => $value->formula,
                'is_formula' => filled($value->formula),
                'raw_value' => $value->raw_numeric_value === null
                    ? null
                    : $this->decimalString($value->raw_numeric_value, (int) $value->scale),
                'reported_value' => $value->reported_numeric_value === null
                    ? null
                    : $this->decimalString($value->reported_numeric_value, (int) $value->scale),
                'text_value' => $value->text_value,
                'currency' => $value->currency,
                'rounding_difference' => $value->rounding_difference === null
                    ? null
                    : $this->decimalString($value->rounding_difference, (int) $value->scale),
                'is_overridden' => (bool) $value->is_overridden,
                'override_reason' => $value->override_reason,
                'provenance' => $this->decodeJson($value->provenance, []),
                'calculation_trace' => $this->decodeJson($value->calculation_trace, []),
            ])->values();

        $validations = DB::table('tax_validations')
            ->where('tax_return_run_id', $run->id)
            ->orderBy('severity')
            ->orderBy('id')
            ->get()
            ->map(fn (object $validation): array => [
                'id' => (int) $validation->id,
                'rule_code' => $validation->rule_code,
                'severity' => $validation->severity,
                'status' => $validation->status,
                'field_key' => $validation->field_key,
                'message' => $validation->message,
                'context' => $this->decodeJson($validation->context, []),
            ])->values();

        return response()->json([
            'data' => [
                'run' => [
                    'id' => (int) $run->id,
                    'status' => $run->status,
                    'run_type' => $run->run_type,
                    'period_start' => $run->period_start,
                    'period_end' => $run->period_end,
                    'idempotency_key' => $run->idempotency_key,
                    'form' => [
                        'id' => (int) $run->tax_form_definition_id,
                        'code' => $run->form_code,
                        'name' => $run->form_name,
                        'jurisdiction' => $run->jurisdiction,
                        'tax_year' => (int) $run->tax_year,
                        'version' => $run->form_version,
                    ],
                ],
                'fields' => $values,
                'validations' => $validations,
                'can_edit' => $this->canEdit($run),
                'can_approve' => $this->canApprove($run, $validations),
                'can_export' => $this->canExport($run, $validations),
            ],
        ], $status);
    }

    public function updateField(Request $request, int $taxReturnRunId, int $taxFormFieldId): JsonResponse
    {
        $run = $this->runForCompany($request, $taxReturnRunId);
        $this->assertEditable($run);

        $validated = $request->validate([
            'reported_value' => ['required', 'numeric', 'regex:/^[+-]?(?:[0-9]+(?:\.[0-9]*)?|\.[0-9]+)$/'],
            'override_reason' => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $field = DB::table('tax_form_fields')
            ->where('id', $taxFormFieldId)
            ->where('tax_form_definition_id', $run->tax_form_definition_id)
            ->first();
        abort_if(! $field, 404, 'Tax form field not found for this return.');

        $value = DB::table('tax_return_values')
            ->where('tax_return_run_id', $run->id)
            ->where('tax_form_field_id', $field->id)
            ->first();
        abort_if(! $value, 404, 'Calculated value not found. Recalculate the return first.');

        $reportedValue = $this->decimalString($validated['reported_value'], (int) $field->scale);
        $oldValue = $value->reported_numeric_value;

        DB::transaction(function () use ($request, $run, $field, $value, $reportedValue, $oldValue, $validated): void {
            DB::table('tax_return_values')->where('id', $value->id)->update([
                'reported_numeric_value' => $reportedValue,
                'is_overridden' => true,
                'overridden_by' => $request->user()->id,
                'override_reason' => $validated['override_reason'],
                'updated_at' => now(),
            ]);
            $this->taxMappingService->recalculateFormulaFieldsForRun((int) $run->id);
            DB::table('tax_return_runs')->where('id', $run->id)->update([
                'status' => 'ready_for_review',
                'updated_at' => now(),
            ]);
            DB::table('tax_audit_events')->insert([
                'company_id' => $run->company_id,
                'tax_return_run_id' => $run->id,
                'user_id' => $request->user()->id,
                'event_type' => 'tax_field_overridden',
                'entity_type' => 'tax_form_field',
                'entity_id' => $field->id,
                'payload_hash' => hash('sha256', json_encode([
                    'old' => $oldValue,
                    'new' => $reportedValue,
                    'reason' => $validated['override_reason'],
                ], JSON_THROW_ON_ERROR)),
                'before_snapshot' => json_encode(['reported_value' => $oldValue], JSON_THROW_ON_ERROR),
                'after_snapshot' => json_encode(['reported_value' => $reportedValue], JSON_THROW_ON_ERROR),
                'reason' => $validated['override_reason'],
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return $this->showRun($request, $run->id);
    }

    public function recalculate(Request $request, int $taxReturnRunId): JsonResponse
    {
        $run = $this->runForCompany($request, $taxReturnRunId);
        $this->assertEditable($run);

        $calculation = $this->taxMappingService->calculateForm(
            (int) $run->company_id,
            (int) $run->tax_form_definition_id,
            $run->period_start,
            $run->period_end,
            $run->tax_profile_id ? (int) $run->tax_profile_id : null,
        );
        $this->taxMappingService->persistCalculation($run->id, $calculation);

        return $this->showRun($request, $run->id);
    }

    public function exportPreview(Request $request, int $taxReturnRunId): JsonResponse
    {
        $run = $this->runForCompany($request, $taxReturnRunId);
        $validations = DB::table('tax_validations')
            ->where('tax_return_run_id', $run->id)
            ->where('status', 'open')
            ->where('severity', 'error')
            ->get();

        abort_if($validations->isNotEmpty(), 422, 'The return has blocking validation errors and cannot be exported.');
        abort_unless(in_array($run->status, ['calculated', 'ready_for_review', 'approved'], true), 409, 'The return is not ready for export.');

        return response()->json([
            'data' => [
                'run_id' => (int) $run->id,
                'status' => $run->status,
                'exportable' => true,
                'message' => 'The reviewed values are ready for an export adapter. No tax filing was submitted.',
            ],
        ]);
    }

    public function approve(Request $request, int $taxReturnRunId): JsonResponse
    {
        $run = $this->runForCompany($request, $taxReturnRunId);
        $this->assertEditable($run);

        $blockingValidations = DB::table('tax_validations')
            ->where('tax_return_run_id', $run->id)
            ->where('status', 'open')
            ->where('severity', 'error')
            ->exists();

        abort_if($blockingValidations, 422, 'The return has blocking validation errors and cannot be approved.');

        $snapshotValues = DB::table('tax_return_values as value')
            ->join('tax_form_fields as field', 'field.id', '=', 'value.tax_form_field_id')
            ->where('value.tax_return_run_id', $run->id)
            ->orderBy('field.id')
            ->get(['field.field_key', 'value.reported_numeric_value'])
            ->mapWithKeys(fn (object $row): array => [$row->field_key => (string) $row->reported_numeric_value])
            ->all();

        $outputHash = hash('sha256', json_encode($snapshotValues, JSON_THROW_ON_ERROR));

        DB::transaction(function () use ($request, $run, $outputHash, $snapshotValues): void {
            DB::table('tax_return_runs')->where('id', $run->id)->update([
                'status' => 'approved',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'output_hash' => $outputHash,
                'updated_at' => now(),
            ]);

            DB::table('tax_audit_events')->insert([
                'company_id' => $run->company_id,
                'tax_return_run_id' => $run->id,
                'user_id' => $request->user()->id,
                'event_type' => 'tax_return_approved',
                'entity_type' => 'tax_return_run',
                'entity_id' => $run->id,
                'payload_hash' => $outputHash,
                'before_snapshot' => json_encode(['status' => $run->status], JSON_THROW_ON_ERROR),
                'after_snapshot' => json_encode(['status' => 'approved', 'values' => $snapshotValues], JSON_THROW_ON_ERROR),
                'reason' => 'Return approved and locked for preparation export.',
                'occurred_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return $this->showRun($request, (int) $run->id);
    }

    public function export(Request $request, int $taxReturnRunId): JsonResponse
    {
        $run = $this->runForCompany($request, $taxReturnRunId);
        $blockingValidations = DB::table('tax_validations')
            ->where('tax_return_run_id', $run->id)
            ->where('status', 'open')
            ->where('severity', 'error')
            ->exists();

        abort_if($blockingValidations, 422, 'The return has blocking validation errors and cannot be exported.');
        abort_unless(in_array($run->status, ['calculated', 'ready_for_review', 'approved'], true), 409, 'The return is not ready for export.');

        $company = DB::table('companies')
            ->where('id', $run->company_id)
            ->select(['id', 'name', 'country_code', 'currency', 'tax_number'])
            ->first();

        $runPayload = $this->showRun($request, (int) $run->id)->getData(true)['data'];

        $exportPayload = [
            'exported_at' => now()->toIso8601String(),
            'filing_notice' => 'Preparation export only. Review all figures and submit manually through the official ZATCA portal. No government filing was transmitted.',
            'company' => [
                'id' => (int) ($company->id ?? $run->company_id),
                'name' => $company->name ?? null,
                'country_code' => $company->country_code ?? null,
                'currency' => $company->currency ?? null,
                'tax_number' => $company->tax_number ?? null,
            ],
            'run' => $runPayload['run'],
            'fields' => $runPayload['fields'],
            'validations' => $runPayload['validations'],
        ];

        $response = response()->json(['data' => $exportPayload]);

        if ($request->boolean('download')) {
            $filename = sprintf(
                '%s-%s-to-%s.json',
                Str::slug((string) $run->form_code),
                $run->period_start,
                $run->period_end
            );
            $response->header('Content-Disposition', 'attachment; filename="' . $filename . '"');
        }

        return $response;
    }

    private function runForCompany(Request $request, int $taxReturnRunId): object
    {
        $run = DB::table('tax_return_runs as run')
            ->join('tax_form_definitions as form', 'form.id', '=', 'run.tax_form_definition_id')
            ->where('run.id', $taxReturnRunId)
            ->where('run.company_id', $this->companyId($request))
            ->select([
                'run.*',
                'form.code as form_code',
                'form.name as form_name',
                'form.jurisdiction',
                'form.tax_year',
                'form.version as form_version',
            ])
            ->first();

        abort_if(! $run, 404, 'Tax return run not found.');

        return $run;
    }

    private function assertEditable(object $run): void
    {
        abort_unless(
            in_array($run->status, ['draft', 'calculated', 'validation_failed', 'ready_for_review'], true),
            409,
            'This tax return is locked because it was approved or submitted.'
        );
    }

    private function canEdit(object $run): bool
    {
        return in_array($run->status, ['draft', 'calculated', 'validation_failed', 'ready_for_review'], true);
    }

    private function canApprove(object $run, $validations): bool
    {
        return $this->canEdit($run)
            && $validations->where('severity', 'error')->where('status', 'open')->isEmpty();
    }

    private function canExport(object $run, $validations): bool
    {
        return in_array($run->status, ['calculated', 'ready_for_review', 'approved'], true)
            && $validations->where('severity', 'error')->where('status', 'open')->isEmpty();
    }

    private function companyId(Request $request): int
    {
        return (int) $request->user()->company_id;
    }

    private function decodeJson(?string $value, mixed $default): mixed
    {
        if (! $value) {
            return $default;
        }

        $decoded = json_decode($value, true);
        return json_last_error() === JSON_ERROR_NONE ? $decoded : $default;
    }

    private function decimalString(mixed $value, int $scale): string
    {
        $string = trim((string) $value);
        if (preg_match('/^([+-]?)(\d*)(?:\.(\d*))?$/D', $string, $matches) !== 1
            || (($matches[2] ?? '') === '' && ($matches[3] ?? '') === '')) {
            throw new InvalidArgumentException('The tax field value must be numeric.');
        }

        $scale = max(0, min(12, $scale));
        $integer = ltrim(($matches[2] ?? '') ?: '0', '0') ?: '0';
        $fraction = $matches[3] ?? '';
        $digits = $integer . str_pad(substr($fraction, 0, $scale), $scale, '0');

        if (strlen($fraction) > $scale && $fraction[$scale] >= '5') {
            for ($index = strlen($digits) - 1; $index >= 0; $index--) {
                if ($digits[$index] !== '9') {
                    $digits[$index] = chr(ord($digits[$index]) + 1);
                    break;
                }

                $digits[$index] = '0';
                if ($index === 0) {
                    $digits = '1' . $digits;
                }
            }
        }

        if ($scale === 0) {
            $formatted = $digits;
        } else {
            $digits = str_pad($digits, $scale + 1, '0', STR_PAD_LEFT);
            $formatted = substr($digits, 0, -$scale) . '.' . substr($digits, -$scale);
        }

        $isZero = trim(str_replace('.', '', $formatted), '0') === '';
        return ($matches[1] === '-' && ! $isZero ? '-' : '') . $formatted;
    }
}
