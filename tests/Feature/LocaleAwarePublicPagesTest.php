<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LocaleAwarePublicPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_pages_use_the_selected_locale_and_direction(): void
    {
        $landing = $this->withSession(['locale' => 'de'])->get('/');
        $register = $this->withSession(['locale' => 'de'])->get('/register');

        $landing->assertOk()
            ->assertSee('<html lang="de" dir="ltr">', false)
            ->assertSee('Klarere Buchhaltung für sicheres Wachstum');

        $register->assertOk()
            ->assertSee('<html lang="de" dir="ltr">', false)
            ->assertSee('Arbeitsbereich für Ihr Unternehmen erstellen');
    }

    public function test_arabic_public_pages_use_rtl_without_english_dashboard_copy(): void
    {
        $response = $this->withSession(['locale' => 'ar'])->get('/');

        $response->assertOk()
            ->assertSee('<html lang="ar" dir="rtl">', false)
            ->assertSee('محاسبة واضحة تساعدك على النمو بثقة.')
            ->assertDontSee('Financial overview')
            ->assertDontSee('Tax-ready records');
    }

    public function test_landing_page_marks_us_and_germany_tax_coverage_as_provisional(): void
    {
        $response = $this->withSession(['locale' => 'en'])->get('/');

        $response->assertOk()
            ->assertSee('U.S. tax coverage in progress')
            ->assertSee('German tax coverage in progress')
            ->assertSee('draft 1040 and 1120 forms')
            ->assertSee('draft UStVA form')
            ->assertSee('market-card');
    }

    public function test_authenticated_user_can_switch_locale_and_keep_it_in_session(): void
    {
        $companyId = DB::table('companies')->insertGetId([
            'name' => 'Locale Test Company',
            'country_code' => 'SA',
            'currency' => 'SAR',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $user = User::create([
            'name' => 'Locale Test User',
            'first_name' => 'Locale',
            'last_name' => 'User',
            'email' => 'locale-test@example.test',
            'password' => 'secret',
            'role' => 'owner',
            'company_id' => $companyId,
            'language' => 'ar',
            'must_change_password' => false,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get('/?locale=de')
            ->assertRedirect(route('dashboard'));

        $this->get('/dashboard')
            ->assertOk()
            ->assertSee('<html lang="de" dir="ltr">', false)
            ->assertSee('Gesamtumsatz in diesem Monat');
    }
}
