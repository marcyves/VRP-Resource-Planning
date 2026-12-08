<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankStatementLine;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\School;
use App\Models\Status;
use App\Models\User;
use App\Services\BankStatement\BankReconciliationService;
use Carbon\Carbon;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BankMatchingInvoicePeriodTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
        $this->app->setLocale('fr');
        Carbon::setTestNow(Carbon::parse('2026-12-08 12:00:00'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_dropdown_lists_current_year_and_previous_december_only(): void
    {
        $context = $this->makeCreditContext(1500);

        $this->makeInvoice($context, 'CUR2601', 500, '2026-04-01');
        $this->makeInvoice($context, 'DEC2501', 700, '2025-12-15');
        $this->makeInvoice($context, 'DEC2500', 200, '2025-12-01');
        $this->makeInvoice($context, 'NOV2501', 800, '2025-11-30');
        $this->makeInvoice($context, 'OLD2401', 1500, '2024-12-20');
        $this->makeInvoice($context, 'NUL2601', 400, null);

        $other = $this->makeCreditContext(1500, 'Autre Co', 'OTH');
        $this->makeInvoice($other, 'OTH2601', 500, '2026-04-02');

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $context['import']))
            ->assertOk()
            ->assertSee('Choisir un élément…', false)
            ->assertSee(__('messages.invoices'), false)
            ->getContent();

        $this->assertStringContainsString('value="invoice:CUR2601"', $html);
        $this->assertStringContainsString('value="invoice:DEC2501"', $html);
        $this->assertStringContainsString('value="invoice:DEC2500"', $html);
        $this->assertStringNotContainsString('value="invoice:NOV2501"', $html);
        $this->assertStringNotContainsString('value="invoice:OLD2401"', $html);
        $this->assertStringNotContainsString('value="invoice:NUL2601"', $html);
        $this->assertStringNotContainsString('value="invoice:OTH2601"', $html);
    }

    public function test_candidates_keep_company_scope_and_period_bounds(): void
    {
        $context = $this->makeCreditContext(1500);
        $this->makeInvoice($context, 'CUR2601', 500, '2026-04-01');
        $this->makeInvoice($context, 'DEC2501', 700, '2025-12-15');
        $this->makeInvoice($context, 'NOV2501', 800, '2025-11-30');
        $this->makeInvoice($context, 'OLD2401', 1500, '2024-06-01');

        $other = $this->makeCreditContext(800, 'Autre Co', 'OTH');
        $this->makeInvoice($other, 'OTH2601', 500, '2026-04-02');

        $candidates = app(BankReconciliationService::class)
            ->matchCandidates($context['line'], $context['company']->id);

        $ids = $candidates['invoices']->pluck('id')->all();

        $this->assertEqualsCanonicalizing(['CUR2601', 'DEC2501'], $ids);
        $this->assertSame($context['company']->id, $candidates['invoices']->first()->company_id);
    }

    public function test_grouped_options_omit_invoices_older_than_previous_december(): void
    {
        $context = $this->makeCreditContext(800);
        $this->makeInvoice($context, 'DEC2501', 400, '2025-12-10');
        $this->makeInvoice($context, 'DEC2502', 400, '2025-12-20');
        $this->makeInvoice($context, 'NOV2501', 400, '2025-11-10');
        $this->makeInvoice($context, 'NOV2502', 400, '2025-11-20');

        $html = $this->actingAs($context['admin'])
            ->get(route('treasury.bank.imports.show', $context['import']))
            ->assertOk()
            ->assertSee('Paiement groupé (même client)', false)
            ->getContent();

        $this->assertStringContainsString('value="invoices:DEC2501,DEC2502"', $html);
        $this->assertStringNotContainsString('NOV2501', $html);
        $this->assertStringNotContainsString('NOV2502', $html);

        $candidates = app(BankReconciliationService::class)
            ->matchCandidates($context['line']->fresh(), $context['company']->id);

        $groupIds = $candidates['invoice_groups']
            ->map(fn ($group) => $group->invoices->pluck('id')->sort()->values()->all())
            ->all();

        $this->assertContains(['DEC2501', 'DEC2502'], $groupIds);
        foreach ($groupIds as $ids) {
            $this->assertNotContains('NOV2501', $ids);
            $this->assertNotContains('NOV2502', $ids);
        }
    }

    /**
     * @return array{admin: User, company: Company, school: School, import: BankStatementImport, line: BankStatementLine}
     */
    private function makeCreditContext(float $credit, string $companyName = 'Atelier Pointage', string $prefix = 'PER'): array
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
            'name' => 'Client Période '.$prefix,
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
            'account_number' => '888'.$prefix,
            'label' => 'Compte courant',
        ]);
        $import = BankStatementImport::create([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
            'user_id' => $admin->id,
            'file_name' => 'releve-'.$prefix.'.xlsx',
            'lines_count' => 1,
        ]);

        $line = BankStatementLine::create([
            'bank_statement_import_id' => $import->id,
            'bank_account_id' => $account->id,
            'company_id' => $company->id,
            'operation_date' => '2026-04-15',
            'label' => 'VIR CLIENT PERIODE',
            'debit' => 0,
            'credit' => $credit,
            'amount' => $credit,
            'line_hash' => hash('sha256', 'VIR CLIENT PERIODE|'.$prefix.'|'.$credit),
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

    private function makeInvoice(array $context, string $id, float $amount, ?string $billDate): Invoice
    {
        return Invoice::create([
            'id' => $id,
            'description' => 'Facture '.$id,
            'bill_date' => $billDate,
            'amount' => $amount,
            'company_id' => $context['company']->id,
            'school_id' => $context['school']->id,
        ]);
    }
}
