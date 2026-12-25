@extends('layouts.app')

@section('title', app()->getLocale() === 'ar' ? 'الاشتراك والفوترة' : 'Billing & Subscription')

@section('content')
@php
    $isAr = app()->getLocale() === 'ar';
    $effectiveStatus = $subscription?->effectiveStatus() ?? 'none';
    $statusLabels = [
        'trial' => [$isAr ? 'فترة تجريبية' : 'Free Trial', 'info'],
        'active' => [$isAr ? 'اشتراك نشط' : 'Active', 'success'],
        'grace_period' => [$isAr ? 'فترة سماح' : 'Grace Period', 'warning'],
        'cancelled' => [$isAr ? 'ملغي' : 'Cancelled', 'secondary'],
        'expired' => [$isAr ? 'منتهي' : 'Expired', 'danger'],
        'none' => [$isAr ? 'بدون اشتراك' : 'No Subscription', 'secondary'],
    ];
    [$statusText, $statusBadge] = $statusLabels[$effectiveStatus] ?? [$effectiveStatus, 'secondary'];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h1 class="h3 mb-1">{{ $isAr ? 'الاشتراك والباقات' : 'Billing & Subscription' }}</h1>
        <p class="text-muted mb-0">{{ $isAr ? 'إدارة باقتك الحالية، حدود الاستخدام، وفواتير الاشتراك.' : 'Manage your active plan, usage limits, and subscription invoices.' }}</p>
    </div>
    <span class="badge bg-{{ $statusBadge }} fs-6 px-3 py-2">{{ $statusText }}</span>
</div>

{{-- Current Subscription & Usage --}}
<div class="row g-3 mb-4">
    <div class="col-lg-5">
        <div class="card h-100 shadow-sm border-0">
            <div class="card-body">
                <h2 class="h5 mb-3">{{ $isAr ? 'باقتك الحالية' : 'Current Plan' }}</h2>
                @if($subscription && $subscription->plan)
                    <div class="d-flex justify-content-between align-items-baseline mb-2">
                        <span class="fs-4 fw-bold">{{ $isAr ? $subscription->plan->name_ar : $subscription->plan->name }}</span>
                        <span class="text-muted">{{ $subscription->billing_cycle === 'annual' ? ($isAr ? 'سنوي' : 'Annual') : ($isAr ? 'شهري' : 'Monthly') }}</span>
                    </div>
                    <p class="text-muted small mb-3">{{ $isAr ? $subscription->plan->description_ar : $subscription->plan->description }}</p>
                    <div class="d-flex justify-content-between small text-muted mb-2">
                        <span>{{ $isAr ? 'الأيام المتبقية:' : 'Days remaining:' }}</span>
                        <strong class="text-dark">{{ $subscription->daysRemaining() }} {{ $isAr ? 'يوم' : 'days' }}</strong>
                    </div>
                    @if($subscription->ends_at)
                        <div class="d-flex justify-content-between small text-muted mb-3">
                            <span>{{ $isAr ? 'تاريخ الانتهاء:' : 'Ends at:' }}</span>
                            <strong>{{ $subscription->ends_at->format('Y-m-d') }}</strong>
                        </div>
                    @endif
                    @if(in_array($effectiveStatus, ['trial', 'active'], true))
                        <form method="POST" action="{{ route('billing.cancel') }}" onsubmit="return confirm('{{ $isAr ? 'هل أنت متأكد من إلغاء الاشتراك الحالي؟' : 'Cancel current subscription?' }}');">
                            @csrf
                            <button type="submit" class="btn btn-outline-danger btn-sm">{{ $isAr ? 'إلغاء الاشتراك' : 'Cancel Subscription' }}</button>
                        </form>
                    @endif
                @else
                    <p class="text-muted">{{ $isAr ? 'لا يوجد اشتراك مفعّل حاليًا. اختر إحدى الباقات أدناه للبدء.' : 'No active subscription yet. Choose a plan below to get started.' }}</p>
                @endif
            </div>
        </div>
    </div>

    <div class="col-lg-7">
        <div class="card h-100 shadow-sm border-0">
            <div class="card-body">
                <h2 class="h5 mb-3">{{ $isAr ? 'الاستهلاك الشهري والحدود' : 'Current Usage & Quotas' }}</h2>
                @php
                    $metricLabels = [
                        'max_users' => $isAr ? 'المستخدمون النشطون' : 'Active Users',
                        'max_branches' => $isAr ? 'الفروع' : 'Branches',
                        'max_monthly_invoices' => $isAr ? 'فواتير الشهر الحالي' : 'Invoices This Month',
                    ];
                @endphp
                @foreach($metricLabels as $key => $label)
                    @php($item = $usage[$key] ?? ['current' => 0, 'limit' => null, 'percent' => 0])
                    <div class="mb-3">
                        <div class="d-flex justify-content-between small mb-1">
                            <span>{{ $label }}</span>
                            <strong>
                                {{ $item['current'] }} /
                                {{ $item['limit'] === null ? ($isAr ? 'غير محدود' : 'Unlimited') : $item['limit'] }}
                            </strong>
                        </div>
                        <div class="progress" style="height: 8px;">
                            <div class="progress-bar {{ $item['percent'] >= 90 ? 'bg-danger' : 'bg-primary' }}"
                                 role="progressbar"
                                 style="width: {{ $item['limit'] === null ? 15 : $item['percent'] }}%"></div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</div>

{{-- Available Plans --}}
<div class="d-flex justify-content-between align-items-center mb-3">
    <h2 class="h5 mb-0">{{ $isAr ? 'الباقات المتاحة (شاملة فترة سماح 5 أيام — الأسعار غير شاملة ضريبة 15%)' : 'Available Plans (Prices exclude 15% VAT)' }}</h2>
</div>

<div class="row g-3 mb-4">
    @foreach($plans as $plan)
        @php($isCurrent = $subscription?->plan_id === $plan->id && in_array($effectiveStatus, ['trial', 'active'], true))
        <div class="col-md-4">
            <div class="card h-100 shadow-sm {{ $plan->is_featured ? 'border-primary border-2' : 'border-0' }}">
                <div class="card-body d-flex flex-column">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h3 class="h5 mb-0 fw-bold">{{ $isAr ? $plan->name_ar : $plan->name }}</h3>
                        @if($plan->is_featured)
                            <span class="badge bg-primary">{{ $isAr ? 'الأكثر شيوعًا' : 'Most Popular' }}</span>
                        @endif
                    </div>
                    <p class="text-muted small">{{ $isAr ? $plan->description_ar : $plan->description }}</p>

                    <div class="mb-3">
                        <div class="fs-3 fw-bold">{{ number_format((float) $plan->monthly_price, 0) }} <small class="fs-6 text-muted">{{ $plan->currency }}/{{ $isAr ? 'شهر' : 'mo' }}</small></div>
                        <div class="small text-success">{{ $isAr ? 'أو سنويًا:' : 'Or annually:' }} {{ number_format((float) $plan->annual_price, 0) }} {{ $plan->currency }} ({{ $isAr ? 'وفّر 20%' : 'Save 20%' }})</div>
                    </div>

                    <ul class="list-unstyled small mb-4 flex-grow-1">
                        <li class="mb-1"><i class="fas fa-check text-success me-2"></i>{{ $isAr ? 'المستخدمون:' : 'Users:' }} {{ $plan->limitFor('max_users') ?? ($isAr ? 'غير محدود' : 'Unlimited') }}</li>
                        <li class="mb-1"><i class="fas fa-check text-success me-2"></i>{{ $isAr ? 'الفروع:' : 'Branches:' }} {{ $plan->limitFor('max_branches') ?? ($isAr ? 'غير محدود' : 'Unlimited') }}</li>
                        <li class="mb-1"><i class="fas fa-check text-success me-2"></i>{{ $isAr ? 'الفواتير الشهرية:' : 'Monthly Invoices:' }} {{ $plan->limitFor('max_monthly_invoices') ?? ($isAr ? 'غير محدود' : 'Unlimited') }}</li>
                        <li class="mb-1">
                            <i class="fas {{ $plan->hasFeature('zatca_phase2') ? 'fa-check text-success' : 'fa-times text-muted' }} me-2"></i>
                            {{ $isAr ? 'فاتورة المرحلة الثانية (XAdES-BES)' : 'ZATCA Phase 2 (XAdES-BES)' }}
                        </li>
                        <li class="mb-1">
                            <i class="fas {{ $plan->hasFeature('saudi_vat_return') ? 'fa-check text-success' : 'fa-times text-muted' }} me-2"></i>
                            {{ $isAr ? 'إقرار ضريبة القيمة المضافة السعودي' : 'Saudi VAT Return (SA-VAT)' }}
                        </li>
                        <li class="mb-1">
                            <i class="fas {{ $plan->hasFeature('sales_channels') ? 'fa-check text-success' : 'fa-times text-muted' }} me-2"></i>
                            {{ $isAr ? 'قنوات البيع وتقارير المخزون' : 'Sales Channels & Inventory Reports' }}
                        </li>
                    </ul>

                    <form method="POST" action="{{ route('billing.subscribe') }}" class="mt-auto">
                        @csrf
                        <input type="hidden" name="plan_code" value="{{ $plan->code }}">
                        <div class="mb-2">
                            <select name="billing_cycle" class="form-select form-select-sm">
                                <option value="monthly">{{ $isAr ? 'اشتراك شهري' : 'Monthly' }} ({{ number_format((float) $plan->monthly_price, 0) }} SAR)</option>
                                <option value="annual">{{ $isAr ? 'اشتراك سنوي (خصم 20%)' : 'Annual (20% off)' }} ({{ number_format((float) $plan->annual_price, 0) }} SAR)</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <select name="payment_method" class="form-select form-select-sm">
                                <option value="bank_transfer">{{ $isAr ? 'تحويل بنكي' : 'Bank Transfer' }}</option>
                                <option value="moyasar">{{ $isAr ? 'مدى / Apple Pay / بطاقة (ميسّر)' : 'Mada / Apple Pay / Card' }}</option>
                            </select>
                        </div>
                        <div class="mb-2">
                            <input type="text" name="coupon_code" class="form-control form-control-sm" placeholder="{{ $isAr ? 'كود خصم (اختياري)' : 'Coupon code (optional)' }}">
                        </div>
                        <button type="submit" class="btn {{ $plan->is_featured ? 'btn-primary' : 'btn-outline-primary' }} w-100 btn-sm">
                            {{ $isCurrent ? ($isAr ? 'تجديد الباقة الحالية' : 'Renew Current Plan') : ($isAr ? 'اختيار هذه الباقة' : 'Choose Plan') }}
                        </button>
                    </form>
                </div>
            </div>
        </div>
    @endforeach
</div>

{{-- Subscription Invoices --}}
<div class="card shadow-sm border-0">
    <div class="card-body">
        <h2 class="h5 mb-3">{{ $isAr ? 'فواتير الاشتراك' : 'Subscription Invoices' }}</h2>
        @if($invoices->isEmpty())
            <p class="text-muted mb-0">{{ $isAr ? 'لا توجد فواتير اشتراك بعد.' : 'No subscription invoices yet.' }}</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>{{ $isAr ? 'رقم الفاتورة' : 'Invoice #' }}</th>
                            <th>{{ $isAr ? 'المبلغ قبل الضريبة' : 'Subtotal' }}</th>
                            <th>{{ $isAr ? 'الخصم' : 'Discount' }}</th>
                            <th>{{ $isAr ? 'ضريبة 15%' : 'VAT 15%' }}</th>
                            <th>{{ $isAr ? 'الإجمالي' : 'Total' }}</th>
                            <th>{{ $isAr ? 'الحالة' : 'Status' }}</th>
                            <th>{{ $isAr ? 'التاريخ' : 'Date' }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($invoices as $inv)
                            <tr>
                                <td><code>{{ $inv->invoice_number }}</code></td>
                                <td>{{ number_format((float) $inv->subtotal, 2) }} {{ $inv->currency }}</td>
                                <td>{{ number_format((float) $inv->discount_amount, 2) }}</td>
                                <td>{{ number_format((float) $inv->vat_amount, 2) }}</td>
                                <td class="fw-bold">{{ number_format((float) $inv->total, 2) }} {{ $inv->currency }}</td>
                                <td>
                                    <span class="badge bg-{{ $inv->status === 'paid' ? 'success' : ($inv->status === 'pending' ? 'warning' : 'secondary') }}">
                                        {{ $inv->status }}
                                    </span>
                                </td>
                                <td>{{ $inv->created_at?->format('Y-m-d') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
