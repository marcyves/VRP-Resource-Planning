<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Expense;
use App\Models\ExpenseReport;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseEditCancelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
    }

    public function test_validated_report_shows_edit_and_cancel_actions(): void
    {
        [$admin, $expense] = $this->makeExpenseOnReport('validated');

        $this->actingAs($admin)
            ->get(route('treasury.reports.show', $expense->expense_report_id))
            ->assertOk()
            ->assertSee(route('treasury.expenses.edit', $expense), false)
            ->assertSee(route('treasury.expenses.destroy', $expense), false)
            ->assertSee(__('messages.expense_cancel'), false)
            ->assertDontSee(__('messages.expense_paid_locked'), false);
    }

    public function test_can_edit_expense_on_validated_report_and_reopens_draft(): void
    {
        [$admin, $expense] = $this->makeExpenseOnReport('validated');

        $this->actingAs($admin)
            ->get(route('treasury.expenses.edit', $expense))
            ->assertOk()
            ->assertSee($expense->label, false);

        $this->actingAs($admin)
            ->put(route('treasury.expenses.update', $expense), $this->storePayload([
                'label' => 'Restaurant corrigé',
                'amount' => 90,
            ]))
            ->assertRedirect()
            ->assertSessionHas('success', __('messages.expense_saved_report_reopened'));

        $fresh = $expense->fresh();
        $this->assertSame('Restaurant corrigé', $fresh->label);
        $this->assertEqualsWithDelta(90.0, (float) $fresh->amount, 0.02);
        $this->assertSame('draft', $fresh->report->status);
        $this->assertNull($fresh->report->submitted_at);
    }

    public function test_can_cancel_expense_on_validated_report_and_reopens_draft(): void
    {
        [$admin, $expense] = $this->makeExpenseOnReport('validated');
        $reportId = $expense->expense_report_id;

        $this->actingAs($admin)
            ->delete(route('treasury.expenses.destroy', $expense))
            ->assertRedirect(route('treasury.reports.show', $reportId))
            ->assertSessionHas('success', __('messages.expense_cancelled_report_reopened'));

        $this->assertNull($expense->fresh());
        $this->assertSame('draft', ExpenseReport::find($reportId)->status);
    }

    public function test_paid_report_locks_edit_and_cancel(): void
    {
        [$admin, $expense] = $this->makeExpenseOnReport('paid');

        $html = $this->actingAs($admin)
            ->get(route('treasury.reports.show', $expense->expense_report_id))
            ->assertOk()
            ->assertSee(__('messages.expense_paid_locked'), false)
            ->getContent();

        $this->assertStringNotContainsString(route('treasury.expenses.edit', $expense), $html);
        $this->assertStringNotContainsString(route('treasury.expenses.destroy', $expense), $html);

        $this->actingAs($admin)
            ->get(route('treasury.expenses.edit', $expense))
            ->assertForbidden();

        $this->actingAs($admin)
            ->put(route('treasury.expenses.update', $expense), $this->storePayload())
            ->assertForbidden();

        $this->actingAs($admin)
            ->delete(route('treasury.expenses.destroy', $expense))
            ->assertForbidden();

        $this->assertNotNull($expense->fresh());
        $this->assertSame('paid', $expense->fresh()->report->status);
    }

    public function test_standalone_expense_can_still_be_edited_and_cancelled(): void
    {
        $admin = $this->makeAdmin();
        $expense = Expense::create([
            'company_id' => $admin->company_id,
            'expense_date' => '2026-04-15',
            'label' => 'Hors note',
            'amount' => 40,
            'tax_amount' => 20,
        ]);

        $this->actingAs($admin)
            ->put(route('treasury.expenses.update', $expense), [
                'expense_date' => '2026-04-15',
                'label' => 'Hors note corrigée',
                'amount' => 45,
                'tax_amount' => 20,
                'include_in_expense_report' => 0,
            ])
            ->assertRedirect();

        $this->assertSame('Hors note corrigée', $expense->fresh()->label);

        $this->actingAs($admin)
            ->delete(route('treasury.expenses.destroy', $expense))
            ->assertRedirect(route('treasury.expenses.index'));

        $this->assertNull($expense->fresh());
    }

    /**
     * @return array{0: User, 1: Expense}
     */
    private function makeExpenseOnReport(string $status): array
    {
        $admin = $this->makeAdmin();
        $report = ExpenseReport::create([
            'company_id' => $admin->company_id,
            'year' => 2026,
            'month' => 4,
            'status' => $status,
            'submitted_at' => in_array($status, ['validated', 'paid'], true) ? '2026-04-20' : null,
            'reimbursed_at' => $status === 'paid' ? '2026-04-25' : null,
        ]);
        $expense = Expense::create([
            'company_id' => $admin->company_id,
            'expense_report_id' => $report->id,
            'expense_date' => '2026-04-15',
            'label' => 'Restaurant client',
            'amount' => 120,
            'tax_amount' => 20,
        ]);

        return [$admin, $expense];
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
            'label' => 'Restaurant client',
            'amount' => 120,
            'tax_amount' => 20,
            'include_in_expense_report' => 1,
        ], $overrides);
    }
}
