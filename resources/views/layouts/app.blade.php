<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->getLocale() === 'ar' ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title', 'المحاسب الذكي') | SmartBooks</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap{{ app()->getLocale() === 'ar' ? '.rtl' : '' }}.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=IBM+Plex+Sans+Arabic:wght@300;400;500;600;700&family=Tajawal:wght@400;500;700;800&display=swap" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
    <link rel="stylesheet" href="{{ asset('css/saas-ui.css') }}">
    @stack('styles')
</head>
<body>
    <a class="skip-link" href="#main-content">{{ __('navigation.skip_to_content') }}</a>
    @php($currentUser = request()->user())
    @php($currentCompany = auth()->user()?->company ?? \App\Models\Company::first())
    <div class="sidebar" id="sidebar">
        <div class="sidebar-header">
            @if($currentCompany?->logo_url)
                <img src="{{ $currentCompany->logoUrl() }}" alt="{{ $currentCompany->name }}" style="height: 40px; max-width: 180px; object-fit: contain;">
            @else
                <i class="fas fa-chart-line"></i>
                <span class="sidebar-brand">SmartBooks</span>
            @endif
        </div>

        <nav class="sidebar-nav" aria-label="{{ __('navigation.main_navigation') }}">
            <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                <i class="fas fa-tachometer-alt"></i>
                <span>{{ __('navigation.dashboard') }}</span>
            </a>
            @if ($currentUser?->hasPermission('manage_users'))
                <a href="{{ route('users.index') }}" class="nav-link {{ request()->routeIs('users.*') ? 'active' : '' }}">
                    <i class="fas fa-user-shield"></i>
                    <span>{{ __('navigation.users') }}</span>
                </a>
            @endif
            @if ($currentUser?->hasPermission('manage_employees'))
                <a href="{{ route('branches.index') }}" class="nav-link {{ request()->routeIs('branches.*') ? 'active' : '' }}">
                    <i class="fas fa-code-branch"></i>
                    <span>{{ __('navigation.branches') }}</span>
                </a>
                @if (config('saas.modules.hr_enabled', false))
                    <a href="{{ route('employees.index') }}" class="nav-link {{ request()->routeIs('employees.*') || request()->routeIs('hr') ? 'active' : '' }}">
                        <i class="fas fa-user-tie"></i>
                        <span>{{ __('navigation.employees') }}</span>
                    </a>
                @endif
            @endif
            @if ($currentUser?->hasPermission('manage_invoices'))
                <a href="{{ route('invoices') }}" class="nav-link {{ request()->routeIs('invoices*') ? 'active' : '' }}">
                    <i class="fas fa-file-invoice"></i>
                    <span>{{ __('navigation.sales') }}</span>
                </a>
                <a href="{{ route('sales_channels.index') }}" class="nav-link {{ request()->routeIs('sales_channels.*') ? 'active' : '' }}">
                    <i class="fas fa-share-nodes"></i>
                    <span>{{ __('navigation.sales_channels') }}</span>
                </a>
            @endif
            @if ($currentUser?->hasPermission('manage_purchases'))
                <a href="{{ route('purchases') }}" class="nav-link {{ request()->routeIs('purchases') ? 'active' : '' }}">
                    <i class="fas fa-shopping-cart"></i>
                    <span>{{ __('navigation.purchases') }}</span>
                </a>
            @endif
            @if ($currentUser?->hasPermission('manage_customers'))
                <a href="{{ route('customers') }}" class="nav-link {{ request()->routeIs('customers') ? 'active' : '' }}">
                    <i class="fas fa-users"></i>
                    <span>{{ __('navigation.customers') }}</span>
                </a>
            @endif
            @if ($currentUser?->hasPermission('manage_suppliers'))
                <a href="{{ route('suppliers') }}" class="nav-link {{ request()->routeIs('suppliers') ? 'active' : '' }}">
                    <i class="fas fa-truck"></i>
                    <span>{{ __('navigation.suppliers') }}</span>
                </a>
            @endif
            @if ($currentUser?->hasPermission('manage_products'))
                <a href="{{ route('products') }}" class="nav-link {{ request()->routeIs('products') ? 'active' : '' }}">
                    <i class="fas fa-box"></i>
                    <span>{{ __('navigation.products') }}</span>
                </a>
            @endif
            @if ($currentUser?->hasPermission('manage_accounts'))
                <a href="{{ route('chart_of_accounts') }}" class="nav-link {{ request()->routeIs('chart_of_accounts*') ? 'active' : '' }}">
                    <i class="fas fa-sitemap"></i>
                    <span>{{ __('navigation.accounts') }}</span>
                </a>
                <a href="{{ route('expenses') }}" class="nav-link {{ request()->routeIs('expenses*') ? 'active' : '' }}">
                    <i class="fas fa-receipt"></i>
                    <span>{{ __('navigation.expenses') }}</span>
                </a>
            @endif
            @if ($currentUser?->hasPermission('manage_journal_entries'))
                <a href="{{ route('journal_entries') }}" class="nav-link {{ request()->routeIs('journal_entries*') ? 'active' : '' }}">
                    <i class="fas fa-book"></i>
                    <span>{{ __('navigation.journals') }}</span>
                </a>
            @endif
            @if ($currentUser?->hasPermission('view_reports'))
                <a href="{{ route('reports') }}" class="nav-link {{ request()->routeIs('reports') ? 'active' : '' }}">
                    <i class="fas fa-chart-bar"></i>
                    <span>{{ __('navigation.reports') }}</span>
                </a>
                <a href="{{ route('tax.center') }}" class="nav-link {{ request()->routeIs('tax.center') ? 'active' : '' }}">
                    <i class="fas fa-file-invoice-dollar"></i>
                    <span>{{ __('messages.tax_center') }}</span>
                </a>
                <a href="{{ route('zatca.index') }}" class="nav-link {{ request()->routeIs('zatca.*') ? 'active' : '' }}">
                    <i class="fas fa-shield-halved"></i>
                    <span>{{ app()->getLocale() === 'ar' ? 'فاتورة (ZATCA)' : 'ZATCA FATOORA' }}</span>
                </a>
            @endif
            @if ($currentUser?->hasPermission('manage_settings'))
                <a href="{{ route('billing.index') }}" class="nav-link {{ request()->routeIs('billing.*') ? 'active' : '' }}">
                    <i class="fas fa-credit-card"></i>
                    <span>{{ app()->getLocale() === 'ar' ? 'الاشتراك والباقات' : 'Billing & Plans' }}</span>
                </a>
                <a href="{{ route('settings') }}" class="nav-link {{ request()->routeIs('settings') ? 'active' : '' }}">
                    <i class="fas fa-cog"></i>
                    <span>{{ __('navigation.settings') }}</span>
                </a>
            @endif
        </nav>
    </div>

    <div class="sidebar-overlay" id="sidebarOverlay" onclick="toggleSidebar(false)" aria-hidden="true"></div>

    <div class="main-content" id="main-content">
        <nav class="top-navbar">
            <button type="button" class="btn btn-link sidebar-toggle" onclick="toggleSidebar()" aria-label="{{ __('navigation.open_menu') }}" aria-expanded="false" aria-controls="sidebar">
                <i class="fas fa-bars" aria-hidden="true"></i>
            </button>
            
            @if($currentCompany?->logo_url)
                {{-- Mobile logo only shown on small screens --}}
                <div class="d-lg-none ms-3">
                    <img src="{{ $currentCompany->logoUrl() }}" alt="{{ $currentCompany->name }}" style="height: 32px; max-width: 120px; object-fit: contain;">
                </div>
            @endif

            <div class="top-nav-right">
                @if ($currentUser?->hasPermission('manage_settings') && $currentCompany)
                    <a href="{{ route('billing.index') }}" class="plan-pill d-none d-md-inline-flex me-2">
                        <i class="fas fa-crown"></i>
                        <span>{{ strtoupper((string) ($currentCompany->subscription_plan ?: 'trial')) }}</span>
                    </a>
                @endif
                <form method="POST" action="{{ route('preferences.language.update') }}" class="d-inline-flex align-items-center me-2">
                    @csrf
                    <label class="visually-hidden" for="languageSwitcher">{{ __('messages.switch_language') }}</label>
                    <select id="languageSwitcher" name="language" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="{{ __('messages.switch_language') }}">
                        @php($uiLocales = config('saas.ui_locales', ['ar', 'en']))
                        @if (in_array('ar', $uiLocales, true))
                            <option value="ar" {{ app()->getLocale() === 'ar' ? 'selected' : '' }}>العربية</option>
                        @endif
                        @if (in_array('en', $uiLocales, true))
                            <option value="en" {{ app()->getLocale() === 'en' ? 'selected' : '' }}>English</option>
                        @endif
                        @if (in_array('de', $uiLocales, true))
                            <option value="de" {{ app()->getLocale() === 'de' ? 'selected' : '' }}>Deutsch</option>
                        @endif
                    </select>
                </form>
                <div class="dropdown">
                    <button class="btn btn-link dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" aria-label="{{ __('navigation.account_menu') }}">
                        <i class="fas fa-user-circle" aria-hidden="true"></i>
                        {{ $currentUser?->full_name }}
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <span class="dropdown-item-text text-muted small">{{ __('navigation.role') }}: {{ $currentUser?->role_label }}</span>
                        </li>
                        @if ($currentUser?->hasPermission('manage_users'))
                            <li>
                                <a class="dropdown-item" href="{{ route('users.index') }}">
                                    <i class="fas fa-user-shield me-2"></i>{{ __('navigation.users') }}
                                </a>
                            </li>
                        @endif
                        @if ($currentUser?->hasPermission('manage_settings'))
                            <li>
                                <a class="dropdown-item" href="{{ route('settings') }}">
                                    <i class="fas fa-cog me-2"></i>{{ __('navigation.settings') }}
                                </a>
                            </li>
                        @endif
                        <li><hr class="dropdown-divider"></li>
                        <li>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="dropdown-item text-danger">
                                    <i class="fas fa-sign-out-alt me-2"></i>{{ __('navigation.logout') }}
                                </button>
                            </form>
                        </li>
                    </ul>
                </div>
            </div>
        </nav>

        <div class="container-fluid px-4 mt-3">
            @foreach (['success', 'error', 'warning'] as $flashType)
                @if (session()->has($flashType))
                    <div class="alert alert-{{ $flashType === 'error' ? 'danger' : $flashType }} alert-dismissible fade show" role="alert">
                        {{ session($flashType) }}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('navigation.close_alert') }}"></button>
                    </div>
                @endif
            @endforeach

            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <ul class="mb-0">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="{{ __('navigation.close_alert') }}"></button>
                </div>
            @endif
        </div>

        <main id="main-content" class="container-fluid px-4 py-3" tabindex="-1">
            @yield('content')
        </main>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="{{ asset('js/app.js') }}"></script>
    @stack('scripts')
</body>
</html>
