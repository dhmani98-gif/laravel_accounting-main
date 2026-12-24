<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_authenticated_company_user_can_open_dashboard(): void
    {
        $company = Company::create([
            'name' => 'Dashboard Test Co',
            'country_code' => 'DE',
            'currency' => 'EUR',
        ]);

        $user = User::factory()->create([
            'first_name' => 'Dashboard',
            'last_name' => 'Owner',
            'name' => 'Dashboard Owner',
            'role' => 'owner',
            'company_id' => $company->id,
            'must_change_password' => false,
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertOk()
            ->assertSee('Dashboard Test Co')
            ->assertSee('dashboard');
    }
}
