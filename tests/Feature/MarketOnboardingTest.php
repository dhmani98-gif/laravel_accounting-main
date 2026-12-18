<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MarketOnboardingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_registration_page_exposes_us_and_germany_market_options(): void
    {
        $response = $this->get('/register');

        $response->assertOk()
            ->assertSee('الولايات المتحدة')
            ->assertSee('ألمانيا')
            ->assertSee('English')
            ->assertSee('Deutsch');
    }

    public function test_germany_registration_persists_eur_language_and_tax_profile(): void
    {
        $response = $this->post('/register', [
            'email' => 'germany-market@example.test',
            'password' => 'password',
            'password_confirmation' => 'password',
            'first_name' => 'Market',
            'last_name' => 'Owner',
            'company_name' => 'Berlin Market GmbH',
            'country_code' => 'DE',
            'city' => 'Berlin',
            'language' => 'de',
        ]);

        $response->assertRedirect('/dashboard');
        $this->assertDatabaseHas('companies', ['country_code' => 'DE', 'currency' => 'EUR']);
        $this->assertDatabaseHas('users', ['email' => 'germany-market@example.test', 'language' => 'de']);
        $this->assertDatabaseHas('tax_profiles', [
            'jurisdiction' => 'DE',
            'currency' => 'EUR',
            'entity_type' => 'unclassified',
            'filing_frequency' => 'undetermined',
        ]);
        $profile = DB::table('tax_profiles')->where('jurisdiction', 'DE')->first();
        $this->assertSame('incomplete', json_decode($profile->settings, true)['profile_configuration_status']);
        $this->assertDatabaseMissing('tax_settings', ['company_id' => $profile->company_id]);
    }
}
