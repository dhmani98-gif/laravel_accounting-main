<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Company;
use App\Models\TaxSetting;
use App\Models\User;
use App\Support\AccessControl;
use App\Support\ChartOfAccountsSynchronizer;
use App\Support\SaaS\SubscriptionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLanding(): View|RedirectResponse
    {
        if (Auth::check()) return redirect()->route('dashboard');
        return view('landing');
    }

    public function showRegister(): View
    {
        return view('register', [
            'countries' => $this->getTaxConfigs(),
            'languages' => ['en' => 'English', 'de' => 'Deutsch', 'ar' => 'العربية'],
        ]);
    }

    public function register(Request $request): RedirectResponse
    {
        AccessControl::ensureSeeded();
        $validated = $request->validate([
            'email' => 'required|email|unique:users',
            'password' => 'required|min:6|confirmed',
            'first_name' => 'required|string|max:50',
            'last_name' => 'required|string|max:50',
            'company_name' => 'required|string|max:200',
            'country_code' => 'required|string|max:5',
            'city' => 'required|string|max:100',
            'language' => 'nullable|in:ar,en,de',
        ]);

        $taxConfigs = $this->getTaxConfigs();
        $taxConfig = $taxConfigs[$validated['country_code']] ?? $taxConfigs['US'];
        $language = $validated['language'] ?? ($validated['country_code'] === 'DE' ? 'de' : 'en');
        if ($taxConfig['cities'] !== [] && ! in_array($validated['city'], $taxConfig['cities'], true)) {
            return back()->withErrors(['city' => 'المدينة المحددة لا تتبع الدولة المختارة.'])
                ->withInput($request->except('password', 'password_confirmation'));
        }

        $company = Company::create([
            'name' => $validated['company_name'],
            'city' => $validated['city'],
            'country_code' => $validated['country_code'],
            'currency' => $taxConfig['currency'],
            'fiscal_year_start' => $taxConfig['fiscal_year_start'],
            'subscription_plan' => (string) config('saas.default_trial_plan', 'growth'),
            'subscription_status' => 'trial',
            'subscription_start' => now(),
            'subscription_end' => now()->addDays((int) config('saas.trial_days', 14)),
        ]);

        app(SubscriptionService::class)->startTrialForCompany($company);

        DB::table('tax_profiles')->insert([
            'company_id' => $company->id,
            'jurisdiction' => $taxConfig['jurisdiction'],
            'entity_type' => $taxConfig['default_entity_type'],
            'tax_year' => (int) now()->year,
            'filing_frequency' => $taxConfig['filing_frequency'],
            'accounting_basis' => 'accrual',
            'currency' => $taxConfig['currency'],
            'registrations' => json_encode(['country_code' => $validated['country_code']], JSON_UNESCAPED_UNICODE),
            'settings' => json_encode([
                'market' => $taxConfig['market'],
                'profile_configuration_status' => ($taxConfig['profile_requires_setup'] ?? false) ? 'incomplete' : 'configured',
                'entity_type_confirmed' => ! ($taxConfig['profile_requires_setup'] ?? false),
                'filing_frequency_confirmed' => ! ($taxConfig['profile_requires_setup'] ?? false),
                'tax_year_is_placeholder' => (bool) ($taxConfig['profile_requires_setup'] ?? false),
                'jurisdiction_scope_required' => $validated['country_code'] === 'US' ? 'state_and_local' : ($validated['country_code'] === 'DE' ? 'municipality' : null),
            ], JSON_UNESCAPED_UNICODE),
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::create([
            'name' => trim($validated['first_name'].' '.$validated['last_name']),
            'email' => $validated['email'],
            'first_name' => $validated['first_name'],
            'last_name' => $validated['last_name'],
            'password' => Hash::make($validated['password']),
            'role' => 'owner',
            'language' => $language,
            'must_change_password' => false,
            'company_id' => $company->id,
        ]);

        $ownerRole = \App\Models\Role::query()->where('name', AccessControl::ROLE_OWNER)->first();
        if ($ownerRole) $user->roles()->sync([$ownerRole->id]);
        app(ChartOfAccountsSynchronizer::class)->ensureBaseAccounts($company);

        if ($taxConfig['vat_rate'] > 0) {
            $outputVatAccount = Account::where('code', '2105')->where('company_id', $company->id)->first();
            $inputVatAccount = Account::where('code', '1107')->where('company_id', $company->id)->first();
            TaxSetting::create(['tax_name' => 'VAT', 'tax_name_ar' => 'ضريبة المخرجات', 'tax_type' => 'output_vat', 'country_code' => $validated['country_code'], 'rate' => $taxConfig['vat_rate'], 'is_default' => true, 'account_id' => $outputVatAccount?->id, 'company_id' => $company->id]);
            TaxSetting::create(['tax_name' => 'Input VAT', 'tax_name_ar' => 'ضريبة المدخلات', 'tax_type' => 'input_vat', 'country_code' => $validated['country_code'], 'rate' => $taxConfig['vat_rate'], 'is_default' => false, 'account_id' => $inputVatAccount?->id, 'company_id' => $company->id]);
        }

        Auth::login($user);
        return redirect()->route('dashboard')->with('success', 'تم إنشاء الحساب بنجاح! لديك فترة تجريبية 14 يوم');
    }

    public function showLogin(): View { return view('login'); }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => 'required|email', 'password' => 'required']);
        if (Auth::attempt($credentials, $request->boolean('remember'))) {
            if (! $request->user()->is_active) {
                Auth::logout();
                return back()->withErrors(['email' => 'هذا الحساب معطل حالياً'])->withInput($request->except('password'));
            }
            $request->user()->update(['last_login' => now()]);
            if ($request->user()->requiresPasswordChange()) return redirect()->route('password.change')->with('warning', 'يجب تغيير كلمة المرور قبل متابعة استخدام النظام');
            return redirect()->intended(route('dashboard'));
        }
        return back()->withErrors(['email' => 'بيانات الدخول غير صحيحة'])->withInput($request->except('password'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
        return redirect()->route('login');
    }

    public function showPasswordChange(): View { return view('auth.force_password_change'); }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate(['password' => 'required|string|min:6|confirmed']);
        $request->user()->update(['password' => Hash::make($validated['password']), 'must_change_password' => false]);
        return redirect()->route('dashboard')->with('success', 'تم تحديث كلمة المرور بنجاح');
    }

    private function getTaxConfigs(): array
    {
        return [
            'US' => ['name' => 'United States', 'name_ar' => 'الولايات المتحدة', 'currency' => 'USD', 'cities' => [], 'vat_rate' => 0.0, 'tax_number_label' => 'EIN', 'tax_number_format' => '/^\d{2}-\d{7}$/', 'fiscal_year_start' => '01-01', 'market' => 'us', 'jurisdiction' => 'US-FED', 'default_entity_type' => 'unclassified', 'filing_frequency' => 'undetermined', 'profile_requires_setup' => true, 'tax_label' => 'US tax configuration required', 'tax_description' => 'Federal, state and local requirements depend on entity and operating locations.'],
            'DE' => ['name' => 'Germany', 'name_ar' => 'ألمانيا', 'currency' => 'EUR', 'cities' => [], 'vat_rate' => 0.0, 'tax_number_label' => 'Steuernummer / USt-IdNr.', 'tax_number_format' => '/^[A-Za-z0-9\/-]{5,30}$/', 'fiscal_year_start' => '01-01', 'market' => 'de', 'jurisdiction' => 'DE', 'default_entity_type' => 'unclassified', 'filing_frequency' => 'undetermined', 'profile_requires_setup' => true, 'tax_label' => 'German tax configuration required', 'tax_description' => 'VAT, entity tax, payroll withholding and local trade tax require company-specific setup.'],
            'SA' => ['name' => 'Saudi Arabia', 'name_ar' => 'المملكة العربية السعودية', 'currency' => 'SAR', 'cities' => ['الرياض', 'جدة', 'مكة المكرمة', 'المدينة المنورة', 'الدمام', 'الخبر', 'الظهران', 'الطائف', 'أبها', 'تبوك'], 'vat_rate' => 15.0, 'tax_number_label' => 'الرقم الضريبي', 'tax_number_format' => '/^\d{15}$/', 'fiscal_year_start' => '01-01', 'market' => 'mena', 'jurisdiction' => 'SA', 'default_entity_type' => 'company', 'filing_frequency' => 'quarterly', 'tax_label' => 'إعداد ضريبة القيمة المضافة', 'tax_description' => 'إعدادات VAT قابلة للتوسع حسب نشاط الشركة.'],
            'AE' => ['name' => 'UAE', 'name_ar' => 'الإمارات العربية المتحدة', 'currency' => 'AED', 'cities' => ['دبي', 'أبوظبي', 'الشارقة', 'عجمان', 'رأس الخيمة', 'الفجيرة', 'أم القيوين', 'العين'], 'vat_rate' => 5.0, 'tax_number_label' => 'TRN', 'tax_number_format' => '/^\d{15}$/', 'fiscal_year_start' => '01-01', 'market' => 'mena', 'jurisdiction' => 'AE', 'default_entity_type' => 'company', 'filing_frequency' => 'quarterly', 'tax_label' => 'UAE VAT-ready setup', 'tax_description' => 'ابدأ ببيانات منظمة لضريبة القيمة المضافة.'],
            'EG' => ['name' => 'Egypt', 'name_ar' => 'مصر', 'currency' => 'EGP', 'cities' => ['القاهرة', 'الجيزة', 'الإسكندرية', 'المنصورة', 'طنطا', 'أسيوط', 'الأقصر', 'أسوان'], 'vat_rate' => 14.0, 'tax_number_label' => 'الرقم الضريبي', 'fiscal_year_start' => '01-01', 'market' => 'mena', 'jurisdiction' => 'EG', 'default_entity_type' => 'company', 'filing_frequency' => 'quarterly', 'tax_label' => 'إعداد ضريبي', 'tax_description' => 'إعدادات ضريبية منظمة قابلة للتوسع.'],
            'JO' => ['name' => 'Jordan', 'name_ar' => 'الأردن', 'currency' => 'JOD', 'cities' => ['عمّان', 'إربد', 'الزرقاء', 'العقبة', 'السلط', 'مادبا', 'جرش', 'الكرك'], 'vat_rate' => 16.0, 'tax_number_label' => 'الرقم الضريبي', 'fiscal_year_start' => '01-01', 'market' => 'mena', 'jurisdiction' => 'JO', 'default_entity_type' => 'company', 'filing_frequency' => 'quarterly', 'tax_label' => 'إعداد ضريبي', 'tax_description' => 'إعدادات ضريبية منظمة قابلة للتوسع.'],
        ];
    }
}
