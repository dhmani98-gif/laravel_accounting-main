@php($locale = app()->getLocale())
@php($direction = $locale === 'ar' ? 'rtl' : 'ltr')
@php($countryNames = ['US' => __('ui.country_us'), 'DE' => __('ui.country_de')])
@php($taxCopy = ['US' => ['label' => __('ui.us_tax_label'), 'description' => __('ui.us_tax_description')], 'DE' => ['label' => __('ui.de_tax_label'), 'description' => __('ui.de_tax_description')]])
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $direction }}">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('ui.register_title') }} · SmartBooks</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap{{ $direction === 'rtl' ? '.rtl' : '' }}.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}" rel="stylesheet">
</head>
<body class="public-page register-page">
<a class="skip-link" href="#register-form">{{ __('ui.register_title') }}</a>
<div class="register-shell">
    <aside class="register-aside"><a class="brand-lockup brand-on-dark" href="{{ route('landing') }}"><span class="brand-mark" aria-hidden="true"><i class="fas fa-chart-line"></i></span><span>SmartBooks</span></a><div class="register-aside-copy"><span class="eyebrow eyebrow-dark">SmartBooks</span><h1>{{ __('ui.clear_setup_title') }}</h1><p>{{ __('ui.clear_setup_copy') }}</p><ul class="value-list"><li><i class="fas fa-check-circle" aria-hidden="true"></i><span>{{ __('ui.us_market') }}: {{ __('ui.us_bullets') }}</span></li><li><i class="fas fa-check-circle" aria-hidden="true"></i><span>{{ __('ui.de_market') }}: {{ __('ui.de_bullets') }}</span></li><li><i class="fas fa-check-circle" aria-hidden="true"></i><span>{{ __('ui.trial_bullet') }}</span></li></ul></div></aside>
    <main class="register-main"><div class="register-content"><div class="register-topline"><a class="text-link" href="{{ route('landing') }}"><i class="fas fa-arrow-{{ $direction === 'rtl' ? 'right' : 'left' }}" aria-hidden="true"></i>{{ __('ui.back_home') }}</a><span class="muted small">{{ __('ui.have_account') }} <a href="{{ route('login') }}">{{ __('ui.login') }}</a></span></div><div class="form-card"><div class="mb-4"><span class="trial-badge">{{ __('ui.free_days') }}</span><h2>{{ __('ui.register_title') }}</h2><p class="muted mb-0">{{ __('ui.register_copy') }}</p></div>
        @if ($errors->any())<div class="alert alert-danger" role="alert"><ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        <form id="register-form" method="POST" action="{{ route('register.store') }}">@csrf
            <div class="row g-3"><div class="col-md-6"><label for="first_name" class="form-label">{{ __('ui.first_name') }}</label><input class="form-control" id="first_name" name="first_name" value="{{ old('first_name') }}" required autocomplete="given-name"></div><div class="col-md-6"><label for="last_name" class="form-label">{{ __('ui.last_name') }}</label><input class="form-control" id="last_name" name="last_name" value="{{ old('last_name') }}" required autocomplete="family-name"></div>
            <div class="col-12"><label for="email" class="form-label">{{ __('ui.work_email') }}</label><input type="email" class="form-control" id="email" name="email" value="{{ old('email') }}" required autocomplete="email"></div>
            <div class="col-md-6"><label for="password" class="form-label">{{ __('ui.password') }}</label><input type="password" class="form-control" id="password" name="password" required minlength="6" autocomplete="new-password"></div><div class="col-md-6"><label for="password_confirmation" class="form-label">{{ __('ui.confirm_password') }}</label><input type="password" class="form-control" id="password_confirmation" name="password_confirmation" required minlength="6" autocomplete="new-password"></div>
            <div class="col-12"><label for="company_name" class="form-label">{{ __('ui.company_name') }}</label><input class="form-control" id="company_name" name="company_name" value="{{ old('company_name') }}" required autocomplete="organization"></div>
            <div class="col-md-6"><label for="country_code" class="form-label">{{ __('ui.market_country') }}</label><select class="form-select" id="country_code" name="country_code" required>@foreach ($countries as $code=>$config)<option value="{{ $code }}" {{ old('country_code','US')===$code?'selected':'' }}>{{ app()->getLocale() === 'ar' ? $config['name_ar'] : ($countryNames[$code] ?? $config['name']) }} · {{ $config['currency'] }}</option>@endforeach</select></div>
            <div class="col-md-6"><label for="language" class="form-label">{{ __('ui.interface_language') }}</label><select class="form-select" id="language" name="language" required>@foreach ($languages as $code=>$label)<option value="{{ $code }}" {{ old('language', $locale)===$code?'selected':'' }}>{{ $label }}</option>@endforeach</select></div>
            <div class="col-md-7"><label for="city" class="form-label">{{ __('ui.city') }}</label><select class="form-select" id="city" name="city" required></select><input class="form-control" id="cityInput" name="city" value="{{ old('city') }}" autocomplete="address-level2" required hidden disabled></div><div class="col-md-5"><span class="form-label d-block">{{ __('ui.currency') }}</span><div class="setup-summary h-100"><i class="fas fa-coins text-primary" aria-hidden="true"></i><div><strong id="currencyPreview">USD</strong><div class="muted small">{{ __('ui.default_reporting_currency') }}</div></div></div></div></div>
            <div class="setup-summary mt-4"><i class="fas fa-file-shield text-primary" aria-hidden="true"></i><div><strong id="taxPreview">{{ __('ui.tax_setup') }}</strong><p class="muted small mb-0" id="taxDescription">{{ __('ui.tax_description') }}</p></div></div>
            <button class="btn btn-primary w-100 mt-4" type="submit">{{ __('ui.create_and_start') }} <i class="fas fa-arrow-{{ $direction === 'rtl' ? 'left' : 'right' }}" aria-hidden="true"></i></button>
        </form></div></div></main>
</div>
<script>
const configs=@json($countries, JSON_UNESCAPED_UNICODE), country=document.getElementById('country_code'), city=document.getElementById('city'), cityInput=document.getElementById('cityInput'), currency=document.getElementById('currencyPreview'), tax=document.getElementById('taxPreview'), desc=document.getElementById('taxDescription'), oldCity=@json(old('city'));
const labels={city:@json(__('ui.choose_city')), tax:@json(__('ui.tax_setup')), description:@json(__('ui.tax_description'))};
const taxCopy=@json($taxCopy);
function sync(){const c=configs[country.value]||{}, cities=Array.isArray(c.cities)?c.cities:[], hasCityOptions=cities.length>0;city.hidden=!hasCityOptions;city.disabled=!hasCityOptions;city.required=hasCityOptions;cityInput.hidden=hasCityOptions;cityInput.disabled=hasCityOptions;cityInput.required=!hasCityOptions;city.innerHTML='';city.add(new Option(labels.city,''));cities.forEach(x=>{const o=new Option(x,x);if(x===oldCity)o.selected=true;city.add(o)});cityInput.value=oldCity||'';currency.textContent=c.currency||'USD';const copy=taxCopy[country.value]||{};tax.textContent=copy.label||labels.tax;desc.textContent=copy.description||labels.description;}
country.addEventListener('change',sync);sync();
</script>
</body></html>
