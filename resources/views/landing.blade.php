@php($locale = app()->getLocale())
@php($direction = $locale === 'ar' ? 'rtl' : 'ltr')
<!DOCTYPE html>
<html lang="{{ $locale }}" dir="{{ $direction }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ __('ui.hero_copy') }}">
    <meta name="theme-color" content="#f7f9fc">
    <title>SmartBooks · {{ __('ui.hero_title') }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap{{ $direction === 'rtl' ? '.rtl' : '' }}.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&family=Manrope:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="{{ asset('css/app.css') }}" rel="stylesheet">
</head>
<body class="public-page public-landing">
<a class="skip-link" href="#main-content">{{ __('ui.explore_platform') }}</a>
<header class="landing-header">
    <nav class="container navbar landing-nav py-3" aria-label="{{ __('ui.brand_tagline') }}">
        <a class="brand-lockup" href="{{ route('landing') }}" aria-label="SmartBooks">
            <span class="brand-mark" aria-hidden="true"><i class="fas fa-chart-line"></i></span>
            <span>SmartBooks</span>
        </a>
        <div class="landing-nav-actions">
            <div class="locale-links" role="group" aria-label="{{ __('ui.language') }}">
                @foreach(['ar' => 'العربية', 'en' => 'English', 'de' => 'Deutsch'] as $code => $label)
                    <a href="{{ url()->current() . '?locale=' . $code }}" hreflang="{{ $code }}" lang="{{ $code }}" dir="{{ $code === 'ar' ? 'rtl' : 'ltr' }}" class="{{ $locale === $code ? 'is-active' : '' }}" @if($locale === $code) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </div>
            <a class="nav-link d-none d-md-inline-flex" href="#features">{{ __('ui.features') }}</a>
            <a class="nav-link" href="{{ route('login') }}">{{ __('ui.login') }}</a>
            <a class="btn btn-primary" href="{{ route('register') }}">{{ __('ui.start_free') }}</a>
        </div>
    </nav>
</header>
<main id="main-content">
    <section class="landing-hero">
        <div class="container landing-hero-inner">
            <div class="landing-copy">
                <span class="eyebrow"><i class="fas fa-book-open" aria-hidden="true"></i>{{ __('ui.hero_eyebrow') }}</span>
                <h1>{{ __('ui.hero_title') }}</h1>
                <p class="hero-lead">{{ __('ui.hero_copy') }}</p>
                <div class="landing-cta-row">
                    <a class="btn btn-primary btn-lg" href="{{ route('register') }}">{{ __('ui.create_account') }} <i class="fas fa-arrow-{{ $direction === 'rtl' ? 'left' : 'right' }}" aria-hidden="true"></i></a>
                    <a class="btn btn-secondary btn-lg" href="#features">{{ __('ui.explore_platform') }}</a>
                </div>
                <p class="landing-trial-note"><i class="fas fa-circle-check" aria-hidden="true"></i>{{ __('ui.trial_note') }}</p>
                <div class="landing-proof-list" aria-label="{{ __('ui.features') }}">
                    <span><i class="fas fa-check" aria-hidden="true"></i>{{ __('landing.double_entry') }}</span>
                    <span><i class="fas fa-check" aria-hidden="true"></i>{{ __('landing.company_currency') }}</span>
                    <span><i class="fas fa-check" aria-hidden="true"></i>{{ __('landing.reviewable_records') }}</span>
                </div>
            </div>
            <div class="landing-visual" aria-label="{{ __('landing.preview_note') }}">
                <div class="product-preview">
                    <div class="preview-topbar">
                        <div class="preview-window-dots" aria-hidden="true"><i></i><i></i><i></i></div>
                        <span class="preview-brand"><span class="preview-brand-mark"><i class="fas fa-chart-line" aria-hidden="true"></i></span> SmartBooks</span>
                        <span class="preview-badge">{{ __('landing.preview_badge') }}</span>
                    </div>
                    <div class="preview-body">
                        <div class="preview-heading">
                            <div><span class="preview-kicker">{{ __('landing.workspace_label') }}</span><h2>{{ __('ui.overview') }}</h2></div>
                            <span class="preview-avatar" aria-hidden="true"><i class="fas fa-building"></i></span>
                        </div>
                        <div class="preview-quick-actions">
                            <div><span class="preview-action-icon preview-icon-blue"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></span><span>{{ __('ui.invoices_title') }}</span></div>
                            <div><span class="preview-action-icon preview-icon-green"><i class="fas fa-scale-balanced" aria-hidden="true"></i></span><span>{{ __('landing.ledger_title') }}</span></div>
                            <div><span class="preview-action-icon preview-icon-sand"><i class="fas fa-chart-pie" aria-hidden="true"></i></span><span>{{ __('landing.reports_title') }}</span></div>
                        </div>
                        <div class="preview-ledger-card">
                            <div class="preview-card-heading"><div><span>{{ __('landing.activity_label') }}</span><strong>{{ __('landing.recent_work') }}</strong></div><span class="preview-card-icon"><i class="fas fa-arrow-up-right-from-square" aria-hidden="true"></i></span></div>
                            <div class="preview-ledger-row"><span class="preview-row-icon"><i class="fas fa-file-invoice" aria-hidden="true"></i></span><span class="preview-row-copy"><strong>{{ __('landing.invoice_row') }}</strong><small>{{ __('landing.invoice_subrow') }}</small></span><span class="preview-row-state"><i class="fas fa-circle-check" aria-hidden="true"></i>{{ __('landing.recorded_state') }}</span></div>
                            <div class="preview-ledger-row"><span class="preview-row-icon preview-row-icon-green"><i class="fas fa-book" aria-hidden="true"></i></span><span class="preview-row-copy"><strong>{{ __('landing.journal_row') }}</strong><small>{{ __('landing.journal_subrow') }}</small></span><span class="preview-row-state"><i class="fas fa-scale-balanced" aria-hidden="true"></i>{{ __('landing.balanced_state') }}</span></div>
                        </div>
                        <div class="preview-bottom-note"><i class="fas fa-circle-info" aria-hidden="true"></i>{{ __('landing.preview_note') }}</div>
                    </div>
                </div>
                <span class="preview-orbit preview-orbit-one" aria-hidden="true"></span>
                <span class="preview-orbit preview-orbit-two" aria-hidden="true"></span>
            </div>
        </div>
    </section>

    <section id="features" class="section-block landing-features">
        <div class="container">
            <div class="section-heading">
                <span class="section-kicker">{{ __('ui.features') }}</span>
                <h2>{{ __('ui.workflow_title') }}</h2>
                <p>{{ __('ui.workflow_copy') }}</p>
            </div>
            <div class="row g-3 g-lg-4">
                <div class="col-md-6 col-xl-3"><article class="feature-card"><span class="feature-icon"><i class="fas fa-scale-balanced" aria-hidden="true"></i></span><h3>{{ __('landing.ledger_title') }}</h3><p>{{ __('landing.ledger_copy') }}</p></article></div>
                <div class="col-md-6 col-xl-3"><article class="feature-card"><span class="feature-icon feature-icon-green"><i class="fas fa-file-invoice-dollar" aria-hidden="true"></i></span><h3>{{ __('ui.invoices_title') }}</h3><p>{{ __('ui.invoices_copy') }}</p></article></div>
                <div class="col-md-6 col-xl-3"><article class="feature-card"><span class="feature-icon feature-icon-sand"><i class="fas fa-receipt" aria-hidden="true"></i></span><h3>{{ __('ui.tax_ready_title') }}</h3><p>{{ __('ui.tax_ready_copy') }}</p></article></div>
                <div class="col-md-6 col-xl-3"><article class="feature-card"><span class="feature-icon feature-icon-slate"><i class="fas fa-users" aria-hidden="true"></i></span><h3>{{ __('ui.team_title') }}</h3><p>{{ __('ui.team_copy') }}</p></article></div>
            </div>
        </div>
    </section>

    <section class="section-block pt-0">
        <div class="container">
            <div class="market-panel">
                <div class="market-panel-heading">
                    <div><span class="section-kicker section-kicker-light">{{ __('ui.markets') }}</span><h2>{{ __('ui.market_title') }}</h2><p>{{ __('ui.market_copy') }}</p></div>
                    <div class="market-language-note"><i class="fas fa-earth-americas" aria-hidden="true"></i><span>{{ __('landing.markets_note') }}</span></div>
                </div>
                <div class="market-grid mt-4">
                    <article class="market-card"><div class="market-card-top"><span class="market-card-icon"><i class="fas fa-flag-usa" aria-hidden="true"></i></span><span class="market-card-label">{{ __('ui.country_us') }}</span></div><h3>{{ __('ui.us_tax_label') }}</h3><p>{{ __('ui.us_tax_description') }}</p><span class="market-card-meta">{{ __('ui.us_bullets') }}</span></article>
                    <article class="market-card"><div class="market-card-top"><span class="market-card-icon"><i class="fas fa-landmark" aria-hidden="true"></i></span><span class="market-card-label">{{ __('ui.country_de') }}</span></div><h3>{{ __('ui.de_tax_label') }}</h3><p>{{ __('ui.de_tax_description') }}</p><span class="market-card-meta">{{ __('ui.de_bullets') }}</span></article>
                </div>
                <p class="tax-disclaimer"><i class="fas fa-circle-info" aria-hidden="true"></i>{{ __('landing.tax_disclaimer') }}</p>
            </div>
        </div>
    </section>

    <section class="landing-final-cta">
        <div class="container landing-final-cta-inner">
            <div><span class="section-kicker">SmartBooks</span><h2>{{ __('landing.final_title') }}</h2><p>{{ __('landing.final_copy') }}</p></div>
            <a class="btn btn-primary btn-lg" href="{{ route('register') }}">{{ __('ui.start_free') }} <i class="fas fa-arrow-{{ $direction === 'rtl' ? 'left' : 'right' }}" aria-hidden="true"></i></a>
        </div>
    </section>
</main>
<footer class="site-footer"><div class="container site-footer-inner"><a class="brand-lockup" href="{{ route('landing') }}"><span class="brand-mark" aria-hidden="true"><i class="fas fa-chart-line"></i></span><span>SmartBooks</span></a><span>© {{ date('Y') }} SmartBooks</span><span>{{ __('ui.footer_tagline') }}</span></div></footer>
</body>
</html>
