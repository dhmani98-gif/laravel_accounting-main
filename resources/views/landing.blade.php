@php($locale = app()->getLocale())
@php($direction = $locale === 'ar' ? 'rtl' : 'ltr')
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $direction }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ __('ui.hero_copy') }}">
    <title>SmartBooks · {{ __('ui.hero_title') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap{{ $direction === 'rtl' ? '.rtl' : '' }}.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}" rel="stylesheet">
</head>
<body class="public-page public-landing">
<a class="skip-link" href="#main-content">{{ __('ui.explore_platform') }}</a>
<header class="landing-header">
    <nav class="container navbar navbar-expand-lg py-3" aria-label="{{ __('ui.brand_tagline') }}">
        <a class="brand-lockup" href="{{ route('landing') }}" aria-label="SmartBooks">
            <span class="brand-mark" aria-hidden="true"><i class="fas fa-chart-line"></i></span><span>SmartBooks</span>
        </a>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <div class="locale-links" aria-label="{{ __('ui.language') }}">
                @foreach(['ar' => 'العربية', 'en' => 'English', 'de' => 'Deutsch'] as $code => $label)
                    <a href="{{ url()->current() . '?locale=' . $code }}" class="{{ $locale === $code ? 'is-active' : '' }}">{{ $label }}</a>
                @endforeach
            </div>
            <a class="nav-link d-none d-md-inline" href="#features">{{ __('ui.features') }}</a>
            <a class="nav-link" href="{{ route('login') }}">{{ __('ui.login') }}</a>
            <a class="btn btn-primary" href="{{ route('register') }}">{{ __('ui.start_free') }}</a>
        </div>
    </nav>
</header>
<main id="main-content">
    <section class="landing-hero">
        <div class="container py-5 py-lg-6">
            <div class="row align-items-center g-5">
                <div class="col-lg-7">
                    <span class="eyebrow"><i class="fas fa-globe" aria-hidden="true"></i>{{ __('ui.hero_eyebrow') }}</span>
                    <h1>{{ __('ui.hero_title') }}</h1>
                    <p class="hero-lead">{{ __('ui.hero_copy') }}</p>
                    <div class="d-flex flex-wrap gap-3 mt-4">
                        <a class="btn btn-primary btn-lg" href="{{ route('register') }}">{{ __('ui.create_account') }} <i class="fas fa-arrow-{{ $direction === 'rtl' ? 'left' : 'right' }}" aria-hidden="true"></i></a>
                        <a class="btn btn-secondary btn-lg" href="#features">{{ __('ui.explore_platform') }}</a>
                    </div>
                    <p class="small muted mt-3 mb-0"><i class="fas fa-check-circle text-success" aria-hidden="true"></i> {{ __('ui.trial_note') }}</p>
                </div>
                <div class="col-lg-5">
                    <div class="insight-card" aria-label="{{ __('ui.overview') }}">
                        <div class="d-flex justify-content-between align-items-center mb-4"><strong>{{ __('ui.overview') }}</strong><span class="status-badge">{{ __('ui.live') }}</span></div>
                        <div class="row g-3 mb-3">
                            <div class="col-6"><div class="metric"><span>{{ __('ui.revenue') }}</span><strong>$48,260</strong><small class="positive">+12.8%</small></div></div>
                            <div class="col-6"><div class="metric"><span>{{ __('ui.receivables') }}</span><strong>$9,840</strong><small class="accent">{{ __('ui.open_items', ['count' => 24]) }}</small></div></div>
                        </div>
                        <div class="metric-progress"><div class="d-flex justify-content-between small mb-2"><span>{{ __('ui.tax_ready_records') }}</span><strong>86%</strong></div><div class="progress" role="progressbar" aria-label="{{ __('ui.tax_ready_records') }}" aria-valuenow="86" aria-valuemin="0" aria-valuemax="100"><div class="progress-bar" style="width:86%"></div></div></div>
                        <div class="insight-meta"><span><i class="fas fa-shield-halved" aria-hidden="true"></i>{{ __('ui.audit_trail') }}</span><span><i class="fas fa-file-invoice" aria-hidden="true"></i>{{ __('ui.tax_forms') }}</span></div>
                    </div>
                </div>
            </div>
        </div>
    </section>
    <section id="features" class="section-block"><div class="container"><div class="section-heading text-center"><h2>{{ __('ui.workflow_title') }}</h2><p>{{ __('ui.workflow_copy') }}</p></div><div class="row g-4"><div class="col-md-4"><article class="feature-card"><span class="feature-icon"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></span><h3>{{ __('ui.invoices_title') }}</h3><p>{{ __('ui.invoices_copy') }}</p></article></div><div class="col-md-4"><article class="feature-card"><span class="feature-icon"><i class="fas fa-scale-balanced" aria-hidden="true"></i></span><h3>{{ __('ui.tax_ready_title') }}</h3><p>{{ __('ui.tax_ready_copy') }}</p></article></div><div class="col-md-4"><article class="feature-card"><span class="feature-icon"><i class="fas fa-users-gear" aria-hidden="true"></i></span><h3>{{ __('ui.team_title') }}</h3><p>{{ __('ui.team_copy') }}</p></article></div></div></div></section>
    <section class="section-block pt-0"><div class="container"><div class="market-panel"><div class="row align-items-center g-4"><div class="col-lg-7"><h2>{{ __('ui.market_title') }}</h2><p>{{ __('ui.market_copy') }}</p></div><div class="col-lg-5"><div class="market-chips"><span>United States · USD</span><span>Germany · EUR</span><span>English · Deutsch · العربية</span></div></div></div><div class="market-grid mt-4"><article class="market-card"><div class="market-card-top"><span class="market-card-icon"><i class="fas fa-flag-usa" aria-hidden="true"></i></span><span class="status-badge">{{ __('ui.country_us') }}</span></div><h3>{{ __('ui.us_tax_label') }}</h3><p>{{ __('ui.us_tax_description') }}</p><span class="market-card-meta">{{ __('ui.us_bullets') }}</span></article><article class="market-card"><div class="market-card-top"><span class="market-card-icon"><i class="fas fa-landmark" aria-hidden="true"></i></span><span class="status-badge">{{ __('ui.country_de') }}</span></div><h3>{{ __('ui.de_tax_label') }}</h3><p>{{ __('ui.de_tax_description') }}</p><span class="market-card-meta">{{ __('ui.de_bullets') }}</span></article></div></div></div></section>
</main>
<footer class="site-footer"><div class="container d-flex flex-wrap justify-content-between gap-2"><span>© {{ date('Y') }} SmartBooks</span><span>{{ __('ui.footer_tagline') }}</span></div></footer>
</body>
</html>
