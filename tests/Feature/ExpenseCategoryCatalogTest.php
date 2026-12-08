<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BankStatementImport;
use App\Models\BankStatementLine;
use App\Models\Company;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\ExpenseCategoryFolder;
use App\Models\ExpenseReport;
use App\Models\Status;
use App\Models\User;
use App\Services\BankStatement\BankReconciliationService;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseCategoryCatalogTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
        $this->app->setLocale('fr');
    }

    public function test_categories_page_shows_catalog_and_create_actions(): void
    {
        $admin = $this->makeAdmin();
        ExpenseCategory::rememberForCompany($admin->company_id, 'Restaurant');

        $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.expenses.categories'))
            ->assertOk()
            ->assertSee(__('messages.total'), false)
            ->assertDontSee(__('messages.expense_category_catalog'), false)
            ->assertSee('data-catalog-grand-total', false)
            ->assertSee(__('messages.expense_category_create'), false)
            ->assertSee(__('messages.expense_category_folder_create'), false)
            ->assertSee(__('messages.amount_ht'), false)
            ->assertSee(__('messages.amount_ttc'), false)
            ->assertDontSee(__('messages.expense_category_totals'), false)
            ->assertSee('Restaurant', false)
            ->assertSee('data-category-dialog-open="category-add-dialog"', false)
            ->assertSee('var(--rune-duotone-primary, #00236f)', false);
    }

    public function test_catalog_shows_folder_and_category_totals_instead_of_a_totals_section(): void
    {
        $admin = $this->makeAdmin();
        $travel = ExpenseCategoryFolder::create([
            'company_id' => $admin->company_id,
            'name' => 'Déplacements',
            'sort_order' => 0,
        ]);
        $food = ExpenseCategoryFolder::create([
            'company_id' => $admin->company_id,
            'name' => 'Restauration',
            'sort_order' => 1,
        ]);
        ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $travel->id,
            'name' => 'Péage',
            'sort_order' => 0,
        ]);
        ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $travel->id,
            'name' => 'Transport',
            'sort_order' => 1,
        ]);
        ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $food->id,
            'name' => 'Restaurant',
            'sort_order' => 0,
        ]);
        ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Télécom',
            'sort_order' => 0,
        ]);

        $this->makeReportExpense($admin, 1, 18.40, 'Péage');
        $this->makeReportExpense($admin, 2, 24.00, 'Transport');
        $this->makeReportExpense($admin, 3, 45.00, 'Restaurant');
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
            'label' => 'Ancien péage',
            'amount' => 500,
            'tax_amount' => 20,
            'category' => 'Péage',
        ]);

        $other = $this->makeAdmin();
        $this->makeReportExpense($other, 1, 999, 'Péage');

        $html = $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.expenses.categories'))
            ->assertOk()
            ->assertDontSee(__('messages.expense_category_totals'), false)
            ->assertDontSee('id="expense-categories"', false)
            ->getContent();

        $this->assertCatalogTotal($html, 'category:Péage', 15.33, 18.40);
        $this->assertCatalogTotal($html, 'category:Transport', 20.00, 24.00);
        $this->assertCatalogTotal($html, 'folder:Déplacements', 35.33, 42.40);
        $this->assertCatalogTotal($html, 'category:Restaurant', 37.50, 45.00);
        $this->assertCatalogTotal($html, 'folder:Restauration', 37.50, 45.00);
        $this->assertCatalogTotal($html, 'category:Télécom', 0.00, 0.00);
        $this->assertCatalogTotal($html, 'category:uncategorized', 12.50, 15.00);
        $this->assertCatalogTotal($html, 'folder:unfiled', 12.50, 15.00);
        $this->assertGrandTotal($html, 102.40);
        $this->assertStringNotContainsString('999.00€', $html);
        $this->assertStringNotContainsString('500.00€', $html);
    }

    public function test_bank_category_match_increases_category_and_folder_totals(): void
    {
        $admin = $this->makeAdmin();
        $travel = ExpenseCategoryFolder::create([
            'company_id' => $admin->company_id,
            'name' => 'Déplacements',
            'sort_order' => 0,
        ]);
        ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $travel->id,
            'name' => 'Transport',
            'sort_order' => 0,
        ]);
        $fuel = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $travel->id,
            'name' => 'Carburant',
            'sort_order' => 1,
        ]);
        $this->makeReportExpense($admin, 4, 24.00, 'Transport');

        $before = $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.expenses.categories'))
            ->assertOk()
            ->getContent();

        $this->assertCatalogTotal($before, 'category:Carburant', 0.00, 0.00);
        $this->assertCatalogTotal($before, 'folder:Déplacements', 20.00, 24.00);
        $this->assertGrandTotal($before, 24.00);

        $import = $this->makeImport($admin);
        $line = $this->makeDebitLine($import, $admin, 64.80);

        $this->actingAs($admin)
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match', [$import, $line]), [
                'match_ref' => 'expense_category:'.$fuel->id,
            ])
            ->assertRedirect();

        $after = $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.expenses.categories'))
            ->assertOk()
            ->getContent();

        $this->assertCatalogTotal($after, 'category:Carburant', 54.00, 64.80);
        $this->assertCatalogTotal($after, 'category:Transport', 20.00, 24.00);
        $this->assertCatalogTotal($after, 'folder:Déplacements', 74.00, 88.80);
        $this->assertGrandTotal($after, 88.80);
    }

    public function test_bank_category_match_does_not_double_count_an_existing_expense(): void
    {
        $admin = $this->makeAdmin();
        $travel = ExpenseCategoryFolder::create([
            'company_id' => $admin->company_id,
            'name' => 'Déplacements',
            'sort_order' => 0,
        ]);
        $toll = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $travel->id,
            'name' => 'Péage',
            'sort_order' => 0,
        ]);
        $this->makeReportExpense($admin, 4, 18.40, 'Péage');

        $import = $this->makeImport($admin);
        $line = $this->makeDebitLine($import, $admin, 18.40);

        $this->actingAs($admin)
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match', [$import, $line]), [
                'match_ref' => 'expense_category:'.$toll->id,
            ])
            ->assertRedirect();

        $html = $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.expenses.categories'))
            ->assertOk()
            ->getContent();

        $this->assertCatalogTotal($html, 'category:Péage', 15.33, 18.40);
        $this->assertCatalogTotal($html, 'folder:Déplacements', 15.33, 18.40);
        $this->assertGrandTotal($html, 18.40);
    }

    public function test_creating_a_category_scopes_it_to_the_company_and_feeds_the_datalist(): void
    {
        $admin = $this->makeAdmin();
        $other = $this->makeAdmin();

        $this->actingAs($admin)
            ->post(route('treasury.expenses.categories.store'), [
                'name' => 'Péage',
            ])
            ->assertRedirect(route('treasury.expenses.categories'));

        $this->assertDatabaseHas('expense_categories', [
            'company_id' => $admin->company_id,
            'name' => 'Péage',
            'folder_id' => null,
        ]);
        $this->assertDatabaseMissing('expense_categories', [
            'company_id' => $other->company_id,
            'name' => 'Péage',
        ]);

        $html = $this->actingAs($admin)
            ->get(route('treasury.expenses.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<option value="Péage"></option>', $html);
    }

    public function test_duplicate_category_name_is_rejected_case_insensitively(): void
    {
        $admin = $this->makeAdmin();
        ExpenseCategory::rememberForCompany($admin->company_id, 'Restaurant');

        $this->actingAs($admin)
            ->from(route('treasury.expenses.categories'))
            ->post(route('treasury.expenses.categories.store'), [
                'name' => 'restaurant',
                'category_form' => 'create',
            ])
            ->assertRedirect(route('treasury.expenses.categories'))
            ->assertSessionHasErrors('name');

        $this->assertEquals(1, ExpenseCategory::where('company_id', $admin->company_id)->count());
    }

    public function test_renaming_a_category_updates_expense_lines(): void
    {
        $admin = $this->makeAdmin();
        $category = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Restaurant',
            'sort_order' => 0,
        ]);
        $this->makeReportExpense($admin, 1, 40, 'Restaurant');

        $this->actingAs($admin)
            ->put(route('treasury.expenses.categories.update', $category), [
                'name' => 'Restauration',
            ])
            ->assertRedirect(route('treasury.expenses.categories'));

        $this->assertSame('Restauration', $category->fresh()->name);
        $this->assertSame('Restauration', Expense::where('company_id', $admin->company_id)->value('category'));
    }

    public function test_deleting_a_category_keeps_expense_names_and_blocks_matched_ones(): void
    {
        $admin = $this->makeAdmin();
        $unused = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Divers',
            'sort_order' => 0,
        ]);
        $matched = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Transport',
            'sort_order' => 1,
        ]);
        $this->makeReportExpense($admin, 1, 20, 'Divers');

        $this->actingAs($admin)
            ->delete(route('treasury.expenses.categories.destroy', $unused))
            ->assertRedirect(route('treasury.expenses.categories'));

        $this->assertDatabaseMissing('expense_categories', ['id' => $unused->id]);
        $this->assertSame('Divers', Expense::where('company_id', $admin->company_id)->value('category'));

        $this->makeBankMatch($admin, $matched);

        $this->actingAs($admin)
            ->delete(route('treasury.expenses.categories.destroy', $matched))
            ->assertRedirect(route('treasury.expenses.categories'))
            ->assertSessionHas('danger');

        $this->assertDatabaseHas('expense_categories', ['id' => $matched->id]);
    }

    public function test_folders_hold_categories_and_deleting_a_folder_unfiles_them(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post(route('treasury.expenses.category-folders.store'), [
                'name' => 'Déplacements',
            ])
            ->assertRedirect(route('treasury.expenses.categories'));

        $folder = ExpenseCategoryFolder::where('company_id', $admin->company_id)->first();
        $this->assertNotNull($folder);

        $this->actingAs($admin)
            ->post(route('treasury.expenses.categories.store'), [
                'name' => 'Péage',
                'folder_id' => $folder->id,
            ])
            ->assertRedirect(route('treasury.expenses.categories'));

        $category = ExpenseCategory::where('name', 'Péage')->first();
        $this->assertSame($folder->id, $category->folder_id);

        $this->actingAs($admin)
            ->put(route('treasury.expenses.category-folders.update', $folder), [
                'name' => 'Transport',
            ])
            ->assertRedirect(route('treasury.expenses.categories'));

        $this->actingAs($admin)
            ->delete(route('treasury.expenses.category-folders.destroy', $folder))
            ->assertRedirect(route('treasury.expenses.categories'));

        $this->assertDatabaseMissing('expense_category_folders', ['id' => $folder->id]);
        $this->assertNull($category->fresh()->folder_id);
    }

    public function test_sorting_categories_and_folders_is_company_scoped(): void
    {
        $admin = $this->makeAdmin();
        $other = $this->makeAdmin();

        $first = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Alpha',
            'sort_order' => 0,
        ]);
        $second = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Beta',
            'sort_order' => 1,
        ]);
        $foreign = ExpenseCategory::create([
            'company_id' => $other->company_id,
            'name' => 'Alpha',
            'sort_order' => 0,
        ]);

        $this->actingAs($admin)
            ->post(route('treasury.expenses.categories.move', $second), [
                'direction' => 'up',
            ])
            ->assertRedirect(route('treasury.expenses.categories'));

        $this->assertSame(0, (int) $second->fresh()->sort_order);
        $this->assertSame(1, (int) $first->fresh()->sort_order);
        $this->assertSame(0, (int) $foreign->fresh()->sort_order);

        $this->actingAs($admin)
            ->put(route('treasury.expenses.categories.update', $foreign), [
                'name' => 'Intrus',
            ])
            ->assertForbidden();

        $folderA = ExpenseCategoryFolder::create([
            'company_id' => $admin->company_id,
            'name' => 'A',
            'sort_order' => 0,
        ]);
        $folderB = ExpenseCategoryFolder::create([
            'company_id' => $admin->company_id,
            'name' => 'B',
            'sort_order' => 1,
        ]);

        $this->actingAs($admin)
            ->post(route('treasury.expenses.category-folders.move', $folderB), [
                'direction' => 'up',
            ])
            ->assertRedirect(route('treasury.expenses.categories'));

        $this->assertSame(0, (int) $folderB->fresh()->sort_order);
        $this->assertSame(1, (int) $folderA->fresh()->sort_order);
    }

    public function test_matching_dropdown_keeps_the_same_catalog_and_follows_sort_order(): void
    {
        $admin = $this->makeAdmin();
        $travel = ExpenseCategoryFolder::create([
            'company_id' => $admin->company_id,
            'name' => 'Déplacements',
            'sort_order' => 0,
        ]);
        $food = ExpenseCategoryFolder::create([
            'company_id' => $admin->company_id,
            'name' => 'Restauration',
            'sort_order' => 1,
        ]);
        $transport = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $travel->id,
            'name' => 'Transport',
            'sort_order' => 0,
        ]);
        $restaurant = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $food->id,
            'name' => 'Restaurant',
            'sort_order' => 0,
        ]);
        $unused = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Télécom',
            'sort_order' => 0,
        ]);

        $this->makeReportExpense($admin, 4, 42.5, 'Transport');
        $this->makeReportExpense($admin, 4, 107.5, 'Restaurant');

        $import = $this->makeImport($admin);
        $this->makeDebitLine($import, $admin);

        $html = $this->actingAs($admin)
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('expense_category:'.$transport->id, $html);
        $this->assertStringContainsString('expense_category:'.$restaurant->id, $html);
        $this->assertStringContainsString('expense_category:'.$unused->id, $html);
        $this->assertLessThan(
            strpos($html, 'expense_category:'.$restaurant->id),
            strpos($html, 'expense_category:'.$transport->id)
        );
        $this->assertLessThan(
            strpos($html, 'expense_category:'.$unused->id),
            strpos($html, 'expense_category:'.$restaurant->id)
        );

        $this->actingAs($admin)
            ->post(route('treasury.expenses.category-folders.move', $food), [
                'direction' => 'up',
            ])
            ->assertRedirect(route('treasury.expenses.categories'));

        $htmlAfter = $this->actingAs($admin)
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $this->assertLessThan(
            strpos($htmlAfter, 'expense_category:'.$transport->id),
            strpos($htmlAfter, 'expense_category:'.$restaurant->id)
        );

        $candidates = app(BankReconciliationService::class)
            ->matchCandidates(
                BankStatementLine::where('bank_statement_import_id', $import->id)->first(),
                $admin->company_id
            );

        $this->assertSame(
            ['Restaurant', 'Transport', 'Télécom'],
            $candidates['expense_categories']->pluck('name')->all()
        );

        $createHtml = $this->actingAs($admin)
            ->get(route('treasury.expenses.create'))
            ->assertOk()
            ->getContent();

        $this->assertLessThan(
            strpos($createHtml, '<option value="Transport"></option>'),
            strpos($createHtml, '<option value="Restaurant"></option>')
        );
    }

    public function test_other_company_cannot_mutate_catalog(): void
    {
        $admin = $this->makeAdmin();
        $other = $this->makeAdmin();
        ExpenseCategory::rememberForCompany($admin->company_id, 'Confidentiel');
        $category = ExpenseCategory::where('company_id', $admin->company_id)->first();
        $folder = ExpenseCategoryFolder::create([
            'company_id' => $admin->company_id,
            'name' => 'Secret',
            'sort_order' => 0,
        ]);

        $this->actingAs($other)
            ->put(route('treasury.expenses.categories.update', $category), ['name' => 'Volé'])
            ->assertForbidden();

        $this->actingAs($other)
            ->delete(route('treasury.expenses.categories.destroy', $category))
            ->assertForbidden();

        $this->actingAs($other)
            ->post(route('treasury.expenses.categories.move', $category), ['direction' => 'up'])
            ->assertForbidden();

        $this->actingAs($other)
            ->put(route('treasury.expenses.category-folders.update', $folder), ['name' => 'Volé'])
            ->assertForbidden();

        $this->actingAs($other)
            ->delete(route('treasury.expenses.category-folders.destroy', $folder))
            ->assertForbidden();
    }

    private function assertCatalogTotal(string $html, string $key, float $ht, float $ttc): void
    {
        $pattern = '/data-catalog-totals="'.preg_quote($key, '/').'"[^>]*>.*?'.preg_quote(number_format($ht, 2).'€', '/').'.*?'.preg_quote(number_format($ttc, 2).'€', '/').'/s';

        $this->assertSame(1, preg_match($pattern, $html), "Missing totals for {$key} ({$ht} HT / {$ttc} TTC).");
    }

    private function assertGrandTotal(string $html, float $ttc): void
    {
        $amount = preg_quote(number_format($ttc, 2).'€', '/');
        $label = preg_quote(__('messages.total'), '/');
        $pattern = '/data-catalog-grand-total[^>]*>\s*<h3>\s*'.$label.'\s*<strong[^>]*>'.$amount.'<\/strong>/s';

        $this->assertSame(1, preg_match($pattern, $html), "Missing header Total {$ttc}.");
        $this->assertStringNotContainsString(__('messages.expense_category_catalog'), $html);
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

    private function makeBankMatch(User $admin, ExpenseCategory $category): void
    {
        $import = $this->makeImport($admin);
        $line = $this->makeDebitLine($import, $admin);

        BankReconciliation::create([
            'bank_statement_line_id' => $line->id,
            'company_id' => $admin->company_id,
            'reconcilable_type' => ExpenseCategory::class,
            'reconcilable_id' => $category->id,
            'matched_amount' => 18.40,
        ]);
    }

    private function makeImport(User $admin): BankStatementImport
    {
        $bank = Bank::create([
            'company_id' => $admin->company_id,
            'name' => 'Banque test',
        ]);
        $account = BankAccount::create([
            'bank_id' => $bank->id,
            'company_id' => $admin->company_id,
            'account_number' => '000'.$admin->company_id,
            'label' => 'Compte',
            'active' => true,
        ]);

        return BankStatementImport::create([
            'company_id' => $admin->company_id,
            'bank_account_id' => $account->id,
            'user_id' => $admin->id,
            'file_name' => 'releve.xlsx',
            'account_number' => $account->account_number,
            'period_start' => '2026-04-01',
            'period_end' => '2026-04-30',
            'lines_count' => 0,
        ]);
    }

    private function makeDebitLine(BankStatementImport $import, User $admin, float $amount = 150): BankStatementLine
    {
        $line = BankStatementLine::create([
            'bank_statement_import_id' => $import->id,
            'bank_account_id' => $import->bank_account_id,
            'company_id' => $admin->company_id,
            'operation_date' => '2026-04-15',
            'label' => 'CB DIVERSES',
            'debit' => $amount,
            'credit' => 0,
            'amount' => -1 * $amount,
            'line_hash' => hash('sha256', 'cb-'.$import->id.'-'.$amount),
            'row_index' => 1,
        ]);
        $import->increment('lines_count');

        return $line;
    }
}
