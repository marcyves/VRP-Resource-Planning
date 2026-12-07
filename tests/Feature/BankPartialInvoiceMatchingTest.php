<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankStatementLine;
use App\Models\Company;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\School;
use App\Models\Status;
use App\Models\User;
use App\Services\BankStatement\BankReconciliationService;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BankPartialInvoiceMatchingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
    }

    public function test_partial_invoice_match_shows_remaining_amount(): void
    {
        $context = $this->makeCreditContext(1500);
        $first = $this->makeInvoice($context, 'PART001', 500);
        $this->makeInvoice($context, 'PART002', 1000);
        $this->makeInvoice($context, 'PART003', 2000);

        $this->actingAs($context['admin'])
            ->from(route('treasury.bank.imports.show', $context['import']))
            ->post(route('treasury.bank.imports.match', [$context['import'], $context['line']]), [
                'match_ref' => 'invoice:'.$first->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', __('messages.bank_match_partial_success', [
                'amount' => number_format(1000, 2, ',', ' '),
            ]));

        $line = $context['line']->fresh(['reconciliations']);
        $this->assertTrue($line->isPartiallyReconciled());
        $this->assertFalse($line->isReconciled());
        $this->assertEqualsWithDelta(1000.0, $line->remainingAmount(), 0.02);
        $this->assertNotNull($first->fresh()->paid_at);

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $context['import']))
            ->assertOk()
            ->assertSee(__('messages.bank_match_partial'), false)
            ->assertSee(__('messages.bank_match_remaining', [
                'amount' => number_format(1000, 2, ',', ' '),
            ]), false)
            ->assertSee('bank-line__remaining-icon', false)
            ->assertSee('PART001', false)
            ->assertSee('PART002', false)
            ->assertDontSee('PART003', false)
            ->getContent();

        $this->assertStringContainsString('var(--rune-duotone-primary', $html);
        $this->assertStringContainsString('treasury-status--partial', $html);
        $this->assertStringContainsString('bank-line--partial', $html);
    }

    public function test_second_invoice_can_finish_remaining_amount(): void
    {
        $context = $this->makeCreditContext(1500);
        $first = $this->makeInvoice($context, 'PART001', 500);
        $second = $this->makeInvoice($context, 'PART002', 1000);
        $this->makeInvoice($context, 'PART003', 2000);

        $service = app(BankReconciliationService::class);
        $service->match($context['line'], 'invoice', $first->id, $context['company']->id);

        $this->actingAs($context['admin'])
            ->post(route('treasury.bank.imports.match', [$context['import'], $context['line']]), [
                'match_ref' => 'invoice:'.$second->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', __('messages.bank_match_success'));

        $line = $context['line']->fresh(['reconciliations']);
        $this->assertTrue($line->isReconciled());
        $this->assertFalse($line->isPartiallyReconciled());
        $this->assertEqualsWithDelta(0.0, $line->remainingAmount(), 0.02);
        $this->assertSame(2, $line->reconciliations->count());
    }

    public function test_grouped_invoices_may_leave_a_remainder(): void
    {
        $context = $this->makeCreditContext(1500);
        $first = $this->makeInvoice($context, 'PART001', 500);
        $second = $this->makeInvoice($context, 'PART002', 700);
        $this->makeInvoice($context, 'PART003', 300);

        $this->actingAs($context['admin'])
            ->post(route('treasury.bank.imports.match', [$context['import'], $context['line']]), [
                'match_ref' => 'invoices:'.$first->id.','.$second->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', __('messages.bank_match_partial_success', [
                'amount' => number_format(300, 2, ',', ' '),
            ]));

        $line = $context['line']->fresh(['reconciliations']);
        $this->assertTrue($line->isPartiallyReconciled());
        $this->assertEqualsWithDelta(300.0, $line->remainingAmount(), 0.02);
        $this->assertSame(2, $line->reconciliations->count());
    }

    public function test_exact_grouped_payment_still_fully_matches(): void
    {
        $context = $this->makeCreditContext(1500);
        $first = $this->makeInvoice($context, 'PART001', 500);
        $second = $this->makeInvoice($context, 'PART002', 700);
        $third = $this->makeInvoice($context, 'PART003', 300);

        $this->actingAs($context['admin'])
            ->post(route('treasury.bank.imports.match', [$context['import'], $context['line']]), [
                'match_ref' => 'invoices:'.$first->id.','.$second->id.','.$third->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', __('messages.bank_match_invoices_success', [
                'count' => 3,
            ]));

        $this->assertTrue($context['line']->fresh(['reconciliations'])->isReconciled());
    }

    public function test_invoice_larger_than_remaining_is_rejected(): void
    {
        $context = $this->makeCreditContext(1500);
        $first = $this->makeInvoice($context, 'PART001', 500);
        $oversized = $this->makeInvoice($context, 'PART003', 2000);

        app(BankReconciliationService::class)
            ->match($context['line'], 'invoice', $first->id, $context['company']->id);

        $this->actingAs($context['admin'])
            ->from(route('treasury.bank.imports.show', $context['import']))
            ->post(route('treasury.bank.imports.match', [$context['import'], $context['line']]), [
                'match_ref' => 'invoice:'.$oversized->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('danger', __('messages.bank_match_amount_exceeds_remaining', [
                'amount' => number_format(1000, 2, ',', ' '),
            ]));

        $this->assertNull($oversized->fresh()->bankReconciliation);
        $this->assertEqualsWithDelta(1000.0, $context['line']->fresh()->remainingAmount(), 0.02);
    }

    public function test_partial_match_stays_on_the_same_client(): void
    {
        $context = $this->makeCreditContext(1500);
        $first = $this->makeInvoice($context, 'PART001', 500);
        $otherSchool = School::query()->create([
            'name' => 'Autre client',
            'code' => 'AUT1',
            'company_id' => $context['company']->id,
        ]);
        $otherInvoice = Invoice::create([
            'id' => 'OTHER01',
            'description' => 'Autre client',
            'bill_date' => '2026-04-02',
            'amount' => 1000,
            'company_id' => $context['company']->id,
            'school_id' => $otherSchool->id,
        ]);

        app(BankReconciliationService::class)
            ->match($context['line'], 'invoice', $first->id, $context['company']->id);

        $this->actingAs($context['admin'])
            ->from(route('treasury.bank.imports.show', $context['import']))
            ->post(route('treasury.bank.imports.match', [$context['import'], $context['line']]), [
                'match_ref' => 'invoice:'.$otherInvoice->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('danger', __('messages.bank_match_invoices_same_client'));
    }

    public function test_cannot_match_another_company_invoice(): void
    {
        $context = $this->makeCreditContext(1500);
        $this->makeInvoice($context, 'PART001', 500);

        $other = $this->makeCreditContext(800, 'Autre Co', 'OTH');
        $foreign = $this->makeInvoice($other, 'FORN001', 500);

        $this->actingAs($context['admin'])
            ->from(route('treasury.bank.imports.show', $context['import']))
            ->post(route('treasury.bank.imports.match', [$context['import'], $context['line']]), [
                'match_ref' => 'invoice:'.$foreign->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('danger');

        $this->assertNull($foreign->fresh()->bankReconciliation);
        $this->assertFalse($context['line']->fresh()->isPartiallyReconciled());
    }

    public function test_unreconciled_filter_includes_partial_lines(): void
    {
        $context = $this->makeCreditContext(1500);
        $first = $this->makeInvoice($context, 'PART001', 500);

        app(BankReconciliationService::class)
            ->match($context['line'], 'invoice', $first->id, $context['company']->id);

        $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', [
                'import' => $context['import'],
                'reconciled' => 'unreconciled',
            ]))
            ->assertOk()
            ->assertSee('VIR CLIENT GROUPE', false)
            ->assertSee(__('messages.bank_match_partial'), false);

        $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', [
                'import' => $context['import'],
                'reconciled' => 'reconciled',
            ]))
            ->assertOk()
            ->assertDontSee('VIR CLIENT GROUPE', false);
    }

    public function test_debit_expense_match_still_covers_the_whole_line(): void
    {
        $context = $this->makeDebitContext(54.20);
        $expense = Expense::create([
            'company_id' => $context['company']->id,
            'expense_date' => '2026-04-10',
            'label' => 'Abonnement logiciel',
            'amount' => 54.20,
            'tax_amount' => 20,
        ]);

        $this->actingAs($context['admin'])
            ->post(route('treasury.bank.imports.match', [$context['import'], $context['line']]), [
                'match_ref' => 'expense:'.$expense->id,
            ])
            ->assertRedirect()
            ->assertSessionHas('success', __('messages.bank_match_success'));

        $line = $context['line']->fresh(['reconciliations']);
        $this->assertTrue($line->isReconciled());
        $this->assertEqualsWithDelta(0.0, $line->remainingAmount(), 0.02);
    }

    /**
     * @return array{admin: User, company: Company, school: School, import: BankStatementImport, line: BankStatementLine}
     */
    private function makeCreditContext(float $credit, string $companyName = 'Atelier Pointage', string $prefix = 'PRT'): array
    {
        return $this->makeStatementContext($credit, 0, 'VIR CLIENT GROUPE', $companyName, $prefix);
    }

    /**
     * @return array{admin: User, company: Company, school: School, import: BankStatementImport, line: BankStatementLine}
     */
    private function makeDebitContext(float $debit): array
    {
        return $this->makeStatementContext(0, $debit, 'CB LOGICIEL');
    }

    /**
     * @return array{admin: User, company: Company, school: School, import: BankStatementImport, line: BankStatementLine}
     */
    private function makeStatementContext(
        float $credit,
        float $debit,
        string $label,
        string $companyName = 'Atelier Pointage',
        string $prefix = 'PRT',
    ): array {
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
            'name' => 'Client Groupé '.$prefix,
            'code' => $prefix.'1',
            'company_id' => $company->id,
        ]);

        $bank = Bank::create([
            'company_id' => $company->id,
            'name' => 'CA '.$prefix,
        ]);
        $account = BankAccount::create([
            'bank_id' => $bank->id,
            'company_id' => $company->id,
            'account_number' => '999'.$prefix,
            'label' => 'Compte courant',
        ]);
        $import = BankStatementImport::create([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
            'user_id' => $admin->id,
            'file_name' => 'releve-'.$prefix.'.xlsx',
            'lines_count' => 1,
        ]);

        $amount = $credit > 0 ? $credit : -$debit;
        $line = BankStatementLine::create([
            'bank_statement_import_id' => $import->id,
            'bank_account_id' => $account->id,
            'company_id' => $company->id,
            'operation_date' => '2026-04-15',
            'label' => $label,
            'debit' => $debit,
            'credit' => $credit,
            'amount' => $amount,
            'line_hash' => hash('sha256', $label.'|'.$prefix.'|'.$amount),
            'row_index' => 1,
        ]);

        return [
            'admin' => $admin,
            'company' => $company,
            'school' => $school,
            'import' => $import,
            'line' => $line,
        ];
    }

    private function makeInvoice(array $context, string $id, float $amount): Invoice
    {
        return Invoice::create([
            'id' => $id,
            'description' => 'Facture '.$id,
            'bill_date' => '2026-04-01',
            'amount' => $amount,
            'company_id' => $context['company']->id,
            'school_id' => $context['school']->id,
        ]);
    }
}
