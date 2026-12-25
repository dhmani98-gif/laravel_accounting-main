<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\SaudiVatFormSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SaudiVatReturnFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(ValidateCsrfToken::class);
    }

    public function test_saudi_vat_return_end_to_end_calculation_override_approval_and_export(): void
    {
        $this->seed(SaudiVatFormSeeder::class);
        // Verify seeder idempotency
        $this->seed(SaudiVatFormSeeder::class);

        $this->assertDatabaseHas('tax_rule_packs', ['code' => 'SA-VAT-2026', 'status' => 'approved']);
        $this->assertDatabaseHas('tax_form_definitions', ['code' => 'SA-VAT-Q', 'jurisdiction' => 'SA', 'status' => 'approved']);
        $this->assertDatabaseHas('tax_form_definitions', ['code' => 'SA-VAT-M', 'jurisdiction' => 'SA', 'status' => 'approved']);

        $companyId = DB::table('companies')->insertGetId([
            'name' => 'Riyadh Trading LLC',
            'country_code' => 'SA',
            'currency' => 'SAR',
            'tax_number' => '300123456700003',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $user = User::create([
            'name' => 'Saudi Accountant',
            'first_name' => 'Saudi',
            'last_name' => 'Accountant',
            'email' => 'saudi-vat-owner@example.test',
            'password' => 'secret',
            'role' => 'owner',
            'company_id' => $companyId,
            'must_change_password' => false,
            'is_active' => true,
        ]);

        $cashId = $this->createAccount($companyId, '110101', 'Cash', 'asset');
        $salesRootId = $this->createAccount($companyId, '4101', 'Sales Revenue', 'revenue');
        $salesChildId = $this->createAccount($companyId, '4101-P1', 'Sales - Product 1', 'revenue', $salesRootId);
        $outputVatId = $this->createAccount($companyId, '2105', 'Output VAT Payable', 'liability');
        $cogsId = $this->createAccount($companyId, '5101', 'Cost of Goods Sold', 'cogs');
        $inputVatId = $this->createAccount($companyId, '1107', 'Input VAT Pending Review', 'asset');

        // Post Q1 2026 sales entry: 10,000.00 sales + 1,500.00 output VAT
        $salesEntryId = DB::table('journal_entries')->insertGetId([
            'entry_number' => 'JE-SA-001',
            'entry_date' => '2026-02-10',
            'description' => 'Q1 standard rated sales',
            'entry_type' => 'manual',
            'status' => 'posted',
            'total_debit' => 11500.00,
            'total_credit' => 11500.00,
            'company_id' => $companyId,
            'created_by' => $user->id,
            'posted_by' => $user->id,
            'posted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('journal_lines')->insert([
            ['journal_entry_id' => $salesEntryId, 'account_id' => $cashId, 'description' => 'Cash received', 'debit' => 11500.00, 'credit' => 0],
            ['journal_entry_id' => $salesEntryId, 'account_id' => $salesChildId, 'description' => 'Product sales', 'debit' => 0, 'credit' => 10000.00],
            ['journal_entry_id' => $salesEntryId, 'account_id' => $outputVatId, 'description' => 'Output VAT 15%', 'debit' => 0, 'credit' => 1500.00],
        ]);

        // Post Q1 2026 purchase entry: 4,000.00 purchases + 600.00 input VAT
        $purchaseEntryId = DB::table('journal_entries')->insertGetId([
            'entry_number' => 'JE-SA-002',
            'entry_date' => '2026-03-05',
            'description' => 'Q1 domestic purchases',
            'entry_type' => 'manual',
            'status' => 'posted',
            'total_debit' => 4600.00,
            'total_credit' => 4600.00,
            'company_id' => $companyId,
            'created_by' => $user->id,
            'posted_by' => $user->id,
            'posted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('journal_lines')->insert([
            ['journal_entry_id' => $purchaseEntryId, 'account_id' => $cogsId, 'description' => 'Purchases', 'debit' => 4000.00, 'credit' => 0],
            ['journal_entry_id' => $purchaseEntryId, 'account_id' => $inputVatId, 'description' => 'Input VAT 15%', 'debit' => 600.00, 'credit' => 0],
            ['journal_entry_id' => $purchaseEntryId, 'account_id' => $cashId, 'description' => 'Cash paid', 'debit' => 0, 'credit' => 4600.00],
        ]);

        $definitionId = (int) DB::table('tax_form_definitions')->where('code', 'SA-VAT-Q')->value('id');

        $this->actingAs($user);

        // 1. Create Q1 2026 Saudi VAT return run
        $create = $this->postJson("/api/tax/forms/{$definitionId}/runs", [
            'period_start' => '2026-01-01',
            'period_end' => '2026-03-31',
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.run.status', 'calculated')
            ->assertJsonPath('data.run.form.code', 'SA-VAT-Q')
            ->assertJsonPath('data.can_edit', true)
            ->assertJsonPath('data.can_approve', true)
            ->assertJsonPath('data.can_export', true);

        $fieldsByKey = collect($create->json('data.fields'))->keyBy('field_key');
        $this->assertSame('10000.00', $fieldsByKey['standard_rated_sales_amount']['reported_value']);
        $this->assertSame('1500.00', $fieldsByKey['standard_rated_sales_vat']['reported_value']);
        $this->assertSame('10000.00', $fieldsByKey['total_sales_amount']['reported_value']);
        $this->assertSame('1500.00', $fieldsByKey['total_output_vat']['reported_value']);
        $this->assertSame('4000.00', $fieldsByKey['standard_rated_purchases_amount']['reported_value']);
        $this->assertSame('600.00', $fieldsByKey['standard_rated_purchases_vat']['reported_value']);
        $this->assertSame('4000.00', $fieldsByKey['total_purchases_amount']['reported_value']);
        $this->assertSame('600.00', $fieldsByKey['total_input_vat']['reported_value']);
        $this->assertSame('900.00', $fieldsByKey['total_vat_due_current_period']['reported_value']);
        $this->assertSame('900.00', $fieldsByKey['net_vat_due']['reported_value']);

        // Non-blocking warning for input VAT eligibility review should be present
        $validations = collect($create->json('data.validations'));
        $this->assertTrue($validations->contains(fn (array $v): bool => $v['rule_code'] === 'input_vat_eligibility_review' && $v['severity'] === 'warning'));

        $runId = (int) $create->json('data.run.id');
        $correctionsFieldId = (int) $fieldsByKey['prior_period_corrections']['field_id'];

        // 2. Manual override on Box 14 (prior_period_corrections = 100.00) recalculates Box 16 (net_vat_due = 1000.00)
        $override = $this->patchJson("/api/tax/runs/{$runId}/fields/{$correctionsFieldId}", [
            'reported_value' => '100.00',
            'override_reason' => 'Prior period minor VAT adjustment within SAR 5,000 threshold.',
        ]);
        $override->assertOk()
            ->assertJsonPath('data.run.status', 'ready_for_review');

        $updatedFields = collect($override->json('data.fields'))->keyBy('field_key');
        $this->assertSame('100.00', $updatedFields['prior_period_corrections']['reported_value']);
        $this->assertSame('1000.00', $updatedFields['net_vat_due']['reported_value']);

        // 3. Approve and lock the return
        $approve = $this->postJson("/api/tax/runs/{$runId}/approve");
        $approve->assertOk()
            ->assertJsonPath('data.run.status', 'approved')
            ->assertJsonPath('data.can_edit', false)
            ->assertJsonPath('data.can_approve', false)
            ->assertJsonPath('data.can_export', true);

        $this->assertDatabaseHas('tax_audit_events', [
            'tax_return_run_id' => $runId,
            'event_type' => 'tax_return_approved',
        ]);

        // Locked run rejects further edits with 409 Conflict
        $this->patchJson("/api/tax/runs/{$runId}/fields/{$correctionsFieldId}", [
            'reported_value' => '200.00',
            'override_reason' => 'Attempting to edit an approved return should fail.',
        ])->assertStatus(409);

        // 4. Export preparation JSON summary
        $export = $this->getJson("/api/tax/runs/{$runId}/export?download=1");
        $export->assertOk()
            ->assertJsonPath('data.company.tax_number', '300123456700003')
            ->assertJsonPath('data.run.status', 'approved')
            ->assertJsonPath('data.run.form.code', 'SA-VAT-Q');
        $this->assertStringContainsString('attachment;', (string) $export->headers->get('Content-Disposition'));
        $this->assertStringContainsString('ZATCA', (string) $export->json('data.filing_notice'));

        // 5. Tax center page renders cleanly with SA-VAT-Q and SA-VAT-M
        $this->get('/tax-center')
            ->assertOk()
            ->assertSee('SA-VAT-Q')
            ->assertSee('SA-VAT-M');
    }

    private function createAccount(
        int $companyId,
        string $code,
        string $name,
        string $type,
        ?int $parentId = null,
    ): int {
        return DB::table('accounts')->insertGetId([
            'code' => $code,
            'name' => $name,
            'account_type' => $type,
            'parent_id' => $parentId,
            'company_id' => $companyId,
            'is_active' => true,
            'is_system' => true,
            'balance' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
