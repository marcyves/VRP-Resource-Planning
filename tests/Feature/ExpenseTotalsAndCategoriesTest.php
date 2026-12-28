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

    public function test_expenses_page_shows_annual_expense_report_total_in_year_header(): void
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

        $html = $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.expenses.index'))
            ->assertOk()
            ->assertSee(__('messages.expense_report_annual_total'), false)
            ->assertSee('200,00 €', false)
            ->assertSee('data-expense-header', false)
            ->assertSee('data-expense-report-annual-total', false)
            ->assertSee('name="current_year"', false)
            ->assertDontSee('kpi-grid', false)
            ->assertDontSee('treasury-expense-kpis', false)
            ->assertDontSee(__('messages.amount_ht'), false)
            ->assertDontSee(route('treasury.categories'), false)
            ->assertDontSee(__('messages.expense_categories'), false)
            ->assertDontSee('999.00€', false)
            ->getContent();

        $header = $this->expenseHeaderMarkup($html);
        $this->assertStringContainsString('name="current_year"', $header);
        $this->assertStringContainsString(__('messages.expense_report_annual_total'), $header);
        $this->assertStringContainsString('200,00 €', $header);
        $this->assertStringContainsString('data-expense-report-annual-total', $header);
        $this->assertStringContainsString('var(--rune-duotone-primary, #00236f)', $header);
        $this->assertStringNotContainsString('40.00€', $header);
        $this->assertStringNotContainsString(__('messages.amount_ht'), $header);
        $this->assertStringNotContainsString('kpi-grid', $html);
    }

    public function test_expense_report_header_total_follows_selected_year(): void
    {
        $admin = $this->makeAdmin();
        $this->makeReportExpense($admin, 1, 120, 'Restaurant', 2026);
        $this->makeReportExpense($admin, 3, 80, 'Restaurant', 2026);
        $this->makeReportExpense($admin, 2, 50, 'Restaurant', 2025);
        Expense::create([
            'company_id' => $admin->company_id,
            'expense_date' => '2026-04-10',
            'label' => 'Hors note',
            'amount' => 40,
            'tax_amount' => 20,
            'category' => 'Hôtel',
        ]);

        $header2026 = $this->expenseHeaderMarkup(
            $this->actingAs($admin)
                ->withSession(['current_year' => 2026])
                ->get(route('treasury.expenses.index'))
                ->assertOk()
                ->getContent()
        );
        $this->assertStringContainsString('200,00 €', $header2026);
        $this->assertStringNotContainsString('50.00€', $header2026);
        $this->assertStringNotContainsString('250.00€', $header2026);
        $this->assertStringNotContainsString('240.00€', $header2026);

        $header2025 = $this->expenseHeaderMarkup(
            $this->actingAs($admin)
                ->withSession(['current_year' => 2025])
                ->get(route('treasury.expenses.index'))
                ->assertOk()
                ->getContent()
        );
        $this->assertStringContainsString('50,00 €', $header2025);
        $this->assertStringNotContainsString('200.00€', $header2025);
        $this->assertStringNotContainsString('120.00€', $header2025);
        $this->assertStringNotContainsString('80.00€', $header2025);

        $headerAll = $this->expenseHeaderMarkup(
            $this->actingAs($admin)
                ->withSession(['current_year' => 'all'])
                ->get(route('treasury.expenses.index'))
                ->assertOk()
                ->getContent()
        );
        $this->assertStringContainsString('250,00 €', $headerAll);
        $this->assertStringNotContainsString('240.00€', $headerAll);
        $this->assertStringNotContainsString('290.00€', $headerAll);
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
        ExpenseCategory::rememberForCompany($admin->company_id, 'Restaurant');
        ExpenseCategory::rememberForCompany($admin->company_id, 'Hôtel');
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
            ->get(route('treasury.categories'))
            ->assertOk()
            ->assertSee(__('messages.total'), false)
            ->assertDontSee(__('messages.expense_category_catalog'), false)
            ->assertSee('data-catalog-grand-total', false)
            ->assertDontSee(__('messages.expense_category_totals'), false)
            ->assertSee('data-catalog-totals="category:Restaurant"', false)
            ->assertSee('data-catalog-totals="category:Hôtel"', false)
            ->assertDontSee('data-catalog-totals="category:uncategorized"', false)
            ->assertSee('Restaurant', false)
            ->assertSee('Hôtel', false)
            ->assertDontSee('200.00', false)
            ->assertDontSee('60.00', false)
            ->assertDontSee('15.00', false)
            ->assertDontSee('275.00', false)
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

    public function test_standalone_create_form_uses_company_category_datalist(): void
    {
        $admin = $this->makeAdmin();
        ExpenseCategory::rememberForCompany($admin->company_id, 'Restaurant');
        $this->makeReportExpense($admin, 1, 50, 'Restaurant');

        $html = $this->actingAs($admin)
            ->get(route('treasury.expenses.create', ['standalone' => 1]))
            ->assertOk()
            ->assertSee(__('messages.expense_create_standalone'), false)
            ->assertSee('name="category"', false)
            ->assertSee('list="expense-categories"', false)
            ->getContent();

        $this->assertStringContainsString('<option value="Restaurant"></option>', $html);
        $this->assertIncludeInReportCheckboxIsUnchecked($html);
    }

    public function test_saving_standalone_expense_persists_category_for_later_reuse(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post(route('treasury.expenses.store'), $this->storePayload([
                'include_in_expense_report' => 0,
                'category' => 'Abonnement',
            ]))
            ->assertRedirect(route('treasury.expenses.index'));

        $expense = Expense::query()->first();
        $this->assertNotNull($expense);
        $this->assertNull($expense->expense_report_id);
        $this->assertSame('Abonnement', $expense->category);
        $this->assertDatabaseHas('expense_categories', [
            'company_id' => $admin->company_id,
            'name' => 'Abonnement',
        ]);

        $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.expenses.index'))
            ->assertOk()
            ->assertSee(__('messages.standalone_expenses'), false)
            ->assertSee(__('messages.expense_create_standalone'), false)
            ->assertSee(route('treasury.expenses.create', ['standalone' => 1]), false)
            ->assertSee('Abonnement', false);

        $html = $this->actingAs($admin)
            ->get(route('treasury.expenses.create', ['standalone' => 1]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<option value="Abonnement"></option>', $html);
    }

    public function test_standalone_expense_reuses_catalog_spelling_and_allows_a_new_name(): void
    {
        $admin = $this->makeAdmin();
        ExpenseCategory::rememberForCompany($admin->company_id, 'Restaurant');

        $this->actingAs($admin)
            ->post(route('treasury.expenses.store'), $this->storePayload([
                'include_in_expense_report' => 0,
                'label' => 'Déjeuner hors note',
                'category' => 'restaurant',
            ]))
            ->assertRedirect();

        $this->actingAs($admin)
            ->post(route('treasury.expenses.store'), $this->storePayload([
                'include_in_expense_report' => 0,
                'expense_date' => '2026-05-02',
                'label' => 'Logiciel',
                'amount' => 29,
                'category' => 'Outils',
            ]))
            ->assertRedirect();

        $this->assertSame('Restaurant', Expense::where('label', 'Déjeuner hors note')->value('category'));
        $this->assertNull(Expense::where('label', 'Déjeuner hors note')->value('expense_report_id'));
        $this->assertEquals(1, ExpenseCategory::where('company_id', $admin->company_id)->where('name', 'Restaurant')->count());
        $this->assertDatabaseHas('expense_categories', [
            'company_id' => $admin->company_id,
            'name' => 'Outils',
        ]);
        $this->assertEquals(2, ExpenseCategory::where('company_id', $admin->company_id)->count());
    }

    public function test_editing_standalone_expense_keeps_it_standalone_and_updates_category(): void
    {
        $admin = $this->makeAdmin();
        $expense = Expense::create([
            'company_id' => $admin->company_id,
            'expense_date' => '2026-04-15',
            'label' => 'Hors note',
            'amount' => 40,
            'tax_amount' => 20,
            'category' => 'Divers',
        ]);
        ExpenseCategory::rememberForCompany($admin->company_id, 'Divers');
        ExpenseCategory::rememberForCompany($admin->company_id, 'Télécom');

        $html = $this->actingAs($admin)
            ->get(route('treasury.expenses.edit', $expense))
            ->assertOk()
            ->assertSee(__('messages.expense_edit'), false)
            ->assertSee('name="category"', false)
            ->getContent();

        $this->assertStringContainsString('<option value="Divers"></option>', $html);
        $this->assertStringContainsString('<option value="Télécom"></option>', $html);
        $this->assertIncludeInReportCheckboxIsUnchecked($html);

        $this->actingAs($admin)
            ->put(route('treasury.expenses.update', $expense), $this->storePayload([
                'include_in_expense_report' => 0,
                'label' => 'Forfait mobile',
                'amount' => 40,
                'category' => 'telecom',
            ]))
            ->assertRedirect(route('treasury.expenses.index'));

        $fresh = $expense->fresh();
        $this->assertNull($fresh->expense_report_id);
        $this->assertSame('Forfait mobile', $fresh->label);
        $this->assertSame('Télécom', $fresh->category);
        $this->assertEquals(1, ExpenseCategory::where('company_id', $admin->company_id)->where('name', 'Télécom')->count());
    }

    private function makeReportExpense(User $user, int $month, float $amount, ?string $category, int $year = 2026): Expense
    {
        $report = ExpenseReport::firstOrCreate([
            'company_id' => $user->company_id,
            'year' => $year,
            'month' => $month,
        ], [
            'status' => 'draft',
        ]);

        return Expense::create([
            'company_id' => $user->company_id,
            'expense_report_id' => $report->id,
            'expense_date' => sprintf('%d-%02d-15', $year, $month),
            'label' => 'Frais '.$month,
            'amount' => $amount,
            'tax_amount' => 20,
            'category' => $category,
        ]);
    }

    private function expenseHeaderMarkup(string $html): string
    {
        $this->assertTrue(
            (bool) preg_match('/<section[^>]*data-expense-header[\s\S]*?<\/section>/', $html, $matches),
            'Le total NDF doit vivre dans l’en-tête qui contient le sélecteur d’année.'
        );

        return $matches[0];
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

    private function assertIncludeInReportCheckboxIsUnchecked(string $html): void
    {
        $this->assertSame(1, preg_match(
            '/<input[^>]*name="include_in_expense_report"[^>]*value="1"[^>]*>/',
            $html,
            $match
        ));
        $this->assertStringNotContainsString('checked', $match[0]);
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
