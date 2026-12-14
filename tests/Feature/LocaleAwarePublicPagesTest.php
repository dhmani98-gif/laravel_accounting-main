<?php

namespace Tests\Feature;

use Tests\TestCase;

class LocaleAwarePublicPagesTest extends TestCase
{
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

    public function test_landing_page_explains_the_two_market_ready_setups(): void
    {
        $response = $this->withSession(['locale' => 'en'])->get('/');

        $response->assertOk()
            ->assertSee('US tax-ready setup')
            ->assertSee('German tax-ready setup')
            ->assertSee('market-card');
    }
}
