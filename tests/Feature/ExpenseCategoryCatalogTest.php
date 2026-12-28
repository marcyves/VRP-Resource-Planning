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
use App\Models\Invoice;
use App\Models\School;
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
            ->get(route('treasury.categories'))
            ->assertOk()
            ->assertSee(__('messages.total'), false)
            ->assertSee(__('messages.expense_category_total_debit'), false)
            ->assertSee(__('messages.expense_category_total_credit'), false)
            ->assertSee(__('messages.expense_category_total_treasury_hint'), false)
            ->assertDontSee(__('messages.expense_category_catalog'), false)
            ->assertSee('data-catalog-grand-total', false)
            ->assertSee('data-catalog-total="debit"', false)
            ->assertSee('data-catalog-total="credit"', false)
            ->assertSee('data-catalog-total="treasury"', false)
            ->assertSee(__('messages.expense_category_create'), false)
            ->assertSee(__('messages.expense_category_folder_create'), false)
            ->assertDontSee(__('messages.amount_ht'), false)
            ->assertSee(__('messages.amount_ttc'), false)
            ->assertSee(__('messages.expense_category_view_list'), false)
            ->assertSee(__('messages.expense_category_view_year'), false)
            ->assertSee('Annuel', false)
            ->assertSee('data-category-view="year"', false)
            ->assertSee('category-toolbar-box', false)
            ->assertDontSee(__('messages.expense_create'), false)
            ->assertDontSee(route('treasury.expenses.create'), false)
            ->assertDontSee(__('messages.expense_category_totals'), false)
            ->assertSee('Restaurant', false)
            ->assertDontSee('data-category-kind="debit"', false)
            ->assertDontSee('category-kind--debit', false)
            ->assertDontSee('>'.__('messages.debit').'<', false)
            ->assertSee(__('messages.expense_category_is_credit'), false)
            ->assertSee('data-category-dialog-open="category-add-dialog"', false)
            ->assertSee('var(--rune-duotone-primary, #00236f)', false);
    }

    public function test_categories_live_under_invoices_tabs_not_expenses(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->get('/treasury/expenses/categories')
            ->assertRedirect(route('treasury.categories'));

        $categoryHtml = $this->actingAs($admin)
            ->get(route('treasury.categories'))
            ->assertOk()
            ->getContent();

        $this->assertModuleTabOrder($categoryHtml);
        $this->assertSidebarHighlightsInvoices($categoryHtml);

        $invoiceHtml = $this->actingAs($admin)
            ->get(route('treasury.invoices.index'))
            ->assertOk()
            ->assertSee(route('treasury.categories'), false)
            ->assertSee(__('messages.expense_categories'), false)
            ->getContent();
        $this->assertModuleTabOrder($invoiceHtml);

        $summaryHtml = $this->actingAs($admin)
            ->get(route('treasury.index'))
            ->assertOk()
            ->assertSee(route('treasury.categories'), false)
            ->getContent();
        $this->assertModuleTabOrder($summaryHtml);

        $expenseHtml = $this->actingAs($admin)
            ->get(route('treasury.expenses.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString('class="module-tabs"', $expenseHtml);
        $this->assertStringNotContainsString(route('treasury.categories'), $expenseHtml);
        $this->assertDoesNotMatchRegularExpression(
            '/<nav class="module-tabs"[^>]*>.*?'.preg_quote(__('messages.expense_categories'), '/').'/s',
            $expenseHtml
        );
    }

    public function test_catalog_and_year_list_debit_before_credit_and_show_invoice_totals(): void
    {
        $admin = $this->makeAdmin();
        $folder = ExpenseCategoryFolder::create([
            'company_id' => $admin->company_id,
            'name' => 'Banque',
            'sort_order' => 0,
        ]);
        ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $folder->id,
            'name' => 'Virements clients',
            'is_credit' => true,
            'sort_order' => 0,
        ]);
        $toll = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $folder->id,
            'name' => 'Péage',
            'sort_order' => 1,
        ]);
        $this->makeReportExpense($admin, 4, 18.40, 'Péage');
        $this->makeBankMatch($admin, $toll);

        $school = School::query()->create([
            'name' => 'Client Factures',
            'code' => 'CFA',
            'company_id' => $admin->company_id,
        ]);
        Invoice::create([
            'id' => 'CAT001',
            'description' => 'Presta mars',
            'bill_date' => '2026-03-10',
            'amount' => 120,
            'company_id' => $admin->company_id,
            'school_id' => $school->id,
        ]);
        Invoice::create([
            'id' => 'CAT002',
            'description' => 'Presta juin',
            'bill_date' => '2026-06-02',
            'amount' => 240,
            'company_id' => $admin->company_id,
            'school_id' => $school->id,
        ]);
        Invoice::create([
            'id' => 'CAT003',
            'description' => 'Ancienne',
            'bill_date' => '2025-03-01',
            'amount' => 999,
            'company_id' => $admin->company_id,
            'school_id' => $school->id,
        ]);

        $other = $this->makeAdmin();
        $foreignSchool = School::query()->create([
            'name' => 'Autre',
            'code' => 'AUT',
            'company_id' => $other->company_id,
        ]);
        Invoice::create([
            'id' => 'OTH001',
            'description' => 'Étranger',
            'bill_date' => '2026-03-15',
            'amount' => 480,
            'company_id' => $other->company_id,
            'school_id' => $foreignSchool->id,
        ]);

        $html = $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.categories'))
            ->assertOk()
            ->assertSee('data-category-kind-block="debit"', false)
            ->assertSee('data-category-kind-block="credit"', false)
            ->assertSee('data-year-kind="invoices"', false)
            ->assertSee('data-year-row="invoices"', false)
            ->getContent();

        $debitBlock = $this->catalogKindBlock($html, 'debit');
        $creditBlock = $this->catalogKindBlock($html, 'credit');
        $this->assertStringContainsString('data-category-toggle="category:Péage"', $debitBlock);
        $this->assertStringNotContainsString('data-category-toggle="category:Virements clients"', $debitBlock);
        $this->assertStringContainsString('data-category-toggle="category:Virements clients"', $creditBlock);
        $this->assertStringNotContainsString('data-category-toggle="category:Péage"', $creditBlock);
        $this->assertSame(2, substr_count($html, 'data-catalog-folder="'.$folder->id.'"'));

        $catalogPeage = strpos($html, 'data-category-toggle="category:Péage"');
        $catalogCredit = strpos($html, 'data-category-toggle="category:Virements clients"');
        $this->assertNotFalse($catalogPeage);
        $this->assertNotFalse($catalogCredit);
        $this->assertTrue($catalogPeage < $catalogCredit, 'Debit catalog rows must come before credit.');
        $this->assertTrue($catalogPeage < strpos($html, 'data-category-kind-block="credit"'));

        $yearPeage = strpos($html, 'data-year-row="category:Péage"');
        $yearCredit = strpos($html, 'data-year-row="category:Virements clients"');
        $yearInvoices = strpos($html, 'data-year-row="invoices"');
        $this->assertNotFalse($yearPeage);
        $this->assertNotFalse($yearCredit);
        $this->assertNotFalse($yearInvoices);
        $this->assertTrue($yearPeage < $yearCredit && $yearCredit < $yearInvoices);

        $this->assertYearCell($html, 'category:Péage', 4, 18.40);
        $this->assertYearCell($html, 'invoices', 3, 120.00);
        $this->assertYearCell($html, 'invoices', 6, 240.00);
        $this->assertYearCell($html, 'invoices', 4, 0.00);
        $this->assertYearMonthTotal($html, 'debit', 4, 18.40);
        $this->assertYearMonthTotal($html, 'credit', 3, 120.00);
        $this->assertYearMonthTotal($html, 'credit', 4, 0.00);
        $this->assertYearMonthTotal($html, 'credit', 6, 240.00);
        $this->assertYearMonthTotal($html, 'treasury', 3, 120.00);
        $this->assertYearMonthTotal($html, 'treasury', 4, -18.40);
        $this->assertYearMonthTotal($html, 'treasury', 6, 240.00);
        $this->assertYearMonthTotal($html, 'debit', 3, 0.00);
        $this->assertYearGrandTotal($html, 'debit', 18.40);
        $this->assertYearGrandTotal($html, 'credit', 360.00);
        $this->assertYearGrandTotal($html, 'treasury', 341.60);
        $this->assertGrandTotal($html, 18.40, 360.00, 341.60);
        $this->assertSame(1, preg_match(
            '/data-year-row-total="invoices"[^>]*>\s*'.preg_quote('360,00 €', '/').'/',
            $html
        ));
        $this->assertStringNotContainsString('999.00€', $html);
        $this->assertStringNotContainsString('480.00€', $html);
        $this->assertSame(1, preg_match(
            '/data-year-kind="invoices"[^>]*>\s*<th scope="row">\s*'.preg_quote(__('messages.invoices'), '/').'/',
            $html
        ));
        $this->assertSame(0, preg_match(
            '/data-year-kind="invoices".*?data-category-kind="credit"/s',
            $html
        ));
        $yearInvoicesPos = strpos($html, 'data-year-row="invoices"');
        $yearTotalsGap = strpos($html, 'data-year-kind-break="totals"');
        $yearCreditTotal = strpos($html, 'data-year-kind-totals="credit"');
        $this->assertNotFalse($yearInvoicesPos);
        $this->assertNotFalse($yearTotalsGap);
        $this->assertTrue($yearCredit < $yearInvoicesPos, 'Factures must sit directly under credit rows.');
        $this->assertTrue($yearInvoicesPos < $yearTotalsGap && $yearTotalsGap < $yearCreditTotal);
        $this->assertStringNotContainsString('data-year-kind-break="invoices"', $html);
    }

    public function test_catalog_and_year_split_mixed_folders_and_show_treasury_remainder(): void
    {
        $admin = $this->makeAdmin();
        $travel = ExpenseCategoryFolder::create([
            'company_id' => $admin->company_id,
            'name' => 'Déplacements',
            'sort_order' => 0,
        ]);
        $bank = ExpenseCategoryFolder::create([
            'company_id' => $admin->company_id,
            'name' => 'Banque',
            'sort_order' => 1,
        ]);
        $incoming = ExpenseCategoryFolder::create([
            'company_id' => $admin->company_id,
            'name' => 'Encaissements',
            'sort_order' => 2,
        ]);
        $toll = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $travel->id,
            'name' => 'Péage',
            'sort_order' => 0,
        ]);
        $fees = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $bank->id,
            'name' => 'Frais bancaires',
            'sort_order' => 0,
        ]);
        $transfers = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $bank->id,
            'name' => 'Virements clients',
            'is_credit' => true,
            'sort_order' => 1,
        ]);
        $subsidies = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $incoming->id,
            'name' => 'Subventions',
            'is_credit' => true,
            'sort_order' => 0,
        ]);
        ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Télécom',
            'sort_order' => 0,
        ]);
        $refunds = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Remboursements',
            'is_credit' => true,
            'sort_order' => 1,
        ]);

        $this->makeReportExpense($admin, 4, 18.40, 'Péage');
        $this->makeReportExpense($admin, 4, 12.00, 'Frais bancaires');

        $import = $this->makeImport($admin);
        $tollLine = $this->makeDebitLine($import, $admin, 18.40);
        $feesLine = BankStatementLine::create([
            'bank_statement_import_id' => $import->id,
            'bank_account_id' => $import->bank_account_id,
            'company_id' => $admin->company_id,
            'operation_date' => '2026-04-15',
            'label' => 'CB FRAIS',
            'debit' => 12,
            'credit' => 0,
            'amount' => -12,
            'line_hash' => hash('sha256', 'frais-'.$import->id),
            'row_index' => 5,
        ]);
        $import->increment('lines_count');
        $transferLine = $this->makeCreditLine($import, $admin, 480);
        $subsidyLine = BankStatementLine::create([
            'bank_statement_import_id' => $import->id,
            'bank_account_id' => $import->bank_account_id,
            'company_id' => $admin->company_id,
            'operation_date' => '2026-06-08',
            'label' => 'VIR SUBVENTION',
            'debit' => 0,
            'credit' => 200,
            'amount' => 200,
            'line_hash' => hash('sha256', 'sub-'.$import->id),
            'row_index' => 3,
        ]);
        $refundLine = BankStatementLine::create([
            'bank_statement_import_id' => $import->id,
            'bank_account_id' => $import->bank_account_id,
            'company_id' => $admin->company_id,
            'operation_date' => '2026-04-22',
            'label' => 'VIR REMBOURSEMENT',
            'debit' => 0,
            'credit' => 50,
            'amount' => 50,
            'line_hash' => hash('sha256', 'remb-'.$import->id),
            'row_index' => 4,
        ]);
        $import->increment('lines_count', 2);

        foreach ([
            [$tollLine, $toll],
            [$feesLine, $fees],
            [$transferLine, $transfers],
            [$subsidyLine, $subsidies],
            [$refundLine, $refunds],
        ] as [$line, $category]) {
            $this->actingAs($admin)
                ->from(route('treasury.bank.imports.show', $import))
                ->post(route('treasury.bank.imports.match', [$import, $line]), [
                    'match_ref' => 'expense_category:'.$category->id,
                ])
                ->assertRedirect();
        }

        $html = $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.categories'))
            ->assertOk()
            ->assertSee(__('messages.expense_category_block_debit'), false)
            ->assertSee(__('messages.expense_category_block_credit'), false)
            ->getContent();

        $debitBlock = $this->catalogKindBlock($html, 'debit');
        $creditBlock = $this->catalogKindBlock($html, 'credit');

        $this->assertTrue(
            strpos($debitBlock, 'Déplacements') < strpos($debitBlock, 'data-catalog-folder="'.$bank->id.'"')
        );
        $this->assertStringContainsString('data-category-toggle="category:Péage"', $debitBlock);
        $this->assertStringContainsString('data-category-toggle="category:Frais bancaires"', $debitBlock);
        $this->assertStringContainsString('data-category-toggle="category:Télécom"', $debitBlock);
        $this->assertStringNotContainsString('data-category-toggle="category:Virements clients"', $debitBlock);
        $this->assertStringNotContainsString('data-category-toggle="category:Subventions"', $debitBlock);
        $this->assertStringNotContainsString('data-category-toggle="category:Remboursements"', $debitBlock);
        $this->assertStringNotContainsString('Encaissements', $debitBlock);

        $this->assertTrue(
            strpos($creditBlock, 'data-catalog-folder="'.$bank->id.'"') < strpos($creditBlock, 'Encaissements')
        );
        $this->assertStringContainsString('data-category-toggle="category:Virements clients"', $creditBlock);
        $this->assertStringContainsString('data-category-toggle="category:Subventions"', $creditBlock);
        $this->assertStringContainsString('data-category-toggle="category:Remboursements"', $creditBlock);
        $this->assertStringNotContainsString('data-category-toggle="category:Péage"', $creditBlock);
        $this->assertStringNotContainsString('data-category-toggle="category:Frais bancaires"', $creditBlock);
        $this->assertStringNotContainsString('Déplacements', $creditBlock);

        $this->assertSame(2, substr_count($html, 'data-catalog-folder="'.$bank->id.'"'));
        $this->assertCatalogTotal($html, 'folder:Banque:debit', 12.00);
        $this->assertCatalogTotal($html, 'folder:Banque:credit', 480.00);
        $this->assertCatalogTotal($html, 'folder:Déplacements:debit', 18.40);
        $this->assertCatalogTotal($html, 'folder:Encaissements:credit', 200.00);
        $this->assertCatalogTotal($html, 'folder:unfiled:debit', 0.00);
        $this->assertCatalogTotal($html, 'folder:unfiled:credit', 50.00);
        $this->assertGrandTotal($html, 30.40, 730.00, 699.60);

        $this->assertYearCell($html, 'category:Péage', 4, 18.40);
        $this->assertYearCell($html, 'category:Frais bancaires', 4, 12.00);
        $this->assertYearCell($html, 'category:Virements clients', 4, 480.00);
        $this->assertYearCell($html, 'category:Remboursements', 4, 50.00);
        $this->assertYearCell($html, 'category:Subventions', 6, 200.00);
        $this->assertYearMonthTotal($html, 'debit', 4, 30.40);
        $this->assertYearMonthTotal($html, 'credit', 4, 530.00);
        $this->assertYearMonthTotal($html, 'treasury', 4, 499.60);
        $this->assertYearMonthTotal($html, 'credit', 6, 200.00);
        $this->assertYearMonthTotal($html, 'treasury', 6, 200.00);
        $this->assertYearGrandTotal($html, 'debit', 30.40);
        $this->assertYearGrandTotal($html, 'credit', 730.00);
        $this->assertYearGrandTotal($html, 'treasury', 699.60);

        $yearPeage = strpos($html, 'data-year-row="category:Péage"');
        $yearFees = strpos($html, 'data-year-row="category:Frais bancaires"');
        $yearTransfers = strpos($html, 'data-year-row="category:Virements clients"');
        $yearDebitTotal = strpos($html, 'data-year-kind-totals="debit"');
        $yearCreditTotal = strpos($html, 'data-year-kind-totals="credit"');
        $yearTreasuryTotal = strpos($html, 'data-year-kind-totals="treasury"');
        $this->assertTrue($yearPeage < $yearTransfers);
        $this->assertTrue($yearFees < $yearTransfers);
        $this->assertTrue($yearDebitTotal < $yearCreditTotal && $yearCreditTotal < $yearTreasuryTotal);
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
            ->get(route('treasury.categories'))
            ->assertOk()
            ->assertDontSee(__('messages.expense_category_totals'), false)
            ->assertDontSee('id="expense-categories"', false)
            ->getContent();

        $this->assertCatalogTotal($html, 'category:Péage', 0.00);
        $this->assertCatalogTotal($html, 'category:Transport', 0.00);
        $this->assertCatalogTotal($html, 'folder:Déplacements:debit', 0.00);
        $this->assertCatalogTotal($html, 'category:Restaurant', 0.00);
        $this->assertCatalogTotal($html, 'folder:Restauration:debit', 0.00);
        $this->assertCatalogTotal($html, 'category:Télécom', 0.00);
        $this->assertCatalogTotal($html, 'folder:unfiled:debit', 0.00);
        $this->assertStringNotContainsString('data-category-toggle="category:uncategorized"', $html);
        $this->assertGrandTotal($html, 0.00);
        $this->assertStringNotContainsString('18.40€', $html);
        $this->assertStringNotContainsString('24.00€', $html);
        $this->assertStringNotContainsString('45.00€', $html);
        $this->assertStringNotContainsString('15.00€', $html);
        $this->assertStringNotContainsString('102.40€', $html);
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
            ->get(route('treasury.categories'))
            ->assertOk()
            ->getContent();

        $this->assertCatalogTotal($before, 'category:Carburant', 0.00);
        $this->assertCatalogTotal($before, 'category:Transport', 0.00);
        $this->assertCatalogTotal($before, 'folder:Déplacements:debit', 0.00);
        $this->assertGrandTotal($before, 0.00);
        $this->assertStringNotContainsString('24.00€', $before);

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
            ->get(route('treasury.categories'))
            ->assertOk()
            ->getContent();

        $this->assertCatalogTotal($after, 'category:Carburant', 64.80);
        $this->assertCatalogTotal($after, 'category:Transport', 0.00);
        $this->assertCatalogTotal($after, 'folder:Déplacements:debit', 64.80);
        $this->assertGrandTotal($after, 64.80);
        $this->assertStringNotContainsString('24.00€', $after);
        $this->assertStringNotContainsString('54.00€', $after);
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
            ->get(route('treasury.categories'))
            ->assertOk()
            ->getContent();

        $this->assertCatalogTotal($html, 'category:Péage', 18.40);
        $this->assertCatalogTotal($html, 'folder:Déplacements:debit', 18.40);
        $this->assertGrandTotal($html, 18.40);
        $this->assertStringNotContainsString('15.33€', $html);
    }

    public function test_creating_a_category_scopes_it_to_the_company_and_feeds_the_datalist(): void
    {
        $admin = $this->makeAdmin();
        $other = $this->makeAdmin();

        $this->actingAs($admin)
            ->post(route('treasury.categories.store'), [
                'name' => 'Péage',
            ])
            ->assertRedirect(route('treasury.categories'));

        $this->assertDatabaseHas('expense_categories', [
            'company_id' => $admin->company_id,
            'name' => 'Péage',
            'folder_id' => null,
            'is_credit' => 0,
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
            ->from(route('treasury.categories'))
            ->post(route('treasury.categories.store'), [
                'name' => 'restaurant',
                'category_form' => 'create',
            ])
            ->assertRedirect(route('treasury.categories'))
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
            ->put(route('treasury.categories.update', $category), [
                'name' => 'Restauration',
            ])
            ->assertRedirect(route('treasury.categories'));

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
            ->delete(route('treasury.categories.destroy', $unused))
            ->assertRedirect(route('treasury.categories'));

        $this->assertDatabaseMissing('expense_categories', ['id' => $unused->id]);
        $this->assertSame('Divers', Expense::where('company_id', $admin->company_id)->value('category'));

        $this->makeBankMatch($admin, $matched);

        $this->actingAs($admin)
            ->delete(route('treasury.categories.destroy', $matched))
            ->assertRedirect(route('treasury.categories'))
            ->assertSessionHas('danger');

        $this->assertDatabaseHas('expense_categories', ['id' => $matched->id]);
    }

    public function test_folders_hold_categories_and_deleting_a_folder_unfiles_them(): void
    {
        $admin = $this->makeAdmin();

        $this->actingAs($admin)
            ->post(route('treasury.category-folders.store'), [
                'name' => 'Déplacements',
            ])
            ->assertRedirect(route('treasury.categories'));

        $folder = ExpenseCategoryFolder::where('company_id', $admin->company_id)->first();
        $this->assertNotNull($folder);

        $this->actingAs($admin)
            ->post(route('treasury.categories.store'), [
                'name' => 'Péage',
                'folder_id' => $folder->id,
            ])
            ->assertRedirect(route('treasury.categories'));

        $category = ExpenseCategory::where('name', 'Péage')->first();
        $this->assertSame($folder->id, $category->folder_id);

        $this->actingAs($admin)
            ->put(route('treasury.category-folders.update', $folder), [
                'name' => 'Transport',
            ])
            ->assertRedirect(route('treasury.categories'));

        $this->actingAs($admin)
            ->delete(route('treasury.category-folders.destroy', $folder))
            ->assertRedirect(route('treasury.categories'));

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
            ->post(route('treasury.categories.move', $second), [
                'direction' => 'up',
            ])
            ->assertRedirect(route('treasury.categories'));

        $this->assertSame(0, (int) $second->fresh()->sort_order);
        $this->assertSame(1, (int) $first->fresh()->sort_order);
        $this->assertSame(0, (int) $foreign->fresh()->sort_order);

        $this->actingAs($admin)
            ->put(route('treasury.categories.update', $foreign), [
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
            ->post(route('treasury.category-folders.move', $folderB), [
                'direction' => 'up',
            ])
            ->assertRedirect(route('treasury.categories'));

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
        $this->assertStringContainsString('<optgroup label="Déplacements">', $html);
        $this->assertStringContainsString('<optgroup label="Restauration">', $html);
        $this->assertStringContainsString('<optgroup label="Sans dossier">', $html);
        $this->assertStringNotContainsString('<optgroup label="Catégories">', $html);
        $this->assertStringNotContainsString('Catégorie Transport', $html);
        $this->assertMatchesRegularExpression(
            '/<optgroup label="Déplacements">.*?expense_category:'.$transport->id.'.*?<\/optgroup>/s',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<optgroup label="Restauration">.*?expense_category:'.$restaurant->id.'.*?<\/optgroup>/s',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<optgroup label="Sans dossier">.*?expense_category:'.$unused->id.'.*?<\/optgroup>/s',
            $html
        );
        $this->assertLessThan(
            strpos($html, 'expense_category:'.$restaurant->id),
            strpos($html, 'expense_category:'.$transport->id)
        );
        $this->assertLessThan(
            strpos($html, 'expense_category:'.$unused->id),
            strpos($html, 'expense_category:'.$restaurant->id)
        );
        $this->assertLessThan(
            strpos($html, '<optgroup label="Restauration">'),
            strpos($html, '<optgroup label="Déplacements">')
        );
        $this->assertLessThan(
            strpos($html, '<optgroup label="Sans dossier">'),
            strpos($html, '<optgroup label="Restauration">')
        );

        $this->actingAs($admin)
            ->post(route('treasury.category-folders.move', $food), [
                'direction' => 'up',
            ])
            ->assertRedirect(route('treasury.categories'));

        $htmlAfter = $this->actingAs($admin)
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $this->assertLessThan(
            strpos($htmlAfter, 'expense_category:'.$transport->id),
            strpos($htmlAfter, 'expense_category:'.$restaurant->id)
        );
        $this->assertLessThan(
            strpos($htmlAfter, '<optgroup label="Déplacements">'),
            strpos($htmlAfter, '<optgroup label="Restauration">')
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
        $this->assertSame(
            ['Restauration', 'Déplacements', 'Sans dossier'],
            $candidates['expense_category_groups']->pluck('label')->all()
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

    public function test_creating_a_credit_category_defaults_debit_and_shows_the_kind(): void
    {
        $admin = $this->makeAdmin();
        ExpenseCategory::rememberForCompany($admin->company_id, 'Restaurant');

        $this->actingAs($admin)
            ->get(route('treasury.categories'))
            ->assertOk()
            ->assertSee('id="category_is_credit"', false);

        $createHtml = $this->actingAs($admin)
            ->get(route('treasury.categories'))
            ->assertOk()
            ->getContent();

        $this->assertDoesNotMatchRegularExpression(
            '/id="category_is_credit"[^>]*\bchecked\b/',
            $createHtml
        );

        $this->actingAs($admin)
            ->post(route('treasury.categories.store'), [
                'name' => 'Virements clients',
                'is_credit' => '1',
            ])
            ->assertRedirect(route('treasury.categories'));

        $category = ExpenseCategory::where('company_id', $admin->company_id)->where('name', 'Virements clients')->first();
        $this->assertNotNull($category);
        $this->assertTrue($category->isCredit());

        $html = $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.categories'))
            ->assertOk()
            ->assertSee('data-category-kind="credit"', false)
            ->assertSee(__('messages.credit'), false)
            ->assertDontSee('data-category-kind="debit"', false)
            ->assertDontSee('category-kind--debit', false)
            ->getContent();

        $this->assertSame(2, substr_count($html, 'data-category-kind="credit"'));
        $this->assertSame(0, substr_count($html, 'data-category-kind="debit"'));
        $this->assertSame(1, preg_match(
            '/data-category-toggle="category:Restaurant"[^>]*>(.*?)data-category-movements="category:Restaurant"/s',
            $html,
            $restaurantRow
        ));
        $this->assertStringNotContainsString('data-category-kind', $restaurantRow[1]);
        $this->assertSame(1, preg_match(
            '/data-year-row="category:Restaurant"[^>]*>\s*<th scope="row">(.*?)<\/th>/s',
            $html,
            $restaurantYear
        ));
        $this->assertStringNotContainsString('data-category-kind', $restaurantYear[1]);

        $this->assertMatchesRegularExpression(
            '/id="category_edit_is_credit_'.$category->id.'"[^>]*\bchecked\b/',
            $html
        );
        $this->assertSame(1, preg_match(
            '/data-year-row="category:Virements clients"[^>]*>.*?data-category-kind="credit"/s',
            $html
        ));
    }

    public function test_editing_a_category_can_switch_it_to_credit(): void
    {
        $admin = $this->makeAdmin();
        $category = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Loyer',
            'sort_order' => 0,
        ]);

        $this->assertFalse($category->isCredit());

        $this->actingAs($admin)
            ->put(route('treasury.categories.update', $category), [
                'name' => 'Loyer',
                'is_credit' => '1',
            ])
            ->assertRedirect(route('treasury.categories'));

        $this->assertTrue($category->fresh()->isCredit());

        $this->actingAs($admin)
            ->put(route('treasury.categories.update', $category), [
                'name' => 'Loyer',
                'is_credit' => '0',
            ])
            ->assertRedirect(route('treasury.categories'));

        $this->assertFalse($category->fresh()->isCredit());
    }

    public function test_matching_dropdown_only_offers_categories_of_the_same_kind(): void
    {
        $admin = $this->makeAdmin();
        $toll = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Péage',
            'sort_order' => 0,
        ]);
        $incoming = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Virements clients',
            'is_credit' => true,
            'sort_order' => 1,
        ]);

        $import = $this->makeImport($admin);
        $debit = $this->makeDebitLine($import, $admin, 18.40);
        $credit = $this->makeCreditLine($import, $admin, 480);

        $html = $this->actingAs($admin)
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->assertSee(__('messages.expense_category_match_debit'), false)
            ->assertSee(__('messages.expense_category_match_credit'), false)
            ->getContent();

        $this->assertStringContainsString('expense_category:'.$toll->id, $html);
        $this->assertStringContainsString('expense_category:'.$incoming->id, $html);

        $debitSelect = $this->matchSelectHtml($html, $debit);
        $creditSelect = $this->matchSelectHtml($html, $credit);

        $this->assertStringContainsString('expense_category:'.$toll->id, $debitSelect);
        $this->assertStringNotContainsString('expense_category:'.$incoming->id, $debitSelect);
        $this->assertStringContainsString('Catégories (débit)', $debitSelect);
        $this->assertStringNotContainsString('Catégories (crédit)', $debitSelect);

        $this->assertStringContainsString('expense_category:'.$incoming->id, $creditSelect);
        $this->assertStringNotContainsString('expense_category:'.$toll->id, $creditSelect);
        $this->assertStringContainsString('Catégories (crédit)', $creditSelect);
        $this->assertStringNotContainsString('Catégories (débit)', $creditSelect);

        $debitCandidates = app(BankReconciliationService::class)->matchCandidates($debit, $admin->company_id);
        $creditCandidates = app(BankReconciliationService::class)->matchCandidates($credit, $admin->company_id);

        $this->assertSame(['Péage'], $debitCandidates['expense_categories']->pluck('name')->all());
        $this->assertSame(['Virements clients'], $creditCandidates['expense_categories']->pluck('name')->all());
    }

    public function test_matching_rejects_the_wrong_kind_and_accepts_a_credit_category_on_a_credit_line(): void
    {
        $admin = $this->makeAdmin();
        $toll = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Péage',
            'sort_order' => 0,
        ]);
        $incoming = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Virements clients',
            'is_credit' => true,
            'sort_order' => 1,
        ]);

        $import = $this->makeImport($admin);
        $debit = $this->makeDebitLine($import, $admin, 18.40);
        $credit = $this->makeCreditLine($import, $admin, 480);

        $this->actingAs($admin)
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match', [$import, $debit]), [
                'match_ref' => 'expense_category:'.$incoming->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('danger', __('messages.expense_category_kind_mismatch'));

        $this->assertDatabaseMissing('bank_reconciliations', [
            'bank_statement_line_id' => $debit->id,
        ]);

        $this->actingAs($admin)
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match', [$import, $credit]), [
                'match_ref' => 'expense_category:'.$toll->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('danger', __('messages.expense_category_kind_mismatch'));

        $this->actingAs($admin)
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match', [$import, $credit]), [
                'match_ref' => 'expense_category:'.$incoming->id,
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('bank_reconciliations', [
            'bank_statement_line_id' => $credit->id,
            'reconcilable_type' => ExpenseCategory::class,
            'reconcilable_id' => $incoming->id,
        ]);
    }

    public function test_expense_form_datalist_hides_credit_categories(): void
    {
        $admin = $this->makeAdmin();
        ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Restaurant',
            'sort_order' => 0,
        ]);
        ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'name' => 'Virements clients',
            'is_credit' => true,
            'sort_order' => 1,
        ]);

        $html = $this->actingAs($admin)
            ->get(route('treasury.expenses.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('<option value="Restaurant"></option>', $html);
        $this->assertStringNotContainsString('<option value="Virements clients"></option>', $html);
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
            ->put(route('treasury.categories.update', $category), ['name' => 'Volé'])
            ->assertForbidden();

        $this->actingAs($other)
            ->delete(route('treasury.categories.destroy', $category))
            ->assertForbidden();

        $this->actingAs($other)
            ->post(route('treasury.categories.move', $category), ['direction' => 'up'])
            ->assertForbidden();

        $this->actingAs($other)
            ->put(route('treasury.category-folders.update', $folder), ['name' => 'Volé'])
            ->assertForbidden();

        $this->actingAs($other)
            ->delete(route('treasury.category-folders.destroy', $folder))
            ->assertForbidden();
    }

    public function test_clicking_a_category_lists_bank_movements_only(): void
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
            'name' => 'Péage',
            'sort_order' => 0,
        ]);
        $fuel = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $travel->id,
            'name' => 'Carburant',
            'sort_order' => 1,
        ]);
        $this->makeReportExpense($admin, 4, 18.40, 'Péage');
        Expense::create([
            'company_id' => $admin->company_id,
            'expense_date' => '2026-05-12',
            'label' => 'Essence hors note',
            'amount' => 24.00,
            'tax_amount' => 20,
            'category' => 'Carburant',
        ]);

        $import = $this->makeImport($admin);
        $line = $this->makeDebitLine($import, $admin, 64.80);
        $this->actingAs($admin)
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match', [$import, $line]), [
                'match_ref' => 'expense_category:'.$fuel->id,
            ])
            ->assertRedirect();

        $html = $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.categories'))
            ->assertOk()
            ->assertSee('data-category-toggle="category:Péage"', false)
            ->assertSee('data-category-movements="category:Péage"', false)
            ->getContent();

        $this->assertSame(1, preg_match(
            '/data-category-movements="category:Péage"[^>]*>.*?'.preg_quote(__('messages.expense_category_no_movements'), '/').'/s',
            $html
        ));
        $this->assertStringNotContainsString('data-source="expense_report"', $html);
        $this->assertStringNotContainsString('data-source="standalone"', $html);
        $this->assertStringNotContainsString('Essence hors note', $html);
        $this->assertMovement($html, 'category:Carburant', 'bank', '2026-04-15', 64.80, __('messages.expense_category_movement_bank'));
        $this->assertStringContainsString('CB DIVERSES', $html);
    }

    public function test_yearly_matrix_places_movements_in_the_month_they_happened(): void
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
        $fuel = ExpenseCategory::create([
            'company_id' => $admin->company_id,
            'folder_id' => $travel->id,
            'name' => 'Carburant',
            'sort_order' => 1,
        ]);
        $this->makeReportExpense($admin, 1, 18.40, 'Péage');
        Expense::create([
            'company_id' => $admin->company_id,
            'expense_date' => '2026-04-12',
            'label' => 'Essence hors note',
            'amount' => 24.00,
            'tax_amount' => 20,
            'category' => 'Carburant',
        ]);

        $import = $this->makeImport($admin);
        $juneLine = BankStatementLine::create([
            'bank_statement_import_id' => $import->id,
            'bank_account_id' => $import->bank_account_id,
            'company_id' => $admin->company_id,
            'operation_date' => '2026-06-08',
            'label' => 'CB TOTAL',
            'debit' => 64.80,
            'credit' => 0,
            'amount' => -64.80,
            'line_hash' => hash('sha256', 'total-'.$import->id),
            'row_index' => 2,
        ]);
        $this->actingAs($admin)
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match', [$import, $juneLine]), [
                'match_ref' => 'expense_category:'.$fuel->id,
            ])
            ->assertRedirect();

        $januaryTwin = BankStatementLine::create([
            'bank_statement_import_id' => $import->id,
            'bank_account_id' => $import->bank_account_id,
            'company_id' => $admin->company_id,
            'operation_date' => '2026-01-20',
            'label' => 'CB PEAGE',
            'debit' => 18.40,
            'credit' => 0,
            'amount' => -18.40,
            'line_hash' => hash('sha256', 'peage-'.$import->id),
            'row_index' => 3,
        ]);
        $this->actingAs($admin)
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match', [$import, $januaryTwin]), [
                'match_ref' => 'expense_category:'.$toll->id,
            ])
            ->assertRedirect();

        $html = $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.categories'))
            ->assertOk()
            ->assertSee('data-category-year-matrix', false)
            ->assertSee('data-year-kind-totals="debit"', false)
            ->assertSee('data-year-kind-totals="credit"', false)
            ->assertSee('data-year-kind-totals="treasury"', false)
            ->getContent();

        $this->assertYearCell($html, 'category:Péage', 1, 18.40);
        $this->assertYearCell($html, 'category:Péage', 4, 0.00);
        $this->assertYearCell($html, 'category:Carburant', 4, 0.00);
        $this->assertYearCell($html, 'category:Carburant', 6, 64.80);
        $this->assertYearMonthTotal($html, 'debit', 1, 18.40);
        $this->assertYearMonthTotal($html, 'debit', 4, 0.00);
        $this->assertYearMonthTotal($html, 'debit', 6, 64.80);
        $this->assertYearMonthTotal($html, 'debit', 2, 0.00);
        $this->assertYearMonthTotal($html, 'credit', 1, 0.00);
        $this->assertYearMonthTotal($html, 'treasury', 1, -18.40);
        $this->assertYearMonthTotal($html, 'treasury', 6, -64.80);
        $this->assertYearGrandTotal($html, 'debit', 83.20);
        $this->assertYearGrandTotal($html, 'credit', 0.00);
        $this->assertYearGrandTotal($html, 'treasury', -83.20);
        $this->assertGrandTotal($html, 83.20, 0.00, -83.20);
        $this->assertStringNotContainsString('36.80€', $html);
        $this->assertStringNotContainsString('24.00€', $html);
        $this->assertStringNotContainsString('107.20€', $html);
    }

    public function test_expense_not_on_a_statement_does_not_appear_in_category_tables(): void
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
        $this->makeReportExpense($admin, 4, 88.00, 'Péage');
        Expense::create([
            'company_id' => $admin->company_id,
            'expense_date' => '2026-05-12',
            'label' => 'Essence hors note',
            'amount' => 24.00,
            'tax_amount' => 20,
            'category' => 'Péage',
        ]);
        $this->makeBankMatch($admin, $toll);

        $html = $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.categories'))
            ->assertOk()
            ->getContent();

        $this->assertCatalogTotal($html, 'category:Péage', 18.40);
        $this->assertCatalogTotal($html, 'folder:Déplacements:debit', 18.40);
        $this->assertYearCell($html, 'category:Péage', 4, 18.40);
        $this->assertYearCell($html, 'category:Péage', 5, 0.00);
        $this->assertGrandTotal($html, 18.40, 0.00, -18.40);
        $this->assertStringNotContainsString('88.00€', $html);
        $this->assertStringNotContainsString('24.00€', $html);
        $this->assertStringNotContainsString('112.00€', $html);
        $this->assertStringNotContainsString('Essence hors note', $html);
        $this->assertMovement($html, 'category:Péage', 'bank', '2026-04-15', 18.40, __('messages.expense_category_movement_bank'));
        $this->assertStringNotContainsString('data-source="expense_report"', $html);
        $this->assertStringNotContainsString('data-source="standalone"', $html);
    }

    public function test_categories_pages_do_not_offer_creating_an_expense(): void
    {
        $admin = $this->makeAdmin();
        ExpenseCategory::rememberForCompany($admin->company_id, 'Restaurant');

        $html = $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.categories'))
            ->assertOk()
            ->assertSee(__('messages.expense_category_view_list'), false)
            ->assertSee(__('messages.expense_category_view_year'), false)
            ->assertSee('data-category-view="catalog"', false)
            ->assertSee('data-category-view="year"', false)
            ->getContent();

        $this->assertStringNotContainsString(__('messages.expense_create'), $html);
        $this->assertStringNotContainsString(route('treasury.expenses.create'), $html);
        $this->assertStringContainsString(__('messages.expense_category_folder_create'), $html);
        $this->assertStringContainsString(__('messages.expense_category_create'), $html);
    }

    private function assertCatalogTotal(string $html, string $key, float $ttc): void
    {
        $pattern = '/data-catalog-totals="'.preg_quote($key, '/').'"[^>]*>.*?'.preg_quote(__('messages.amount_ttc'), '/').'.*?'.preg_quote(\App\Support\Money::format($ttc), '/').'/s';

        $this->assertSame(1, preg_match($pattern, $html), "Missing TTC total for {$key} ({$ttc}).");
        $this->assertDoesNotMatchRegularExpression(
            '/data-catalog-totals="'.preg_quote($key, '/').'"[^>]*>.*?'.preg_quote(__('messages.amount_ht'), '/').'/s',
            $html,
            "HT should be hidden for {$key}."
        );
    }

    private function assertMovement(string $html, string $key, string $source, string $date, float $ttc, string $sourceLabel): void
    {
        $amount = number_format($ttc, 2, '.', '');
        $pattern = '/data-category-movements="'.preg_quote($key, '/').'"[^>]*>.*?data-source="'.preg_quote($source, '/').'"[^>]*data-date="'.preg_quote($date, '/').'"[^>]*data-amount="'.preg_quote($amount, '/').'"/s';

        $this->assertSame(1, preg_match($pattern, $html), "Missing {$source} movement for {$key} on {$date} ({$ttc}).");
        $this->assertSame(1, preg_match(
            '/data-category-movements="'.preg_quote($key, '/').'"[^>]*>.*?'.preg_quote($sourceLabel, '/').'/s',
            $html
        ), "Missing source label {$sourceLabel} for {$key}.");
    }

    private function assertYearCell(string $html, string $key, int $month, float $ttc): void
    {
        $amount = number_format($ttc, 2, '.', '');
        $pattern = '/data-year-cell="'.preg_quote($key.':'.$month, '/').'"[^>]*data-amount="'.preg_quote($amount, '/').'"/';

        $this->assertSame(1, preg_match($pattern, $html), "Missing year cell {$key} month {$month} = {$ttc}.");
    }

    private function assertYearMonthTotal(string $html, string $kind, int $month, float $ttc): void
    {
        $amount = number_format($ttc, 2, '.', '');
        $formatted = preg_quote(\App\Support\Money::format($ttc), '/');
        $pattern = '/data-year-month-total="'.preg_quote($kind.':'.$month, '/').'"[^>]*data-amount="'.preg_quote($amount, '/').'"[^>]*>\s*'.$formatted.'/s';

        $this->assertSame(1, preg_match($pattern, $html), "Missing {$kind} month total {$month} = {$ttc}.");
    }

    private function assertYearGrandTotal(string $html, string $kind, float $ttc): void
    {
        $formatted = preg_quote(\App\Support\Money::format($ttc), '/');
        $pattern = '/data-year-grand-total="'.preg_quote($kind, '/').'"[^>]*>\s*'.$formatted.'/';

        $this->assertSame(1, preg_match($pattern, $html), "Missing {$kind} year grand total {$ttc}.");
    }

    private function assertGrandTotal(string $html, float $debit, ?float $credit = null, ?float $treasury = null): void
    {
        $credit ??= 0.0;
        $treasury ??= round($credit - $debit, 2);

        foreach ([
            'debit' => $debit,
            'credit' => $credit,
            'treasury' => $treasury,
        ] as $kind => $ttc) {
            $amount = preg_quote(\App\Support\Money::format($ttc), '/');
            $pattern = '/data-catalog-total="'.preg_quote($kind, '/').'"[^>]*>.*?'.$amount.'/s';
            $this->assertSame(1, preg_match($pattern, $html), "Missing header {$kind} total {$ttc}.");
        }

        $this->assertStringNotContainsString(__('messages.expense_category_catalog'), $html);
    }

    private function catalogKindBlock(string $html, string $kind): string
    {
        $this->assertSame(
            1,
            preg_match(
                '/<section[^>]*data-category-kind-block="'.preg_quote($kind, '/').'"[^>]*>.*?<\/section>/s',
                $html,
                $match
            ),
            "Missing catalog {$kind} block."
        );

        return $match[0];
    }

    private function assertModuleTabOrder(string $html): void
    {
        $this->assertSame(1, preg_match('/<nav class="module-tabs".*?<\/nav>/s', $html, $nav));
        $tabs = $nav[0];
        $invoices = strpos($tabs, 'href="'.e(route('treasury.invoices.index')).'"');
        $summary = strpos($tabs, 'href="'.e(route('treasury.index')).'"');
        $categories = strpos($tabs, 'href="'.e(route('treasury.categories')).'"');

        $this->assertNotFalse($invoices);
        $this->assertNotFalse($summary);
        $this->assertNotFalse($categories);
        $this->assertTrue(
            $invoices < $summary && $summary < $categories,
            'Factures, Synthèse, then Catégories.'
        );
        $this->assertStringContainsString(__('messages.invoices'), $tabs);
        $this->assertStringContainsString(__('messages.summary'), $tabs);
        $this->assertStringContainsString(__('messages.expense_categories'), $tabs);
        $this->assertStringNotContainsString(__('messages.expense_reports'), $tabs);
    }

    private function assertSidebarHighlightsInvoices(string $html): void
    {
        $this->assertSame(1, preg_match(
            '/<a[^>]*href="'.preg_quote(e(route('treasury.invoices.index')), '/').'"[^>]*>/',
            $html,
            $invoicesLink
        ));
        $this->assertStringContainsString('sidebar-link--active', $invoicesLink[0]);

        $this->assertSame(1, preg_match(
            '/<a[^>]*href="'.preg_quote(e(route('treasury.expenses.index')), '/').'"[^>]*>/',
            $html,
            $expensesLink
        ));
        $this->assertStringNotContainsString('sidebar-link--active', $expensesLink[0]);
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

    private function makeCreditLine(BankStatementImport $import, User $admin, float $amount = 480): BankStatementLine
    {
        $line = BankStatementLine::create([
            'bank_statement_import_id' => $import->id,
            'bank_account_id' => $import->bank_account_id,
            'company_id' => $admin->company_id,
            'operation_date' => '2026-04-20',
            'label' => 'VIR CLIENT',
            'debit' => 0,
            'credit' => $amount,
            'amount' => $amount,
            'line_hash' => hash('sha256', 'vir-'.$import->id.'-'.$amount),
            'row_index' => 2,
        ]);
        $import->increment('lines_count');

        return $line;
    }

    private function matchSelectHtml(string $html, BankStatementLine $line): string
    {
        $this->assertSame(
            1,
            preg_match('/<select[^>]*name="match_refs\['.$line->id.'\]"[^>]*>.*?<\/select>/s', $html, $match),
            "Select missing for line {$line->id}."
        );

        return $match[0];
    }
}
