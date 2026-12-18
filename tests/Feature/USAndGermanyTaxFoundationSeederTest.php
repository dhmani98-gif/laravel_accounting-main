<?php

declare(strict_types=1);

namespace Tests\Feature;

use Database\Seeders\USAndGermanyTaxFoundationSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class USAndGermanyTaxFoundationSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_us_and_german_rule_packs_are_source_linked_drafts_only(): void
    {
        $seeder = new USAndGermanyTaxFoundationSeeder();
        $seeder->run();

        $packs = DB::table('tax_rule_packs')->orderBy('code')->get();
        $this->assertCount(4, $packs);
        $this->assertSame(['DE', 'DE-LOCAL', 'US-FED', 'US-STATE'], $packs->pluck('jurisdiction')->sort()->values()->all());

        foreach ($packs as $pack) {
            $this->assertSame('draft', $pack->status);
            $this->assertNotEmpty($pack->source_uri);
            $this->assertNull($pack->approved_at);
            $this->assertNull($pack->approved_by);
            $this->assertTrue((bool) json_decode($pack->metadata, true)['legal_review_required']);
            $this->assertGreaterThan(0, DB::table('tax_rules')->where('tax_rule_pack_id', $pack->id)->count());
        }

        $salesPackId = $packs->firstWhere('code', 'US-STATE-LOCAL-SALES-USE')->id;
        $salesRules = DB::table('tax_rules')->where('tax_rule_pack_id', $salesPackId)->get();
        $this->assertTrue($salesRules->every(fn (object $rule): bool => $rule->numeric_value === null));
        $this->assertNotEmpty($salesRules->firstWhere('rule_key', 'sales_use.required_jurisdiction_facts'));

        $dePackId = $packs->firstWhere('code', 'DE-NATIONAL-TAX')->id;
        $standardVat = DB::table('tax_rules')->where('tax_rule_pack_id', $dePackId)->where('rule_key', 'vat.rate.standard')->first();
        $this->assertEqualsWithDelta(19.0, (float) $standardVat->numeric_value, 0.0000001);
        $this->assertStringContainsString('exemptions', $standardVat->effective_condition);

        $seeder->run();
        $this->assertSame(4, DB::table('tax_rule_packs')->count());
        $this->assertSame(17, DB::table('tax_rules')->count());
        $this->assertSame(4, DB::table('tax_rule_packs')->where('status', 'draft')->count());
    }
}
