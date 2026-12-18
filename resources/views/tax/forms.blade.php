@extends('layouts.app')

@section('title', __('messages.tax_center'))

@section('content')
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
@endsection
