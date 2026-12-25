@extends('layouts.app')

@section('title', __('messages.tax_center'))

@section('content')
@php
    $companyCountry = strtoupper((string) ($company->country_code ?? ''));
    $eligibleForms = $definitions->filter(function ($definition) use ($companyCountry) {
        $formCountry = strtoupper(substr((string) $definition->jurisdiction, 0, 2));
        return in_array($definition->status, ['approved', 'active', 'published'], true)
            && ($companyCountry === '' || $companyCountry === $formCountry);
    })->values();
    $taxUiLabels = [
        'formula' => __('tax.formula_badge'),
        'overridden' => __('tax.overridden_badge'),
        'journalLines' => __('tax.journal_lines_count'),
        'override' => __('tax.override_action'),
        'save' => __('tax.save_override'),
        'cancel' => __('tax.cancel'),
        'reasonPlaceholder' => __('tax.override_reason_placeholder'),
        'validationsTitle' => __('tax.validations_title'),
        'noValidations' => __('tax.no_validations'),
        'approvedNotice' => __('tax.approved_locked_notice'),
        'requestFailed' => __('tax.request_failed'),
        'confirmApprove' => __('tax.confirm_approve'),
        'statuses' => __('tax.status'),
    ];
@endphp

<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
        <div>
            <h2 class="page-title"><i class="fas fa-file-invoice-dollar"></i> {{ __('messages.tax_center') }}</h2>
            <p class="text-muted mb-0">{{ __('messages.tax_center_intro') }}</p>
        </div>
        <a class="btn btn-outline-primary" href="{{ route('api.tax.forms.index') }}"><i class="fas fa-code me-1"></i>{{ __('messages.open_api') }}</a>
    </div>

    <div class="alert alert-info" role="note"><i class="fas fa-circle-info me-1" aria-hidden="true"></i>{{ __('tax.center_notice') }}</div>
    <div class="alert alert-warning" role="note"><i class="fas fa-triangle-exclamation me-1" aria-hidden="true"></i>{{ __('tax.saudi_vat_first_phase') }}</div>

    <div class="row g-4 mb-4">
        <div class="col-lg-5">
            <div class="list-card h-100">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="mb-0">{{ __('tax.prepare_return') }}</h5>
                    @if($companyCountry !== '')
                        <span class="badge bg-light text-dark border">{{ __('tax.company_country') }}: {{ $companyCountry }}</span>
                    @endif
                </div>
                <div class="card-body">
                    @if($eligibleForms->isEmpty())
                        <p class="text-muted mb-0">{{ __('tax.no_approved_forms') }}</p>
                    @else
                        <form id="tax-return-create-form" class="row g-3">
                            <div class="col-12">
                                <label for="tax-form-select" class="form-label">{{ __('tax.select_form') }}</label>
                                <select id="tax-form-select" class="form-select" required>
                                    @foreach($eligibleForms as $form)
                                        <option value="{{ $form->id }}" data-period-type="{{ $form->period_type }}" data-tax-year="{{ $form->tax_year }}">
                                            {{ $form->code }} — {{ $form->name }} ({{ $form->tax_year }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12">
                                <label for="tax-quick-period" class="form-label">{{ __('tax.quick_period') }}</label>
                                <select id="tax-quick-period" class="form-select">
                                    <option value="2026-01-01|2026-03-31">Q1 2026 (2026-01-01 — 2026-03-31)</option>
                                    <option value="2026-04-01|2026-06-30">Q2 2026 (2026-04-01 — 2026-06-30)</option>
                                    <option value="2026-07-01|2026-09-30">Q3 2026 (2026-07-01 — 2026-09-30)</option>
                                    <option value="2026-10-01|2026-12-31">Q4 2026 (2026-10-01 — 2026-12-31)</option>
                                    <option value="custom">{{ __('tax.custom_period') }}</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="tax-period-start" class="form-label">{{ __('tax.period_start') }}</label>
                                <input type="date" id="tax-period-start" class="form-control" value="2026-01-01" required>
                            </div>
                            <div class="col-md-6">
                                <label for="tax-period-end" class="form-label">{{ __('tax.period_end') }}</label>
                                <input type="date" id="tax-period-end" class="form-control" value="2026-03-31" required>
                            </div>
                            <div class="col-12">
                                <button type="submit" class="btn btn-primary w-100" @disabled(!($canManageAccounts ?? false))>
                                    <i class="fas fa-calculator me-1" aria-hidden="true"></i>{{ __('tax.run_calculation') }}
                                </button>
                            </div>
                        </form>
                        <div id="tax-create-error" class="alert alert-danger mt-3 mb-0 d-none" role="alert"></div>
                    @endif
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="list-card h-100">
                <div class="card-header"><h5 class="mb-0">{{ __('tax.recent_runs') }}</h5></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>{{ __('workspace.code') }}</th>
                                    <th>{{ __('messages.period') }}</th>
                                    <th>{{ __('workspace.status') }}</th>
                                    <th class="text-end">{{ __('tax.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody id="tax-runs-tbody">
                            @forelse(($runs ?? collect()) as $run)
                                @php
                                    $runStatusClass = match ($run->status) {
                                        'approved', 'submitted' => 'success',
                                        'calculated', 'ready_for_review' => 'info',
                                        'validation_failed' => 'danger',
                                        default => 'secondary',
                                    };
                                    $runStatusLabel = __('tax.status.' . $run->status);
                                @endphp
                                <tr>
                                    <td><strong>{{ $run->form_code }}</strong><div class="small text-muted">{{ $run->form_name }}</div></td>
                                    <td>{{ $run->period_start }} &rarr; {{ $run->period_end }}</td>
                                    <td><span class="badge bg-{{ $runStatusClass }}">{{ $runStatusLabel === 'tax.status.' . $run->status ? $run->status : $runStatusLabel }}</span></td>
                                    <td class="text-end">
                                        <button type="button" class="btn btn-sm btn-outline-primary js-open-tax-run" data-run-id="{{ $run->id }}">
                                            {{ __('tax.open_review') }}
                                        </button>
                                    </td>
                                </tr>
                            @empty
                                <tr id="tax-runs-empty"><td colspan="4" class="text-center py-4 text-muted">{{ __('tax.no_runs') }}</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div id="tax-review-panel" class="list-card mb-4 d-none">
        <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5 class="mb-0" id="tax-review-title">{{ __('tax.return_review') }}</h5>
                <div class="small text-muted" id="tax-review-subtitle"></div>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                <button type="button" id="tax-btn-recalculate" class="btn btn-sm btn-outline-secondary d-none">{{ __('tax.recalculate') }}</button>
                <button type="button" id="tax-btn-approve" class="btn btn-sm btn-success d-none">{{ __('tax.approve_lock') }}</button>
                <a id="tax-btn-export" href="#" class="btn btn-sm btn-outline-primary d-none">{{ __('tax.download_export') }}</a>
            </div>
        </div>
        <div class="card-body">
            <div id="tax-review-alert" class="alert d-none" role="alert"></div>
            <div id="tax-validations-box" class="mb-3"></div>
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <thead>
                        <tr>
                            <th>{{ __('tax.line') }}</th>
                            <th>{{ __('tax.field_label') }}</th>
                            <th class="text-end">{{ __('tax.calculated_value') }}</th>
                            <th class="text-end">{{ __('tax.reported_value') }}</th>
                            <th>{{ __('tax.source') }}</th>
                            <th class="text-end">{{ __('tax.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody id="tax-review-fields"></tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="row g-4 mb-4">
        <div class="col-lg-8">
            <div class="list-card h-100">
                <div class="card-header"><h5 class="mb-0">{{ __('messages.available_forms') }}</h5></div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead><tr><th>{{ __('workspace.code') }}</th><th>{{ __('messages.jurisdiction') }}</th><th>{{ __('messages.tax_year') }}</th><th>{{ __('messages.period') }}</th><th>{{ __('workspace.status') }}</th></tr></thead>
                            <tbody>
                            @forelse ($definitions as $definition)
                                <tr>
                                    <td><strong>{{ $definition->code }}</strong><div class="small text-muted">{{ $definition->name }}</div></td>
                                    <td>{{ $definition->jurisdiction }}</td>
                                    <td>{{ $definition->tax_year }}</td>
                                    <td>{{ $definition->period_type }}</td>
                                    @php
                                        $statusClass = match ($definition->status) {
                                            'active', 'approved', 'published' => 'success',
                                            'draft' => 'warning',
                                            'retired' => 'secondary',
                                            default => 'secondary',
                                        };
                                        $statusLabel = __('tax.status.' . $definition->status);
                                    @endphp
                                    <td><span class="badge bg-{{ $statusClass }}">{{ $statusLabel === 'tax.status.' . $definition->status ? $definition->status : $statusLabel }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center py-4">{{ __('workspace.no_forms') }}</td></tr>
                            @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="list-card h-100">
                <div class="card-header"><h5 class="mb-0">{{ __('messages.supported_currencies') }}</h5></div>
                <div class="card-body">
                    @foreach ($currencies as $code => $currency)
                        <div class="d-flex justify-content-between border-bottom py-2"><span>{{ $code }} — {{ $currency['name'] }}</span><strong>{{ $currency['symbol'] }}</strong></div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="list-card">
        <div class="card-header"><h5 class="mb-0">{{ __('messages.payment_settings') }}</h5></div>
        <div class="card-body">
            <p class="text-muted">{{ __('messages.payment_intro') }}</p>
            <div class="row g-3">
                @foreach ($gateways as $key => $gateway)
                    @php
                        $credentialKey = array_key_first(array_filter($gateway, fn ($value, $name) => in_array($name, ['secret_key', 'secret', 'api_key'], true), ARRAY_FILTER_USE_BOTH));
                        $configured = filled($credentialKey ? ($gateway[$credentialKey] ?? null) : null);
                    @endphp
                    <div class="col-md-4">
                        <div class="border rounded p-3 h-100">
                            <div class="d-flex justify-content-between"><strong>{{ $gateway['label'] }}</strong><span class="badge bg-{{ $configured ? 'success' : 'secondary' }}">{{ $configured ? __('messages.configured') : __('messages.not_configured') }}</span></div>
                            <div class="small text-muted mt-2">{{ implode(', ', $gateway['currencies']) }}</div>
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="alert alert-info mt-3 mb-0">{{ __('workspace.payment_environment_help') }}</div>
        </div>
    </div>
</div>

<script>
(function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const canManage = @json((bool) ($canManageAccounts ?? false));
    const labels = @json($taxUiLabels);

    let activeRunId = null;

    const quickPeriod = document.getElementById('tax-quick-period');
    const startInput = document.getElementById('tax-period-start');
    const endInput = document.getElementById('tax-period-end');
    const createForm = document.getElementById('tax-return-create-form');
    const createError = document.getElementById('tax-create-error');

    const reviewPanel = document.getElementById('tax-review-panel');
    const reviewTitle = document.getElementById('tax-review-title');
    const reviewSubtitle = document.getElementById('tax-review-subtitle');
    const reviewAlert = document.getElementById('tax-review-alert');
    const validationsBox = document.getElementById('tax-validations-box');
    const reviewFields = document.getElementById('tax-review-fields');
    const btnRecalculate = document.getElementById('tax-btn-recalculate');
    const btnApprove = document.getElementById('tax-btn-approve');
    const btnExport = document.getElementById('tax-btn-export');

    if (quickPeriod && startInput && endInput) {
        quickPeriod.addEventListener('change', function () {
            if (this.value && this.value !== 'custom') {
                const parts = this.value.split('|');
                startInput.value = parts[0];
                endInput.value = parts[1];
            }
        });
    }

    async function apiFetch(url, options) {
        const response = await fetch(url, Object.assign({
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
            },
            credentials: 'same-origin',
        }, options || {}));

        const payload = await response.json().catch(() => ({}));
        if (!response.ok) {
            throw new Error(payload.message || labels.requestFailed);
        }
        return payload.data;
    }

    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text == null ? '' : String(text);
        return div.innerHTML;
    }

    function renderRun(data) {
        activeRunId = data.run.id;
        reviewPanel.classList.remove('d-none');
        const statusText = (labels.statuses && labels.statuses[data.run.status]) || data.run.status;
        reviewTitle.textContent = `${data.run.form.code} — ${data.run.form.name}`;
        reviewSubtitle.textContent = `${data.run.period_start} → ${data.run.period_end} | ${statusText}`;

        if (data.run.status === 'approved') {
            reviewAlert.className = 'alert alert-success';
            reviewAlert.textContent = labels.approvedNotice;
        } else {
            reviewAlert.className = 'alert d-none';
            reviewAlert.textContent = '';
        }

        btnRecalculate.classList.toggle('d-none', !(canManage && data.can_edit));
        btnApprove.classList.toggle('d-none', !(canManage && data.can_approve));
        if (data.can_export) {
            btnExport.href = `/api/tax/runs/${data.run.id}/export?download=1`;
            btnExport.classList.remove('d-none');
        } else {
            btnExport.classList.add('d-none');
        }

        if (data.validations && data.validations.length > 0) {
            validationsBox.innerHTML = `<div class="small fw-semibold mb-1">${escapeHtml(labels.validationsTitle)}</div>` +
                data.validations.map(v => {
                    const cls = v.severity === 'error' ? 'alert-danger' : 'alert-warning';
                    return `<div class="alert ${cls} py-2 px-3 mb-2 small">${escapeHtml(v.message)}</div>`;
                }).join('');
        } else {
            validationsBox.innerHTML = `<div class="small text-muted">${escapeHtml(labels.noValidations)}</div>`;
        }

        reviewFields.innerHTML = data.fields.map(field => {
            const lineCount = (field.provenance && field.provenance.journal_line_ids) ? field.provenance.journal_line_ids.length : 0;
            const badges = [];
            if (field.is_formula) {
                badges.push(`<span class="badge bg-light text-dark border">${escapeHtml(labels.formula)}</span>`);
            } else {
                badges.push(`<span class="small text-muted">${lineCount} ${escapeHtml(labels.journalLines)}</span>`);
            }
            if (field.is_overridden) {
                badges.push(`<span class="badge bg-warning text-dark ms-1">${escapeHtml(labels.overridden)}</span>`);
            }

            const rowClass = field.is_formula ? 'table-light fw-semibold' : '';
            const editBtn = (canManage && data.can_edit && !field.is_formula)
                ? `<button type="button" class="btn btn-sm btn-outline-secondary js-edit-field" data-field-id="${field.field_id}" data-reported="${escapeHtml(field.reported_value)}">${escapeHtml(labels.override)}</button>`
                : '';

            return `<tr class="${rowClass}" data-field-row="${field.field_id}">
                <td><code>${escapeHtml(field.form_line || '')}</code></td>
                <td>${escapeHtml(field.label)}</td>
                <td class="text-end font-monospace">${escapeHtml(field.raw_value ?? '0.00')}</td>
                <td class="text-end font-monospace">${escapeHtml(field.reported_value ?? '0.00')}</td>
                <td>${badges.join(' ')}</td>
                <td class="text-end">${editBtn}</td>
            </tr>`;
        }).join('');

        reviewFields.querySelectorAll('.js-edit-field').forEach(btn => {
            btn.addEventListener('click', function () {
                const fieldId = this.dataset.fieldId;
                const current = this.dataset.reported || '0.00';
                const tr = reviewFields.querySelector(`tr[data-field-row="${fieldId}"]`);
                if (!tr || tr.nextElementSibling?.classList.contains('js-override-row')) return;

                const editor = document.createElement('tr');
                editor.className = 'js-override-row table-warning';
                editor.innerHTML = `<td colspan="6">
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <input type="text" class="form-control form-control-sm js-ov-val" style="max-width:160px" value="${escapeHtml(current)}">
                        <input type="text" class="form-control form-control-sm flex-grow-1 js-ov-reason" placeholder="${escapeHtml(labels.reasonPlaceholder)}">
                        <button type="button" class="btn btn-sm btn-primary js-ov-save">${escapeHtml(labels.save)}</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary js-ov-cancel">${escapeHtml(labels.cancel)}</button>
                    </div>
                </td>`;
                tr.after(editor);

                editor.querySelector('.js-ov-cancel').addEventListener('click', () => editor.remove());
                editor.querySelector('.js-ov-save').addEventListener('click', async () => {
                    try {
                        const updated = await apiFetch(`/api/tax/runs/${activeRunId}/fields/${fieldId}`, {
                            method: 'PATCH',
                            body: JSON.stringify({
                                reported_value: editor.querySelector('.js-ov-val').value.trim(),
                                override_reason: editor.querySelector('.js-ov-reason').value.trim(),
                            }),
                        });
                        renderRun(updated);
                    } catch (err) {
                        reviewAlert.className = 'alert alert-danger';
                        reviewAlert.textContent = err.message;
                    }
                });
            });
        });

        reviewPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    }

    if (createForm) {
        createForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            createError.classList.add('d-none');
            const formId = document.getElementById('tax-form-select').value;
            try {
                const data = await apiFetch(`/api/tax/forms/${formId}/runs`, {
                    method: 'POST',
                    body: JSON.stringify({
                        period_start: startInput.value,
                        period_end: endInput.value,
                    }),
                });
                renderRun(data);
            } catch (err) {
                createError.textContent = err.message;
                createError.classList.remove('d-none');
            }
        });
    }

    document.querySelectorAll('.js-open-tax-run').forEach(btn => {
        btn.addEventListener('click', async function () {
            try {
                const data = await apiFetch(`/api/tax/runs/${this.dataset.runId}`);
                renderRun(data);
            } catch (err) {
                reviewPanel.classList.remove('d-none');
                reviewAlert.className = 'alert alert-danger';
                reviewAlert.textContent = err.message;
            }
        });
    });

    if (btnRecalculate) {
        btnRecalculate.addEventListener('click', async function () {
            if (!activeRunId) return;
            try {
                const data = await apiFetch(`/api/tax/runs/${activeRunId}/recalculate`, { method: 'POST' });
                renderRun(data);
            } catch (err) {
                reviewAlert.className = 'alert alert-danger';
                reviewAlert.textContent = err.message;
            }
        });
    }

    if (btnApprove) {
        btnApprove.addEventListener('click', async function () {
            if (!activeRunId || !window.confirm(labels.confirmApprove)) return;
            try {
                const data = await apiFetch(`/api/tax/runs/${activeRunId}/approve`, { method: 'POST' });
                renderRun(data);
            } catch (err) {
                reviewAlert.className = 'alert alert-danger';
                reviewAlert.textContent = err.message;
            }
        });
    }
})();
</script>
@endsection
