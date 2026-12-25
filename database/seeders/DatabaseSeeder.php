<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();
        $this->call(RolePermissionSeeder::class);
        $this->call(SubscriptionPlanSeeder::class);
        $this->call(MarketTaxFormSeeder::class);
        $this->call(SaudiVatFormSeeder::class);
        if (config('saas.modules.us_germany_tax_enabled', false)) {
            $this->call(USAndGermanyTaxFoundationSeeder::class);
        }
        $this->call(AdminSeeder::class);
        $this->call(DemoSalesReportsSeeder::class);
        $this->call(DemoPurchaseInventorySeeder::class);
        $this->call(LimitedUsersSeeder::class);
    }
}
