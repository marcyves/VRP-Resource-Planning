<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\BankStatementImport;
use App\Models\BankStatementLine;
use App\Models\Company;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BankNoDeleteStatementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
        app()->setLocale('fr');
    }

    public function test_statement_show_has_no_delete_statement_button_in_edit_mode(): void
    {
        [$admin, $import] = $this->makeImport();

        $html = $this->actingAs($admin)
            ->get(route('treasury.bank.imports.show', $import))
            ->assertOk()
            ->assertSee(__('messages.back_to_imports'), false)
            ->assertDontSee(__('messages.bank_import_delete'), false)
            ->assertDontSee(__('messages.bank_import_delete_confirm'), false)
            ->getContent();

        $this->assertFalse(
            $this->htmlHasPostFormTo($html, route('treasury.bank.imports.destroy', $import)),
            'The statement show page must not post a delete of the import.'
        );
        $this->assertStringContainsString(route('treasury.bank.index', ['bank' => $import->bankAccount->bank_id]), $html);
    }

    public function test_imports_list_still_offers_statement_delete(): void
    {
        [$admin, $import, $bank] = $this->makeImport();

        $html = $this->actingAs($admin)
            ->get(route('treasury.bank.index', ['bank' => $bank->id]))
            ->assertOk()
            ->assertSee(__('messages.delete'), false)
            ->getContent();

        $this->assertTrue(
            $this->htmlHasPostFormTo($html, route('treasury.bank.imports.destroy', $import)),
            'The imports list must keep a delete form for the statement.'
        );
    }

    public function test_statement_can_still_be_deleted_from_the_imports_list_action(): void
    {
        [$admin, $import] = $this->makeImport();

        $this->actingAs($admin)
            ->from(route('treasury.bank.index'))
            ->delete(route('treasury.bank.imports.destroy', $import))
            ->assertRedirect(route('treasury.bank.index', ['bank' => $import->bankAccount->bank_id]));

        $this->assertDatabaseMissing('bank_statement_imports', ['id' => $import->id]);
        $this->assertDatabaseMissing('bank_statement_lines', [
            'bank_statement_import_id' => $import->id,
        ]);
    }

    private function htmlHasPostFormTo(string $html, string $url): bool
    {
        $quoted = preg_quote(e($url), '/');

        return (bool) preg_match(
            '/<form\b(?=[^>]*\bmethod="post")(?=[^>]*\baction="'.$quoted.'")[^>]*>/i',
            $html
        );
    }

    /**
     * @return array{0: User, 1: BankStatementImport, 2: Bank}
     */
    private function makeImport(): array
    {
        $company = Company::factory()->create();
        $admin = User::factory()->create([
            'company_id' => $company->id,
            'status_id' => Status::ADMIN,
            'mode' => 'Edit',
        ]);

        $bank = Bank::create([
            'company_id' => $company->id,
            'name' => 'Crédit Agricole',
        ]);

        $account = BankAccount::create([
            'bank_id' => $bank->id,
            'company_id' => $company->id,
            'account_number' => '111111',
            'label' => 'Compte courant',
            'active' => true,
        ]);

        $import = BankStatementImport::create([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
            'user_id' => $admin->id,
            'file_name' => 'releve-avril.xlsx',
            'account_number' => $account->account_number,
            'account_label' => $account->label,
            'period_start' => '2026-04-01',
            'period_end' => '2026-04-30',
            'lines_count' => 1,
        ]);

        BankStatementLine::create([
            'bank_statement_import_id' => $import->id,
            'bank_account_id' => $account->id,
            'company_id' => $company->id,
            'operation_date' => '2026-04-15',
            'label' => 'CB PEAGE',
            'debit' => 12.50,
            'credit' => 0,
            'amount' => -12.50,
            'line_hash' => hash('sha256', 'CB PEAGE|111111|-12.50'),
            'row_index' => 1,
        ]);

        return [$admin, $import, $bank];
    }
}
