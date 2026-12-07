<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseReport;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseTotalsAndCategoriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
    }

    public function test_expenses_page_shows_annual_expense_report_total(): void
    {
        $admin = $this->makeAdmin();
        $this->makeReportExpense($admin, 1, 120, 'Restaurant');
        $this->makeReportExpense($admin, 3, 80, 'Restaurant');
        Expense::create([
            'company_id' => $admin->company_id,
            'expense_date' => '2026-04-10',
            'label' => 'Hors note',
            'amount' => 40,
            'tax_amount' => 20,
            'category' => 'Hôtel',
        ]);

        $other = $this->makeAdmin();
        $this->makeReportExpense($other, 2, 999, 'Restaurant');

        $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.expenses.index'))
            ->assertOk()
            ->assertSee(__('messages.expense_report_annual_total'), false)
            ->assertSee('200.00€', false)
            ->assertSee(route('treasury.expenses.categories'), false)
            ->assertSee(__('messages.expense_categories'), false)
            ->assertDontSee('999.00€', false);
    }

    public function test_saving_expense_persists_category_for_later_reuse(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post(route('treasury.expenses.store'), $this->storePayload([
                'category' => 'Restaurant',
            ]))
            ->assertRedirect();

        $this->assertDatabaseHas('expense_categories', [
            'company_id' => $admin->company_id,
            'name' => 'Restaurant',
        ]);
        $this->assertSame('Restaurant', Expense::query()->first()->category);

        $html = $this->actingAs($admin)
            ->get(route('treasury.expenses.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('list="expense-categories"', $html);
        $this->assertStringContainsString('<option value="Restaurant"></option>', $html);
    }

    public function test_reuses_existing_category_spelling_and_allows_a_new_one(): void
    {
        $admin = $this->makeAdmin();
        ExpenseCategory::rememberForCompany($admin->company_id, 'Restaurant');

        $this->actingAs($admin)
            ->post(route('treasury.expenses.store'), $this->storePayload([
                'label' => 'Déjeuner',
                'category' => 'restaurant',
            ]))
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('treasury.expenses.store'), $this->storePayload([
                'expense_date' => '2026-05-02',
                'label' => 'Nuitée',
                'amount' => 90,
                'category' => 'Hôtel',
            ]))
            ->assertRedirect();

        $this->assertEquals(1, ExpenseCategory::where('company_id', $admin->company_id)->where('name', 'Restaurant')->count());
        $this->assertEquals(2, ExpenseCategory::where('company_id', $admin->company_id)->count());
        $this->assertSame('Restaurant', Expense::where('label', 'Déjeuner')->value('category'));
        $this->assertDatabaseHas('expense_categories', [
            'company_id' => $admin->company_id,
            'name' => 'Hôtel',
        ]);

        $html = $this->actingAs($admin)
            ->get(route('treasury.expenses.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<option value="Restaurant"></option>', $html);
        $this->assertStringContainsString('<option value="Hôtel"></option>', $html);
    }

    public function test_category_stays_available_after_last_expense_is_removed(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post(route('treasury.expenses.store'), $this->storePayload([
                'category' => 'Péage',
            ]))
            ->assertRedirect();

        $expense = Expense::query()->first();
        $this->actingAs($admin)
            ->delete(route('treasury.expenses.destroy', $expense))
            ->assertRedirect();

        $this->assertDatabaseHas('expense_categories', [
            'company_id' => $admin->company_id,
            'name' => 'Péage',
        ]);

        $this->actingAs($admin)
            ->get(route('treasury.expenses.create'))
            ->assertOk()
            ->assertSee('<option value="Péage"></option>', false);
    }

    public function test_category_totals_page_groups_amounts_per_company_and_year(): void
    {
        $admin = $this->makeAdmin();
        $this->makeReportExpense($admin, 1, 120, 'Restaurant');
        $this->makeReportExpense($admin, 3, 80, 'Restaurant');
        Expense::create([
            'company_id' => $admin->company_id,
            'expense_date' => '2026-04-10',
            'label' => 'Nuitée',
            'amount' => 60,
            'tax_amount' => 20,
            'category' => 'Hôtel',
        ]);
        Expense::create([
            'company_id' => $admin->company_id,
            'expense_date' => '2026-04-12',
            'label' => 'Divers',
            'amount' => 15,
            'tax_amount' => 20,
        ]);
        Expense::create([
            'company_id' => $admin->company_id,
            'expense_date' => '2025-06-01',
            'label' => 'Ancien restaurant',
            'amount' => 500,
            'tax_amount' => 20,
            'category' => 'Restaurant',
        ]);

        $other = $this->makeAdmin();
        $this->makeReportExpense($other, 1, 999, 'Restaurant');

        $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.expenses.categories'))
            ->assertOk()
            ->assertSee(__('messages.expense_category_totals'), false)
            ->assertSee('Restaurant', false)
            ->assertSee('Hôtel', false)
            ->assertSee(__('messages.expense_uncategorized'), false)
            ->assertSee('200.00', false)
            ->assertSee('60.00', false)
            ->assertSee('15.00', false)
            ->assertSee('275.00', false)
            ->assertDontSee('999.00', false)
            ->assertDontSee('500.00', false)
            ->assertSee(route('treasury.expenses.index'), false);
    }

    public function test_category_catalog_is_scoped_to_company(): void
    {
        $admin = $this->makeAdmin();
        $other = $this->makeAdmin();
        ExpenseCategory::rememberForCompany($other->company_id, 'Confidentiel');

        $html = $this->actingAs($admin)
            ->get(route('treasury.expenses.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('Confidentiel', $html);
    }

    private function makeReportExpense(User $user, int $month, float $amount, ?string $category): Expense
    {
        $report = ExpenseReport::firstOrCreate([
            'company_id' => $user->company_id,
            'year' => 2026,
            'month' => $month,
        ], [
            'status' => 'draft',
        ]);

        return Expense::create([
            'company_id' => $user->company_id,
            'expense_report_id' => $report->id,
            'expense_date' => sprintf('2026-%02d-15', $month),
            'label' => 'Frais '.$month,
            'amount' => $amount,
            'tax_amount' => 20,
            'category' => $category,
        ]);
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
