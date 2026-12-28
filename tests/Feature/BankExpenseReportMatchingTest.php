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

class BankExpenseReportMatchingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
        $this->app->setLocale('fr');
    }

    public function test_debit_suggestions_hide_report_expense_lines_and_show_report_mention_with_month(): void
    {
        $context = $this->makeBankContext();
        $report = $this->makeValidatedReport($context['company']->id, [
            ['label' => 'Péage autoroute', 'amount' => 42.50],
            ['label' => 'Restaurant client', 'amount' => 107.50],
        ]);
        $standalone = $this->makeStandaloneExpense($context['company']->id, 'Abonnement logiciel', 150);

        $import = $this->makeImport($context);
        $debit = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-28',
            'label' => 'VIREMENT REMBOURSEMENT NDF',
            'debit' => 150,
            'credit' => 0,
            'amount' => -150,
            'row_index' => 1,
        ]);

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $expectedReport = $this->expectedReportDropdownLabel($report, 150);

        $this->assertStringContainsString('expense_report:'.$report->id, $html);
        $this->assertStringContainsString($expectedReport, $html);
        $this->assertStringContainsString('Note de frais Avril 2026 — 150,00 €', $html);
        $this->assertStringContainsString('Note de frais', $html);
        $this->assertStringContainsString('avril 2026', mb_strtolower($html));
        $this->assertStringNotContainsString('Péage autoroute', $html);
        $this->assertStringNotContainsString('Restaurant client', $html);
        $this->assertStringContainsString('expense:'.$standalone->id, $html);
        $this->assertStringContainsString('Abonnement logiciel', $html);

        $candidates = app(BankReconciliationService::class)
            ->matchCandidates($debit, $context['company']->id);

        $this->assertTrue($candidates['expense_reports']->contains('id', $report->id));
        $this->assertTrue($candidates['expenses']->contains('id', $standalone->id));
        $this->assertCount(1, $candidates['expenses']);
        $this->assertFalse(
            $candidates['expenses']->contains(fn (Expense $expense) => filled($expense->expense_report_id))
        );
    }

    public function test_standalone_expense_remains_a_debit_candidate(): void
    {
        $context = $this->makeBankContext();
        $this->makeValidatedReport($context['company']->id, [
            ['label' => 'Hôtel mission', 'amount' => 210],
        ]);
        $standalone = $this->makeStandaloneExpense($context['company']->id, 'Fournitures bureau', 54.20);

        $import = $this->makeImport($context);
        $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-12',
            'label' => 'CB FOURNITURES',
            'debit' => 54.20,
            'credit' => 0,
            'amount' => -54.20,
            'row_index' => 1,
        ]);

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('expense:'.$standalone->id, $html);
        $this->assertStringContainsString('Fournitures bureau', $html);
        $this->assertStringNotContainsString('Hôtel mission', $html);
    }

    public function test_credit_line_keeps_invoice_matching_and_ignores_expense_reports(): void
    {
        $context = $this->makeBankContext();
        $this->makeValidatedReport($context['company']->id, [
            ['label' => 'Taxi aéroport', 'amount' => 80],
        ]);
        $invoice = Invoice::create([
            'id' => 'XDM26001',
            'description' => 'Prestation avril',
            'bill_date' => '2026-04-05',
            'amount' => 480,
            'company_id' => $context['company']->id,
            'school_id' => $context['school']->id,
        ]);

        $import = $this->makeImport($context);
        $credit = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-20',
            'label' => 'VIR CLIENT',
            'debit' => 0,
            'credit' => 480,
            'amount' => 480,
            'row_index' => 1,
        ]);

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('invoice:'.$invoice->id, $html);
        $this->assertStringContainsString('XDM26001', $html);
        $this->assertStringNotContainsString('Taxi aéroport', $html);
        $this->assertStringNotContainsString('expense_report:', $html);
        $this->assertStringNotContainsString('expense_category:', $html);

        $candidates = app(BankReconciliationService::class)
            ->matchCandidates($credit, $context['company']->id);

        $this->assertTrue($candidates['invoices']->contains('id', $invoice->id));
        $this->assertTrue($candidates['expenses']->isEmpty());
        $this->assertTrue($candidates['expense_reports']->isEmpty());
        $this->assertTrue($candidates['expense_categories']->isEmpty());
        $this->assertTrue($candidates['expense_category_groups']->isEmpty());
    }

    public function test_matching_expense_report_reimbursement_does_not_point_individual_lines(): void
    {
        $context = $this->makeBankContext();
        $report = $this->makeValidatedReport($context['company']->id, [
            ['label' => 'Péage autoroute', 'amount' => 42.50],
            ['label' => 'Restaurant client', 'amount' => 107.50],
        ]);

        $import = $this->makeImport($context);
        $line = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-28',
            'label' => 'VIREMENT REMBOURSEMENT NDF',
            'debit' => 150,
            'credit' => 0,
            'amount' => -150,
            'row_index' => 1,
        ]);

        $this->actingAs($context['admin'])
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match', [$import, $line]), [
                'match_ref' => 'expense_report:'.$report->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('bank_reconciliations', [
            'bank_statement_line_id' => $line->id,
            'company_id' => $context['company']->id,
            'reconcilable_type' => ExpenseReport::class,
            'reconcilable_id' => $report->id,
        ]);
        $this->assertSame(1, BankReconciliation::query()->count());

        $fresh = $report->fresh();
        $this->assertSame('paid', $fresh->status);
        $this->assertSame('2026-04-28', \Carbon\Carbon::parse($fresh->reimbursed_at)->toDateString());

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $expectedReport = __('messages.bank_match_expense_report', [
            'period' => $report->periodLabel(),
        ]);

        $this->assertStringContainsString($expectedReport, $html);
        $this->assertStringNotContainsString('Péage autoroute', $html);
        $this->assertStringNotContainsString('Restaurant client', $html);
    }

    public function test_cannot_match_an_expense_that_belongs_to_a_report(): void
    {
        $context = $this->makeBankContext();
        $report = $this->makeValidatedReport($context['company']->id, [
            ['label' => 'Péage autoroute', 'amount' => 42.50],
        ]);
        $reportExpense = $report->expenses()->first();

        $import = $this->makeImport($context);
        $line = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-10',
            'label' => 'CB PEAGE',
            'debit' => 42.50,
            'credit' => 0,
            'amount' => -42.50,
            'row_index' => 1,
        ]);

        $this->actingAs($context['admin'])
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match', [$import, $line]), [
                'match_ref' => 'expense:'.$reportExpense->id,
            ]);

        $this->assertDatabaseMissing('bank_reconciliations', [
            'reconcilable_type' => Expense::class,
            'reconcilable_id' => $reportExpense->id,
        ]);
        $this->assertFalse($line->fresh()->isReconciled());
    }

    public function test_candidates_are_scoped_to_company(): void
    {
        $context = $this->makeBankContext();
        $other = $this->makeBankContext('Autre SARL', 'AUT');

        $ownReport = $this->makeValidatedReport($context['company']->id, [
            ['label' => 'Train Paris', 'amount' => 90],
        ]);
        $foreignReport = $this->makeValidatedReport($other['company']->id, [
            ['label' => 'Train Lyon', 'amount' => 90],
        ]);
        $foreignStandalone = $this->makeStandaloneExpense($other['company']->id, 'Dépense étrangère', 90);

        $import = $this->makeImport($context);
        $line = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-18',
            'label' => 'VIR NDF',
            'debit' => 90,
            'credit' => 0,
            'amount' => -90,
            'row_index' => 1,
        ]);

        $candidates = app(BankReconciliationService::class)
            ->matchCandidates($line, $context['company']->id);

        $this->assertTrue($candidates['expense_reports']->contains('id', $ownReport->id));
        $this->assertFalse($candidates['expense_reports']->contains('id', $foreignReport->id));
        $this->assertFalse($candidates['expenses']->contains('id', $foreignStandalone->id));

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('expense_report:'.$ownReport->id, $html);
        $this->assertStringNotContainsString('expense_report:'.$foreignReport->id, $html);
        $this->assertStringNotContainsString('Train Lyon', $html);
        $this->assertStringNotContainsString('Dépense étrangère', $html);
        $this->assertStringNotContainsString('Train Paris', $html);
    }

    public function test_dropdown_shows_expense_category_on_listed_expense_lines(): void
    {
        $context = $this->makeBankContext();
        $other = $this->makeBankContext('Autre SARL', 'AUT');
        $this->makeValidatedReport($context['company']->id, [
            ['label' => 'Péage autoroute', 'amount' => 42.50],
        ]);

        $canonical = ExpenseCategory::rememberForCompany($context['company']->id, 'Télécom');
        ExpenseCategory::rememberForCompany($other['company']->id, 'Confidentiel');

        $withCategory = $this->makeStandaloneExpense($context['company']->id, 'Abonnement logiciel', 54.20, 'télécom');
        $withoutCategory = $this->makeStandaloneExpense($context['company']->id, 'Café gare', 12);

        $this->assertSame('Télécom', $canonical);
        $this->assertSame('Télécom', $withCategory->category);
        $this->assertDatabaseHas('expense_categories', [
            'company_id' => $context['company']->id,
            'name' => 'Télécom',
        ]);

        $depenses = $this->actingAs($context['admin'])
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.expenses.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Abonnement logiciel', $depenses);
        $this->assertStringContainsString('Télécom', $depenses);

        $import = $this->makeImport($context);
        $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-12',
            'label' => 'CB DIVERSES',
            'debit' => 200,
            'credit' => 0,
            'amount' => -200,
            'row_index' => 1,
        ]);

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('expense:'.$withCategory->id, $html);
        $this->assertStringContainsString('expense:'.$withoutCategory->id, $html);
        $this->assertStringContainsString($this->expectedExpenseDropdownLabel($withCategory), $html);
        $this->assertStringContainsString($this->expectedExpenseDropdownLabel($withoutCategory), $html);
        $this->assertStringContainsString('Abonnement logiciel (Télécom) — 54,20 €', $html);
        $this->assertStringContainsString('Café gare — 12,00 €', $html);
        $this->assertStringNotContainsString('Café gare (', $html);
        $this->assertStringNotContainsString('Péage autoroute', $html);
        $this->assertStringNotContainsString('Confidentiel', $html);
        $telecomCategory = ExpenseCategory::where('company_id', $context['company']->id)->where('name', 'Télécom')->first();
        $this->assertNotNull($telecomCategory);
        $this->assertStringContainsString('expense_category:'.$telecomCategory->id, $html);
        $this->assertMatchesRegularExpression(
            '/<option value="expense_category:'.$telecomCategory->id.'"[^>]*>\s*Télécom\s*<\/option>/',
            $html
        );
    }

    public function test_dropdown_shows_each_expense_report_amount_next_to_the_mention(): void
    {
        $context = $this->makeBankContext();
        $april = $this->makeValidatedReport($context['company']->id, [
            ['label' => 'Péage autoroute', 'amount' => 42.50],
            ['label' => 'Restaurant client', 'amount' => 107.50],
        ]);
        $march = $this->makeValidatedReport($context['company']->id, [
            ['label' => 'Hôtel mission', 'amount' => 80],
        ], 3);

        $import = $this->makeImport($context);
        $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-28',
            'label' => 'VIREMENT REMBOURSEMENT NDF',
            'debit' => 200,
            'credit' => 0,
            'amount' => -200,
            'row_index' => 1,
        ]);

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString($this->expectedReportDropdownLabel($april, 150), $html);
        $this->assertStringContainsString($this->expectedReportDropdownLabel($march, 80), $html);
        $this->assertStringContainsString('Note de frais Avril 2026 — 150,00 €', $html);
        $this->assertStringContainsString('Note de frais Mars 2026 — 80,00 €', $html);
        $this->assertStringNotContainsString('Péage autoroute', $html);
        $this->assertStringNotContainsString('Hôtel mission', $html);
    }

    public function test_dropdown_lists_full_catalog_as_match_targets_not_on_the_report_option(): void
    {
        $context = $this->makeBankContext();
        $other = $this->makeBankContext('Autre SARL', 'AUT');
        $report = $this->makeValidatedReport($context['company']->id, [
            ['label' => 'Péage autoroute', 'amount' => 42.50, 'category' => 'Transport'],
            ['label' => 'Restaurant client', 'amount' => 107.50, 'category' => 'Restaurant'],
        ]);
        $this->makeStandaloneExpense($context['company']->id, 'Abonnement logiciel', 54.20, 'Télécom');
        $this->makeValidatedReport($other['company']->id, [
            ['label' => 'Confidentiel', 'amount' => 40, 'category' => 'Confidentiel'],
        ]);

        $transport = ExpenseCategory::where('company_id', $context['company']->id)->where('name', 'Transport')->first();
        $restaurant = ExpenseCategory::where('company_id', $context['company']->id)->where('name', 'Restaurant')->first();
        $telecom = ExpenseCategory::where('company_id', $context['company']->id)->where('name', 'Télécom')->first();
        $foreign = ExpenseCategory::where('company_id', $other['company']->id)->where('name', 'Confidentiel')->first();

        $import = $this->makeImport($context);
        $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-28',
            'label' => 'VIREMENT REMBOURSEMENT NDF',
            'debit' => 150,
            'credit' => 0,
            'amount' => -150,
            'row_index' => 1,
        ]);

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString($this->expectedReportDropdownLabel($report, 150), $html);
        $this->assertStringContainsString('Note de frais Avril 2026 — 150,00 €', $html);
        $this->assertStringNotContainsString('Note de frais Avril 2026 (', $html);
        $this->assertStringNotContainsString('Péage autoroute', $html);
        $this->assertStringNotContainsString('Restaurant client', $html);

        $this->assertStringContainsString('expense_category:'.$transport->id, $html);
        $this->assertStringContainsString('expense_category:'.$restaurant->id, $html);
        $this->assertMatchesRegularExpression(
            '/<option value="expense_category:'.$transport->id.'"[^>]*>\s*Transport\s*<\/option>/',
            $html
        );
        $this->assertMatchesRegularExpression(
            '/<option value="expense_category:'.$restaurant->id.'"[^>]*>\s*Restaurant\s*<\/option>/',
            $html
        );
        $this->assertStringNotContainsString('Catégorie Transport', $html);
        $this->assertStringNotContainsString('Catégorie Restaurant', $html);
        $this->assertStringContainsString('<optgroup label="Catégories (débit)">', $html);
        $this->assertStringNotContainsString('<optgroup label="Sans dossier">', $html);
        $this->assertStringContainsString('expense_category:'.$telecom->id, $html);
        $this->assertMatchesRegularExpression(
            '/<option value="expense_category:'.$telecom->id.'"[^>]*>\s*Télécom\s*<\/option>/',
            $html
        );
        $this->assertStringNotContainsString('expense_category:'.$foreign->id, $html);

        $candidates = app(BankReconciliationService::class)
            ->matchCandidates(
                BankStatementLine::where('bank_statement_import_id', $import->id)->first(),
                $context['company']->id
            );

        $this->assertTrue($candidates['expense_categories']->contains('id', $transport->id));
        $this->assertTrue($candidates['expense_categories']->contains('id', $restaurant->id));
        $this->assertTrue($candidates['expense_categories']->contains('id', $telecom->id));
        $this->assertFalse($candidates['expense_categories']->contains('id', $foreign->id));
    }

    public function test_matching_an_ndf_category_points_the_statement_without_touching_the_report(): void
    {
        $context = $this->makeBankContext();
        $report = $this->makeValidatedReport($context['company']->id, [
            ['label' => 'Péage autoroute', 'amount' => 42.50, 'category' => 'Transport'],
        ]);
        $transport = ExpenseCategory::where('company_id', $context['company']->id)->where('name', 'Transport')->first();

        $import = $this->makeImport($context);
        $line = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-15',
            'label' => 'CB PEAGE INCONNU',
            'debit' => 18.40,
            'credit' => 0,
            'amount' => -18.40,
            'row_index' => 1,
        ]);
        $otherLine = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-16',
            'label' => 'CB PEAGE 2',
            'debit' => 12,
            'credit' => 0,
            'amount' => -12,
            'row_index' => 2,
        ]);

        $this->actingAs($context['admin'])
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match', [$import, $line]), [
                'match_ref' => 'expense_category:'.$transport->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('bank_reconciliations', [
            'bank_statement_line_id' => $line->id,
            'company_id' => $context['company']->id,
            'reconcilable_type' => ExpenseCategory::class,
            'reconcilable_id' => $transport->id,
        ]);
        $this->assertTrue($line->fresh()->isReconciled());
        $this->assertSame('validated', $report->fresh()->status);
        $this->assertDatabaseMissing('bank_reconciliations', [
            'reconcilable_type' => ExpenseReport::class,
            'reconcilable_id' => $report->id,
        ]);

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('Catégorie Transport', $html);
        $this->assertStringContainsString('expense_category:'.$transport->id, $html);
        $this->assertFalse($otherLine->fresh()->isReconciled());

        $this->actingAs($context['admin'])
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match', [$import, $otherLine]), [
                'match_ref' => 'expense_category:'.$transport->id,
            ])
            ->assertRedirect();

        $this->assertSame(2, BankReconciliation::query()->where('reconcilable_type', ExpenseCategory::class)->count());
        $this->assertTrue($otherLine->fresh()->isReconciled());
    }

    public function test_matching_an_unused_foldered_catalog_category_points_the_statement(): void
    {
        $context = $this->makeBankContext();
        $folder = ExpenseCategoryFolder::create([
            'company_id' => $context['company']->id,
            'name' => 'Déplacements',
            'sort_order' => 0,
        ]);
        $this->makeValidatedReport($context['company']->id, [
            ['label' => 'Péage autoroute', 'amount' => 42.50, 'category' => 'Transport'],
        ]);
        $unused = ExpenseCategory::create([
            'company_id' => $context['company']->id,
            'folder_id' => $folder->id,
            'name' => 'Carburant',
            'sort_order' => 1,
        ]);
        $transport = ExpenseCategory::where('company_id', $context['company']->id)->where('name', 'Transport')->first();
        $this->assertNotNull($transport);
        $transport->update(['folder_id' => $folder->id, 'sort_order' => 0]);

        $import = $this->makeImport($context);
        $line = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-15',
            'label' => 'CB CARBURANT INCONNU',
            'debit' => 64.80,
            'credit' => 0,
            'amount' => -64.80,
            'row_index' => 1,
        ]);

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('expense_category:'.$unused->id, $html);
        $this->assertMatchesRegularExpression(
            '/<option value="expense_category:'.$unused->id.'"[^>]*>\s*Carburant\s*<\/option>/',
            $html
        );
        $this->assertStringContainsString('<optgroup label="Déplacements">', $html);
        $this->assertMatchesRegularExpression(
            '/<optgroup label="Déplacements">.*?expense_category:'.$transport->id.'.*?expense_category:'.$unused->id.'.*?<\/optgroup>/s',
            $html
        );
        $this->assertStringNotContainsString('<optgroup label="Catégories">', $html);
        $this->assertStringNotContainsString('Catégorie Carburant', $html);
        $this->assertLessThan(
            strpos($html, 'expense_category:'.$unused->id),
            strpos($html, 'expense_category:'.$transport->id)
        );

        $this->actingAs($context['admin'])
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match', [$import, $line]), [
                'match_ref' => 'expense_category:'.$unused->id,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('bank_reconciliations', [
            'bank_statement_line_id' => $line->id,
            'company_id' => $context['company']->id,
            'reconcilable_type' => ExpenseCategory::class,
            'reconcilable_id' => $unused->id,
        ]);
        $this->assertTrue($line->fresh()->isReconciled());
    }

    public function test_statement_show_has_one_header_pointer_and_row_checkboxes(): void
    {
        $context = $this->makeBankContext();
        $transport = ExpenseCategory::create([
            'company_id' => $context['company']->id,
            'name' => 'Transport',
            'sort_order' => 0,
        ]);
        $import = $this->makeImport($context);
        $first = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-15',
            'label' => 'CB PEAGE 1',
            'debit' => 18.40,
            'credit' => 0,
            'amount' => -18.40,
            'row_index' => 1,
        ]);
        $second = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-16',
            'label' => 'CB PEAGE 2',
            'debit' => 12,
            'credit' => 0,
            'amount' => -12,
            'row_index' => 2,
        ]);

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $this->assertSame(1, substr_count($html, 'id="bank-bulk-match-form"'));
        $this->assertSame(1, preg_match_all('/class="btn btn-primary btn--compact"/', $html));
        $this->assertStringNotContainsString('/lines/'.$first->id.'/match', $html);
        $this->assertStringNotContainsString('/lines/'.$second->id.'/match', $html);
        $this->assertStringContainsString('name="line_ids[]"', $html);
        $this->assertStringContainsString('name="match_refs['.$first->id.']"', $html);
        $this->assertStringContainsString('name="match_refs['.$second->id.']"', $html);
        $this->assertStringContainsString('value="'.$first->id.'"', $html);
        $this->assertStringContainsString('value="'.$second->id.'"', $html);
        $this->assertStringContainsString('expense_category:'.$transport->id, $html);
        $this->assertStringContainsString(route('treasury.bank.imports.match-bulk', $import, false), $html);
        $this->assertStringContainsString('bank-line__match-select', $html);
        $this->assertStringContainsString('data-line-id="'.$first->id.'"', $html);
        $this->assertStringContainsString('box.checked = true', $html);
    }

    public function test_choosing_a_match_checks_the_row_in_the_page_script(): void
    {
        $context = $this->makeBankContext();
        $import = $this->makeImport($context);
        $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-15',
            'label' => 'CB PEAGE',
            'debit' => 18.40,
            'credit' => 0,
            'amount' => -18.40,
            'row_index' => 1,
        ]);

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $this->assertMatchesRegularExpression(
            '/bank-line__match-select[\s\S]*addEventListener\([\'"]change[\'"][\s\S]*box\.checked = true/s',
            $html
        );
        $this->assertStringContainsString('if (!select.value)', $html);
    }

    public function test_bulk_match_points_selected_lines_with_the_same_category(): void
    {
        $context = $this->makeBankContext();
        $transport = ExpenseCategory::create([
            'company_id' => $context['company']->id,
            'name' => 'Transport',
            'sort_order' => 0,
        ]);
        $import = $this->makeImport($context);
        $first = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-15',
            'label' => 'CB PEAGE 1',
            'debit' => 18.40,
            'credit' => 0,
            'amount' => -18.40,
            'row_index' => 1,
        ]);
        $second = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-16',
            'label' => 'CB PEAGE 2',
            'debit' => 12,
            'credit' => 0,
            'amount' => -12,
            'row_index' => 2,
        ]);
        $unselected = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-17',
            'label' => 'CB PEAGE 3',
            'debit' => 9,
            'credit' => 0,
            'amount' => -9,
            'row_index' => 3,
        ]);

        $this->actingAs($context['admin'])
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match-bulk', $import), [
                'line_ids' => [$first->id, $second->id],
                'match_refs' => [
                    $first->id => 'expense_category:'.$transport->id,
                    $second->id => 'expense_category:'.$transport->id,
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success', trans_choice('messages.bank_match_bulk_success', 2, ['count' => 2]));

        $this->assertTrue($first->fresh()->isReconciled());
        $this->assertTrue($second->fresh()->isReconciled());
        $this->assertFalse($unselected->fresh()->isReconciled());
        $this->assertSame(2, BankReconciliation::query()->where('reconcilable_type', ExpenseCategory::class)->count());
    }

    public function test_bulk_match_points_selected_lines_with_different_categories(): void
    {
        $context = $this->makeBankContext();
        $transport = ExpenseCategory::create([
            'company_id' => $context['company']->id,
            'name' => 'Transport',
            'sort_order' => 0,
        ]);
        $telecom = ExpenseCategory::create([
            'company_id' => $context['company']->id,
            'name' => 'Télécommunications',
            'sort_order' => 1,
        ]);
        $import = $this->makeImport($context);
        $peage = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-15',
            'label' => 'CB PEAGE AUTOROUTES',
            'debit' => 18.40,
            'credit' => 0,
            'amount' => -18.40,
            'row_index' => 1,
        ]);
        $orange = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-10',
            'label' => 'CB ORANGE TELECOM',
            'debit' => 39.90,
            'credit' => 0,
            'amount' => -39.90,
            'row_index' => 2,
        ]);
        $unselected = $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-12',
            'label' => 'CB SFR FORFAIT',
            'debit' => 19.99,
            'credit' => 0,
            'amount' => -19.99,
            'row_index' => 3,
        ]);

        $this->actingAs($context['admin'])
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match-bulk', $import), [
                'line_ids' => [$peage->id, $orange->id],
                'match_refs' => [
                    $peage->id => 'expense_category:'.$transport->id,
                    $orange->id => 'expense_category:'.$telecom->id,
                    $unselected->id => 'expense_category:'.$telecom->id,
                ],
            ])
            ->assertRedirect()
            ->assertSessionHas('success', trans_choice('messages.bank_match_bulk_success', 2, ['count' => 2]));

        $this->assertDatabaseHas('bank_reconciliations', [
            'bank_statement_line_id' => $peage->id,
            'reconcilable_type' => ExpenseCategory::class,
            'reconcilable_id' => $transport->id,
        ]);
        $this->assertDatabaseHas('bank_reconciliations', [
            'bank_statement_line_id' => $orange->id,
            'reconcilable_type' => ExpenseCategory::class,
            'reconcilable_id' => $telecom->id,
        ]);
        $this->assertTrue($peage->fresh()->isReconciled());
        $this->assertTrue($orange->fresh()->isReconciled());
        $this->assertFalse($unselected->fresh()->isReconciled());
    }

    public function test_bulk_match_requires_selected_lines(): void
    {
        $context = $this->makeBankContext();
        $transport = ExpenseCategory::create([
            'company_id' => $context['company']->id,
            'name' => 'Transport',
            'sort_order' => 0,
        ]);
        $import = $this->makeImport($context);
        $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-15',
            'label' => 'CB PEAGE',
            'debit' => 18.40,
            'credit' => 0,
            'amount' => -18.40,
            'row_index' => 1,
        ]);

        $this->actingAs($context['admin'])
            ->from(route('treasury.bank.imports.show', $import))
            ->post(route('treasury.bank.imports.match-bulk', $import), [
                'match_refs' => ['1' => 'expense_category:'.$transport->id],
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('line_ids');
    }

    public function test_debit_line_dropdown_hides_credit_categories(): void
    {
        $context = $this->makeBankContext();
        $toll = ExpenseCategory::create([
            'company_id' => $context['company']->id,
            'name' => 'Péage',
            'sort_order' => 0,
        ]);
        $incoming = ExpenseCategory::create([
            'company_id' => $context['company']->id,
            'name' => 'Virements clients',
            'is_credit' => true,
            'sort_order' => 1,
        ]);
        $import = $this->makeImport($context);
        $this->makeLine($import, $context['account'], [
            'operation_date' => '2026-04-15',
            'label' => 'CB PEAGE',
            'debit' => 18.40,
            'credit' => 0,
            'amount' => -18.40,
            'row_index' => 1,
        ]);

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('expense_category:'.$toll->id, $html);
        $this->assertStringNotContainsString('expense_category:'.$incoming->id, $html);
        $this->assertStringContainsString('Catégories (débit)', $html);
        $this->assertStringNotContainsString('Catégories (crédit)', $html);
    }

    /**
     * @return array{admin: User, company: Company, school: School, bank: Bank, account: BankAccount}
     */
    private function makeBankContext(string $companyName = 'XDM Consulting', string $prefix = 'XDM'): array
    {
        $company = Company::factory()->create([
            'name' => $companyName,
            'bill_prefix' => $prefix,
        ]);

        $admin = User::factory()->create([
            'company_id' => $company->id,
            'status_id' => Status::ADMIN,
            'mode' => 'Edit',
            'password' => 'password',
        ]);

        $school = School::query()->create([
            'name' => 'Client '.$prefix,
            'code' => $prefix.'1',
            'company_id' => $company->id,
        ]);

        $bank = Bank::create([
            'company_id' => $company->id,
            'name' => 'Crédit Agricole '.$prefix,
        ]);

        $account = BankAccount::create([
            'bank_id' => $bank->id,
            'company_id' => $company->id,
            'account_number' => '000'.$company->id,
            'label' => 'Compte principal',
            'active' => true,
        ]);

        return compact('admin', 'company', 'school', 'bank', 'account');
    }

    private function makeImport(array $context): BankStatementImport
    {
        return BankStatementImport::create([
            'company_id' => $context['company']->id,
            'bank_account_id' => $context['account']->id,
            'user_id' => $context['admin']->id,
            'file_name' => 'releve-avril.xlsx',
            'account_number' => $context['account']->account_number,
            'account_label' => $context['account']->label,
            'period_start' => '2026-04-01',
            'period_end' => '2026-04-30',
            'lines_count' => 0,
        ]);
    }

    /**
     * @param  array{operation_date: string, label: string, debit: float, credit: float, amount: float, row_index: int}  $attrs
     */
    private function makeLine(BankStatementImport $import, BankAccount $account, array $attrs): BankStatementLine
    {
        $line = BankStatementLine::create([
            'bank_statement_import_id' => $import->id,
            'bank_account_id' => $account->id,
            'company_id' => $import->company_id,
            'operation_date' => $attrs['operation_date'],
            'label' => $attrs['label'],
            'debit' => $attrs['debit'],
            'credit' => $attrs['credit'],
            'amount' => $attrs['amount'],
            'line_hash' => hash('sha256', implode('|', [
                $attrs['operation_date'],
                $attrs['label'],
                $attrs['row_index'],
            ])),
            'row_index' => $attrs['row_index'],
        ]);

        $import->increment('lines_count');

        return $line;
    }

    /**
     * @param  array<int, array{label: string, amount: float, category?: string}>  $lines
     */
    private function makeValidatedReport(int $companyId, array $lines, int $month = 4, int $year = 2026): ExpenseReport
    {
        $report = ExpenseReport::create([
            'company_id' => $companyId,
            'year' => $year,
            'month' => $month,
            'status' => 'validated',
            'submitted_at' => sprintf('%d-%02d-20', $year, $month),
        ]);

        foreach ($lines as $line) {
            Expense::create([
                'company_id' => $companyId,
                'expense_report_id' => $report->id,
                'expense_date' => sprintf('%d-%02d-12', $year, $month),
                'label' => $line['label'],
                'amount' => $line['amount'],
                'tax_amount' => 20,
                'category' => isset($line['category'])
                    ? ExpenseCategory::rememberForCompany($companyId, $line['category'])
                    : null,
            ]);
        }

        return $report->fresh();
    }

    private function makeStandaloneExpense(int $companyId, string $label, float $amount, ?string $category = null): Expense
    {
        return Expense::create([
            'company_id' => $companyId,
            'expense_date' => '2026-04-08',
            'label' => $label,
            'amount' => $amount,
            'tax_amount' => 20,
            'category' => $category !== null
                ? ExpenseCategory::rememberForCompany($companyId, $category)
                : null,
        ]);
    }

    private function expectedReportDropdownLabel(ExpenseReport $report, float $amount): string
    {
        return __('messages.bank_match_expense_report', [
            'period' => $report->periodLabel(),
        ]).' — '.\App\Support\Money::format($amount);
    }

    private function expectedExpenseDropdownLabel(Expense $expense): string
    {
        $label = $expense->label;
        if (filled($expense->category)) {
            $label .= ' ('.$expense->category.')';
        }

        return $label.' — '.\App\Support\Money::format($expense->amount);
    }
}
