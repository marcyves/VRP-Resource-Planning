<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Expense;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseVatNonRecoverableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
    }

    public function test_create_form_exposes_vat_non_recoverable_checkbox(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get(route('treasury.expenses.create'))
            ->assertOk()
            ->assertSee('name="vat_non_recoverable"', false)
            ->assertSee(__('messages.vat_non_recoverable'), false)
            ->assertSee(__('messages.vat_non_recoverable_help'), false);
    }

    public function test_store_keeps_recoverable_vat_split_by_default(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post(route('treasury.expenses.store'), $this->storePayload())
            ->assertRedirect();

        $expense = Expense::query()->first();
        $this->assertNotNull($expense);
        $this->assertFalse($expense->vatIsNonRecoverable());
        $this->assertEqualsWithDelta(120.0, $expense->amountTtc(), 0.02);
        $this->assertEqualsWithDelta(100.0, $expense->amountHt(), 0.02);
    }

    public function test_non_recoverable_vat_uses_ttc_as_ht_on_report_and_pdf(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post(route('treasury.expenses.store'), $this->storePayload([
                'label' => 'Restaurant client',
                'vat_non_recoverable' => 1,
            ]))
            ->assertRedirect();

        $expense = Expense::query()->first();
        $this->assertTrue($expense->vatIsNonRecoverable());
        $this->assertEqualsWithDelta(20.0, $expense->taxRate(), 0.02);
        $this->assertEqualsWithDelta(120.0, $expense->amountHt(), 0.02);
        $this->assertEqualsWithDelta(120.0, $expense->amountTtc(), 0.02);
        $this->assertNotNull($expense->expense_report_id);

        $this->actingAs($admin)
            ->get(route('treasury.reports.show', $expense->expense_report_id))
            ->assertOk()
            ->assertSee('Restaurant client', false)
            ->assertSee(__('messages.vat_non_recoverable_short'), false)
            ->assertSee('120,00 €', false)
            ->assertDontSee('100.00', false);

        $pdf = $this->actingAs($admin)
            ->get(route('treasury.reports.pdf', $expense->expense_report_id))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf')
            ->getContent();

        $this->assertStringStartsWith('%PDF', $pdf);
    }

    public function test_edit_can_clear_non_recoverable_flag(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post(route('treasury.expenses.store'), $this->storePayload([
                'vat_non_recoverable' => 1,
            ]));

        $expense = Expense::query()->first();

        $editHtml = $this->actingAs($admin)
            ->get(route('treasury.expenses.edit', $expense))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('name="vat_non_recoverable" value="1"', $editHtml);
        $this->assertMatchesRegularExpression('/name="vat_non_recoverable"[^>]*\bchecked\b/', $editHtml);

        $this->actingAs($admin)
            ->put(route('treasury.expenses.update', $expense), $this->storePayload([
                'vat_non_recoverable' => 0,
            ]))
            ->assertRedirect();

        $fresh = $expense->fresh();
        $this->assertFalse($fresh->vatIsNonRecoverable());
        $this->assertEqualsWithDelta(100.0, $fresh->amountHt(), 0.02);
    }

    private function makeAdmin(): User
    {
        $company = Company::factory()->create();

        return User::factory()->create([
            'company_id' => $company->id,
            'status_id' => Status::ADMIN,
            'mode' => 'Edit',
            'password' => 'password',
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function storePayload(array $overrides = []): array
    {
        return array_merge([
            'expense_date' => '2026-04-15',
            'label' => 'Frais test',
            'amount' => 120,
            'tax_amount' => 20,
            'include_in_expense_report' => 1,
            'vat_non_recoverable' => 0,
        ], $overrides);
    }
}
