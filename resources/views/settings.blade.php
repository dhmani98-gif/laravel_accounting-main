@extends('layouts.app')

@section('title', __('workspace.settings_title'))

@php
    $outputTaxSetting = $taxSettings->firstWhere('tax_type', 'output_vat') ?: $taxSettings->firstWhere('tax_type', 'vat');
    $inputTaxSetting = $taxSettings->firstWhere('tax_type', 'input_vat');
    $defaultVatRate = old('vat_rate', $outputTaxSetting?->rate ?? $inputTaxSetting?->rate ?? 15);
    $selectedOutputTaxAccount = (int) old('output_tax_account_id', $outputTaxSetting?->account_id);
    $selectedInputTaxAccount = (int) old('input_tax_account_id', $inputTaxSetting?->account_id);
    $taxReportUrl = route('reports', ['report_type' => 'tax_summary']);
@endphp

@section('content')
<div class="settings-shell">
    @php
        $selectedCountryCode = old('country_code', $company->country_code);
        $selectedCountryConfig = $countries[$selectedCountryCode] ?? $companyCountry;
        $selectedCountryCities = collect($selectedCountryConfig['cities'] ?? []);
        $selectedCity = old('city', $company->city);
    @endphp

    <div class="page-header">
        <h2 class="page-title"><i class="fas fa-cog"></i> {{ __('workspace.settings_title') }}</h2>
    </div>

    @if (session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0 ps-3">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row">
        <div class="col-md-3 mb-4 mb-md-0">
            <div class="list-card settings-sidebar-card">
                <div class="card-body">
                    <nav class="nav flex-column nav-pills settings-nav responsive-pills">
                        <a class="nav-link active" data-bs-toggle="pill" href="#company-settings"><i class="fas fa-building ms-2"></i>{{ __('workspace.company_info') }}</a>
                        <a class="nav-link" data-bs-toggle="pill" href="#user-settings"><i class="fas fa-user ms-2"></i>{{ __('workspace.profile') }}</a>
                        <a class="nav-link" data-bs-toggle="pill" href="#tax-settings"><i class="fas fa-calculator ms-2"></i>{{ __('workspace.tax_settings') }}</a>
                        <a class="nav-link" data-bs-toggle="pill" href="#invoice-settings"><i class="fas fa-file-invoice ms-2"></i>{{ __('workspace.invoice_settings') }}</a>
                        <a class="nav-link" data-bs-toggle="pill" href="#backup-settings"><i class="fas fa-database ms-2"></i>{{ __('workspace.backup') }}</a>
                        <a class="nav-link" data-bs-toggle="pill" href="#security-settings"><i class="fas fa-shield-alt ms-2"></i>{{ __('workspace.security') }}</a>
                    </nav>
                </div>
            </div>
        </div>
        <div class="col-md-9 settings-content-col">
            <div class="tab-content settings-tab-content">
                <div class="tab-pane fade show active" id="company-settings">
                    <div class="list-card">
                        <div class="card-header"><h5 class="mb-0">{{ __('workspace.company_info') }}</h5></div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('settings.company.update') }}" id="companySettingsForm" enctype="multipart/form-data">
                                @csrf
                                @method('PUT')
                                <div class="row g-3">
                                    <div class="col-md-12">
                                        <label class="form-label">{{ __('workspace.company_logo') }}</label>
                                        <div class="d-flex align-items-center gap-3">
                                            @if($company->logo_url)
                                                <img src="{{ asset('storage/' . $company->logo_url) }}" alt="Company Logo" style="height: 60px; max-width: 200px; object-fit: contain;">
                                            @else
                                                <div class="bg-light d-flex align-items-center justify-content-center" style="height: 60px; width: 60px; border-radius: 8px;">
                                                    <i class="bi bi-building text-muted fs-3"></i>
                                                </div>
                                            @endif
                                            <div>
                                                <input type="file" name="logo" class="form-control" accept="image/*">
                                                <small class="text-muted">{{ __('workspace.allowed_formats') }}</small>
                                            </div>
                                            @if($company->logo_url)
                                                <div class="form-check">
                                                    <input type="checkbox" name="remove_logo" class="form-check-input" id="removeLogo">
                                                    <label class="form-check-label" for="removeLogo">{{ __('workspace.remove_logo') }}</label>
                                                </div>
                                            @endif
                                        </div>
                                    </div>
                                    <div class="col-md-6"><label class="form-label">{{ __('workspace.company_name') }}</label><input type="text" name="name" class="form-control" value="{{ old('name', $company->name) }}" required></div>
                                    <div class="col-md-6"><label class="form-label">{{ __('workspace.tax_number') }}</label><input type="text" name="tax_number" class="form-control" value="{{ old('tax_number', $company->tax_number) }}"></div>
                                    <div class="col-md-6"><label class="form-label">{{ __('workspace.email') }}</label><input type="email" name="email" class="form-control" value="{{ old('email', $company->email) }}"></div>
                                    <div class="col-md-6"><label class="form-label">{{ __('workspace.phone') }}</label><input type="text" name="phone" class="form-control" value="{{ old('phone', $company->phone) }}"></div>
                                    <div class="col-md-6"><label class="form-label">{{ __('workspace.address') }}</label><input type="text" name="address" class="form-control" value="{{ old('address', $company->address) }}"></div>
                                    <div class="col-md-6">
                                        <label class="form-label">{{ __('workspace.country') }}</label>
                                        <select class="form-select" name="country_code" data-country-select required>
                                            @foreach ($countries as $code => $config)
                                                <option value="{{ $code }}" data-currency="{{ $config['currency'] ?? '' }}" {{ $selectedCountryCode === $code ? 'selected' : '' }}>{{ $config['name_ar'] }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">{{ __('workspace.city') }}</label>
                                        <select class="form-select" name="city" data-city-select>
                                            <option value="">{{ __('workspace.choose_city') }}</option>
                                            @foreach ($selectedCountryCities as $city)
                                                <option value="{{ $city }}" {{ $selectedCity === $city ? 'selected' : '' }}>{{ $city }}</option>
                                            @endforeach
                                            @if ($selectedCity && ! $selectedCountryCities->contains($selectedCity))
                                                <option value="{{ $selectedCity }}" selected>{{ $selectedCity }}</option>
                                            @endif
                                        </select>
                                    </div>
                                    <div class="col-md-6"><label class="form-label">{{ __('workspace.currency') }}</label><select name="currency" class="form-select" data-currency-input>@foreach (config('payment.currencies', []) as $currencyCode => $currencyConfig)<option value="{{ $currencyCode }}" {{ old('currency', $selectedCountryConfig['currency'] ?? $company->currency) === $currencyCode ? 'selected' : '' }}>{{ $currencyCode }} — {{ $currencyConfig['name'] }}</option>@endforeach</select></div>
                                </div>
                                <div class="mt-3"><button type="submit" class="btn btn-primary">{{ __('workspace.save_changes') }}</button></div>
                            </form>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="user-settings">
                    <div class="list-card">
                        <div class="card-header"><h5 class="mb-0">{{ __('workspace.profile') }}</h5></div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-6"><label class="form-label">{{ __('workspace.first_name') }}</label><input type="text" class="form-control" value="{{ auth()->user()->first_name }}"></div>
                                <div class="col-md-6"><label class="form-label">{{ __('workspace.last_name') }}</label><input type="text" class="form-control" value="{{ auth()->user()->last_name }}"></div>
                                <div class="col-md-12"><label class="form-label">{{ __('workspace.email') }}</label><input type="email" class="form-control" value="{{ auth()->user()->email }}"></div>
                                <div class="col-md-4"><label class="form-label">{{ __('workspace.current_password') }}</label><input type="password" class="form-control"></div>
                                <div class="col-md-4"><label class="form-label">{{ __('workspace.new_password') }}</label><input type="password" class="form-control"></div>
                                <div class="col-md-4"><label class="form-label">{{ __('workspace.confirm_password') }}</label><input type="password" class="form-control"></div>
                            </div>
                            <div class="mt-3"><button type="button" class="btn btn-primary" disabled>{{ __('workspace.save_changes') }}</button></div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="tax-settings">
                    <div class="list-card">
                        <div class="card-header"><h5 class="mb-0">{{ __('workspace.tax_settings') }}</h5></div>
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-4">
                                <div>
                                    <p class="text-muted mb-0">{{ __('workspace.tax_link_help') }}</p>
                                </div>
                                <div class="d-flex gap-2 flex-wrap">
                                    <a href="{{ $taxReportUrl }}" class="btn btn-outline-primary">
                                        <i class="fas fa-chart-pie ms-1"></i> {{ __('workspace.tax_report') }}
                                    </a>
                                </div>
                            </div>
                            <form method="POST" action="{{ route('settings.taxes.update') }}">
                                @csrf
                                @method('PUT')
                                <div class="row g-3 mb-4">
                                    <div class="col-md-4"><label class="form-label">{{ __('workspace.vat_rate') }}</label><input type="number" name="vat_rate" class="form-control" min="0" max="100" step="0.01" value="{{ $defaultVatRate }}" required lang="en" dir="ltr"></div>
                                    <div class="col-md-4"><label class="form-label">{{ __('workspace.output_tax_account') }}</label><select name="output_tax_account_id" class="form-select" required>@foreach ($accounts->where('account_type', 'liability') as $account)<option value="{{ $account->id }}" {{ $selectedOutputTaxAccount === (int) $account->id ? 'selected' : '' }}>{{ $account->code }} - {{ $account->name }}</option>@endforeach</select></div>
                                    <div class="col-md-4"><label class="form-label">{{ __('workspace.input_tax_account') }}</label><select name="input_tax_account_id" class="form-select" required>@foreach ($accounts->where('account_type', 'asset') as $account)<option value="{{ $account->id }}" {{ $selectedInputTaxAccount === (int) $account->id ? 'selected' : '' }}>{{ $account->code }} - {{ $account->name }}</option>@endforeach</select></div>
                                </div>
                                <div class="mt-3"><button type="submit" class="btn btn-primary">{{ __('workspace.save_tax_settings') }}</button></div>
                            </form>
                            <div class="table-responsive">
                                <table class="table table-striped">
                                    <thead><tr><th>{{ __('workspace.name') }}</th><th>{{ __('workspace.type') }}</th><th>{{ __('workspace.rate') }}</th><th>{{ __('workspace.linked_account') }}</th><th>{{ __('workspace.default') }}</th></tr></thead>
                                    <tbody>
                                        @forelse ($taxSettings as $taxSetting)
                                            <tr>
                                                <td>{{ $taxSetting->name ?? __('workspace.tax_setup') }}</td>
                                                <td>{{ $taxSetting->tax_type === 'input_vat' ? __('workspace.input_tax') : __('workspace.output_tax') }}</td>
                                                <td>{{ $taxSetting->rate ?? $taxSetting->vat_rate ?? 0 }}%</td>
                                                <td>{{ $taxSetting->account?->code ? $taxSetting->account->code . ' - ' . $taxSetting->account->name : __('workspace.unlinked') }}</td>
                                                <td><span class="badge bg-{{ ($taxSetting->is_default ?? false) ? 'success' : 'secondary' }}">{{ ($taxSetting->is_default ?? false) ? __('workspace.yes') : __('workspace.no') }}</span></td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="5" class="text-center">{{ __('workspace.no_tax_settings') }}</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="invoice-settings">
                    <div class="list-card">
                        <div class="card-header"><h5 class="mb-0">{{ __('workspace.invoice_settings') }}</h5></div>
                        <div class="card-body">
                            <div class="row g-3">
                                <div class="col-md-6"><label class="form-label">{{ __('workspace.invoice_sequence_start') }}</label><input type="number" class="form-control" value="1" lang="en" dir="ltr"></div>
                                <div class="col-md-6"><label class="form-label">{{ __('workspace.prefix') }}</label><input type="text" class="form-control" value="INV-"></div>
                                <div class="col-md-6"><label class="form-label">{{ __('workspace.payment_terms_days') }}</label><input type="number" class="form-control" value="30" lang="en" dir="ltr"></div>
                                <div class="col-md-6"><label class="form-label">{{ __('workspace.default_language') }}</label><input type="text" class="form-control" value="{{ __('workspace.arabic') }}"></div>
                                <div class="col-12"><label class="form-label">{{ __('workspace.invoice_notes') }}</label><textarea class="form-control" rows="3"></textarea></div>
                            </div>
                            <div class="mt-3"><button type="button" class="btn btn-primary" disabled>{{ __('workspace.save_settings') }}</button></div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="backup-settings">
                    <div class="list-card">
                        <div class="card-header"><h5 class="mb-0">{{ __('workspace.backup') }}</h5></div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6 mb-4 mb-md-0">
                                    <h6>{{ __('workspace.manual_backup') }}</h6>
                                    <p>{{ __('workspace.download_backup') }}</p>
                                    <button type="button" class="btn btn-primary" disabled><i class="fas fa-download ms-2"></i>{{ __('workspace.create_backup') }}</button>
                                </div>
                                <div class="col-md-6">
                                    <h6>{{ __('workspace.backup_schedule') }}</h6>
                                    <p>{{ __('workspace.daily_schedule') }}</p>
                                    <button type="button" class="btn btn-outline-primary" disabled>{{ __('workspace.edit_schedule') }}</button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="tab-pane fade" id="security-settings">
                    <div class="list-card">
                        <div class="card-header"><h5 class="mb-0">{{ __('workspace.security') }}</h5></div>
                        <div class="card-body">
                            <div class="form-check mb-3"><input class="form-check-input" type="checkbox" checked disabled><label class="form-check-label">{{ __('workspace.secure_sessions') }}</label></div>
                            <div class="form-check mb-3"><input class="form-check-input" type="checkbox" disabled><label class="form-check-label">{{ __('workspace.two_factor') }}</label></div>
                            <div class="form-check mb-3"><input class="form-check-input" type="checkbox" checked disabled><label class="form-check-label">{{ __('workspace.login_logging') }}</label></div>
                            <button type="button" class="btn btn-primary" disabled>{{ __('workspace.save_security') }}</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
const companyCountryConfigs = @json($countries, JSON_UNESCAPED_UNICODE);
const countrySelect = document.querySelector('[data-country-select]');
const citySelect = document.querySelector('[data-city-select]');
const currencyInput = document.querySelector('[data-currency-input]');

function syncCompanyLocationFields() {
    if (!countrySelect || !citySelect) {
        return;
    }

    const selectedCountry = countrySelect.value;
    const config = companyCountryConfigs[selectedCountry] || {};
    const cities = Array.isArray(config.cities) ? config.cities : [];
    const previousValue = citySelect.value;

    citySelect.innerHTML = '<option value="">{{ __('workspace.choose_city') }}</option>';

    cities.forEach((city) => {
        const option = document.createElement('option');
        option.value = city;
        option.textContent = city;
        option.selected = previousValue === city;
        citySelect.appendChild(option);
    });

    if (currencyInput) {
        currencyInput.value = config.currency || '';
    }
}

countrySelect?.addEventListener('change', syncCompanyLocationFields);
</script>
@endpush
