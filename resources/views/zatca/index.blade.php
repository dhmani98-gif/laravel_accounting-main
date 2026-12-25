@extends('layouts.app')

@section('title', app()->getLocale() === 'ar' ? 'الفوترة الإلكترونية (فاتورة - ZATCA)' : 'ZATCA FATOORA E-Invoicing')

@section('content')
@php($isAr = app()->getLocale() === 'ar')

<div class="page-header">
    <div>
        <h1 class="page-title">
            <i class="fas fa-shield-halved text-primary me-2"></i>
            {{ $isAr ? 'مركز الفوترة الإلكترونية (فاتورة — ZATCA)' : 'ZATCA FATOORA E-Invoicing Console' }}
        </h1>
        <p class="text-muted mb-0 mt-1">
            {{ $isAr ? 'إعداد وحدة التوليد (EGS)، ربط شهادات الامتثال والإنتاج، التوقيع الرقمي XAdES-BES، والإرسال المباشر لبوابة فاتورة.' : 'Configure EGS unit, onboard Compliance/Production CSIDs, sign with XAdES-BES, and submit to FATOORA.' }}
        </p>
    </div>
    <div class="d-flex gap-2">
        <a href="{{ route('tax.center') }}" class="btn btn-outline-secondary btn-sm">
            <i class="fas fa-file-invoice-dollar me-1"></i>
            {{ $isAr ? 'مركز إقرار ضريبة القيمة المضافة' : 'Saudi VAT Center' }}
        </a>
    </div>
</div>

<div id="zatcaAlertBox" class="d-none alert mb-3" role="alert"></div>

{{-- Device Status KPIs --}}
<div class="row g-3 mb-4">
    <div class="col-md-3">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted small mb-1">{{ $isAr ? 'حالة وحدة EGS' : 'EGS Device Status' }}</div>
                <div class="fs-5 fw-bold" id="kpiDeviceStatus">{{ $device?->status ?? ($isAr ? 'غير مهيّأة' : 'Not Configured') }}</div>
                <div class="small text-muted mt-1">{{ $isAr ? 'البيئة:' : 'Environment:' }} <strong>{{ strtoupper((string) ($device?->environment ?? 'sandbox')) }}</strong></div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted small mb-1">{{ $isAr ? 'شهادة الامتثال / الإنتاج' : 'CSID Certificates' }}</div>
                <div class="d-flex gap-2 flex-wrap mt-2">
                    <span class="badge bg-{{ !empty($device?->csr_pem) ? 'success' : 'secondary' }}">CSR</span>
                    <span class="badge bg-{{ !empty($device?->compliance_csid_encrypted) ? 'info' : 'secondary' }}">Compliance CSID</span>
                    <span class="badge bg-{{ !empty($device?->production_csid_encrypted) ? 'primary' : 'secondary' }}">Production CSID</span>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted small mb-1">{{ $isAr ? 'آخر عدّاد فاتورة (ICV)' : 'Last Invoice Counter (ICV)' }}</div>
                <div class="fs-4 fw-bold text-primary">{{ (int) ($device?->last_icv ?? 0) }}</div>
                <div class="small text-muted">{{ $isAr ? 'التسلسل التشفيري التلقائي' : 'Atomic chain counter' }}</div>
            </div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card h-100">
            <div class="card-body">
                <div class="text-muted small mb-1">{{ $isAr ? 'الرقم الضريبي للمنشأة' : 'Organization VAT Number' }}</div>
                <div class="fs-6 fw-bold"><code>{{ $device?->organization_identifier ?: ($company->tax_number ?: '—') }}</code></div>
                <div class="small text-muted mt-1">{{ $isAr ? 'توقيع رقمي: ECDSA + XAdES-BES' : 'Signing: ECDSA + XAdES-BES' }}</div>
            </div>
        </div>
    </div>
</div>

{{-- 3-Step EGS Onboarding Wizard --}}
<div class="row g-3 mb-4">
    <div class="col-lg-5">
        <div class="card zatca-step-card h-100">
            <div class="card-header">{{ $isAr ? '1. تهيئة وحدة التوليد (EGS) وتوليد CSR' : '1. Configure EGS Unit & Generate CSR' }}</div>
            <div class="card-body">
                <form id="zatcaDeviceForm">
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">{{ $isAr ? 'بيئة فاتورة' : 'FATOORA Environment' }}</label>
                        <select name="environment" class="form-select form-select-sm">
                            @foreach(['sandbox' => 'Sandbox (تطوير)', 'simulation' => 'Simulation (محاكاة)', 'production' => 'Production (إنتاج)'] as $envKey => $envLabel)
                                <option value="{{ $envKey }}" {{ ($device?->environment ?? 'sandbox') === $envKey ? 'selected' : '' }}>{{ $envLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">{{ $isAr ? 'الرقم الضريبي السعودي (15 خانة)' : '15-Digit Saudi VAT Number' }}</label>
                        <input type="text" name="organization_identifier" class="form-control form-control-sm" value="{{ $device?->organization_identifier ?: $company->tax_number }}" placeholder="300000000000003" required>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">{{ $isAr ? 'الاسم الشائع للوحدة (Common Name)' : 'EGS Common Name' }}</label>
                        <input type="text" name="common_name" class="form-control form-control-sm" value="{{ $device?->common_name ?: ('SmartBooks-' . ($company->tax_number ?: 'EGS01')) }}">
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">{{ $isAr ? 'أنواع الفواتير' : 'Invoice Types' }}</label>
                        <select name="invoice_type_code" class="form-select form-select-sm">
                            <option value="1100" {{ ($device?->invoice_type_code ?? '1100') === '1100' ? 'selected' : '' }}>1100 — قياسية B2B + مبسّطة B2C</option>
                            <option value="1000" {{ ($device?->invoice_type_code ?? '') === '1000' ? 'selected' : '' }}>1000 — قياسية B2B فقط</option>
                            <option value="0100" {{ ($device?->invoice_type_code ?? '') === '0100' ? 'selected' : '' }}>0100 — مبسّطة B2C فقط</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm w-100">
                        <i class="fas fa-key me-1"></i>{{ $isAr ? 'حفظ الإعدادات وتوليد CSR' : 'Save & Generate ECDSA CSR' }}
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card zatca-step-card h-100">
            <div class="card-header">{{ $isAr ? '2. ربط شهادة الامتثال (Compliance CSID)' : '2. Onboard Compliance CSID (OTP)' }}</div>
            <div class="card-body d-flex flex-column">
                <p class="text-muted small">
                    {{ $isAr ? 'أدخل رمز التحقق (OTP) الصادر من بوابة فاتورة لربط وحدة التوليد واستلام شهادة X.509 للامتثال.' : 'Enter the OTP from the ZATCA FATOORA portal to obtain your Compliance X.509 CSID.' }}
                </p>
                <form id="zatcaComplianceForm" class="mt-auto">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">OTP</label>
                        <input type="text" name="otp" class="form-control form-control-sm" placeholder="123456" required>
                    </div>
                    <button type="submit" class="btn btn-outline-primary btn-sm w-100">
                        <i class="fas fa-link me-1"></i>{{ $isAr ? 'ربط شهادة الامتثال' : 'Request Compliance CSID' }}
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-3">
        <div class="card zatca-step-card h-100">
            <div class="card-header">{{ $isAr ? '3. الترقية للإنتاج' : '3. Promote to Production' }}</div>
            <div class="card-body d-flex flex-column">
                <p class="text-muted small">
                    {{ $isAr ? 'بعد اجتياز فواتير فحص الامتثال، قم بالترقية لاستلام شهادة الإنتاج الرسمية (Production CSID).' : 'After passing compliance checks, promote your device to receive the official Production CSID.' }}
                </p>
                <button type="button" id="zatcaPromoteBtn" class="btn btn-success btn-sm w-100 mt-auto">
                    <i class="fas fa-rocket me-1"></i>{{ $isAr ? 'ترقية لشهادة الإنتاج' : 'Promote to Production CSID' }}
                </button>
            </div>
        </div>
    </div>
</div>

{{-- Recent Invoices & ZATCA Actions --}}
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <span>{{ $isAr ? 'سجل الفواتير الإلكترونية وحالة الإرسال' : 'Recent Invoices & ZATCA Submission Queue' }}</span>
        <span class="badge bg-light text-dark">{{ count($invoices) }} {{ $isAr ? 'فاتورة' : 'invoices' }}</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <th>{{ $isAr ? 'رقم الفاتورة' : 'Invoice #' }}</th>
                        <th>{{ $isAr ? 'التاريخ' : 'Date' }}</th>
                        <th>{{ $isAr ? 'الإجمالي' : 'Total' }}</th>
                        <th>ICV</th>
                        <th>{{ $isAr ? 'التوقيع الرقمي' : 'XAdES-BES' }}</th>
                        <th>{{ $isAr ? 'حالة فاتورة' : 'ZATCA Status' }}</th>
                        <th>{{ $isAr ? 'إجراءات' : 'Actions' }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($invoices as $inv)
                        @php($z = $zatcaByInvoice[$inv->id] ?? null)
                        <tr>
                            <td><a href="{{ route('invoices.show', $inv->id) }}" class="fw-semibold text-decoration-none">{{ $inv->invoice_number }}</a></td>
                            <td>{{ optional($inv->invoice_date)->format('Y-m-d') }}</td>
                            <td class="fw-semibold">{{ number_format((float) $inv->total, 2) }} {{ $inv->currency ?: 'SAR' }}</td>
                            <td>{{ $z?->icv ?? '—' }}</td>
                            <td>
                                @if($z && !empty($z->signed_xml_content))
                                    <span class="badge bg-success"><i class="fas fa-check-circle me-1"></i>{{ $isAr ? 'موقّعة' : 'Signed' }}</span>
                                @elseif($z)
                                    <span class="badge bg-warning text-dark">{{ $isAr ? 'غير موقّعة' : 'Unsigned' }}</span>
                                @else
                                    <span class="text-muted small">—</span>
                                @endif
                            </td>
                            <td>
                                <span class="badge bg-{{ match($z?->status) { 'cleared', 'reported' => 'success', 'generated', 'compliance_checked' => 'info', 'rejected', 'error' => 'danger', default => 'secondary' } }}">
                                    {{ $z?->status ?? ($isAr ? 'لم تُولّد' : 'Not Generated') }}
                                </span>
                            </td>
                            <td>
                                <div class="d-flex gap-1 flex-wrap">
                                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="zatcaAction('POST', '/api/zatca/invoices/{{ $inv->id }}/generate')">
                                        {{ $isAr ? 'توليد' : 'Generate' }}
                                    </button>
                                    @if($z)
                                        <button type="button" class="btn btn-outline-success btn-sm" onclick="zatcaAction('POST', '/api/zatca/invoices/{{ $inv->id }}/submit', {mode:'auto'})">
                                            {{ $isAr ? 'إرسال' : 'Submit' }}
                                        </button>
                                        <a href="/api/zatca/invoices/{{ $inv->id }}/xml" class="btn btn-outline-secondary btn-sm">XML</a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">{{ $isAr ? 'لا توجد فواتير مبيعات بعد.' : 'No sales invoices yet.' }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const csrfToken = @json(csrf_token());

function showZatcaAlert(type, message) {
    const box = document.getElementById('zatcaAlertBox');
    box.className = 'alert alert-' + type + ' mb-3';
    box.textContent = message;
    box.classList.remove('d-none');
}

async function zatcaAction(method, url, body = null) {
    try {
        const res = await fetch(url, {
            method,
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken
            },
            body: body ? JSON.stringify(body) : null
        });
        const data = await res.json();
        if (!res.ok) {
            showZatcaAlert('danger', data.message || 'تعذّر تنفيذ العملية.');
            return;
        }
        showZatcaAlert('success', 'تم تنفيذ العملية بنجاح. جارٍ تحديث البيانات...');
        setTimeout(() => window.location.reload(), 700);
    } catch (e) {
        showZatcaAlert('danger', 'حدث خطأ في الاتصال بالخادم.');
    }
}

document.getElementById('zatcaDeviceForm')?.addEventListener('submit', function(e) {
    e.preventDefault();
    const formData = Object.fromEntries(new FormData(this).entries());
    zatcaAction('PUT', '/api/zatca/device', formData);
});

document.getElementById('zatcaComplianceForm')?.addEventListener('submit', function(e) {
    e.preventDefault();
    const env = document.querySelector('#zatcaDeviceForm select[name="environment"]')?.value || 'sandbox';
    const formData = Object.fromEntries(new FormData(this).entries());
    formData.environment = env;
    zatcaAction('POST', '/api/zatca/device/compliance-csid', formData);
});

document.getElementById('zatcaPromoteBtn')?.addEventListener('click', function() {
    const env = document.querySelector('#zatcaDeviceForm select[name="environment"]')?.value || 'sandbox';
    zatcaAction('POST', '/api/zatca/device/production-csid', { environment: env });
});
</script>
@endpush
