<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\Company;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class BankImportOnCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
        app()->setLocale('fr');
    }

    public function test_bank_page_shows_import_on_each_account_card_instead_of_a_global_panel(): void
    {
        [$admin, $bank, $current, $other] = $this->makeBankWithAccounts();

        $html = $this->actingAs($admin)
            ->get(route('treasury.bank.index', ['bank' => $bank->id]))
            ->assertOk()
            ->assertSee(__('messages.bank_import_title'), false)
            ->assertSee(__('messages.bank_import_action'), false)
            ->assertSee(route('treasury.bank.import'), false)
            ->assertDontSee('id="bank-import-panel"', false)
            ->assertDontSee('id="bank_account_id"', false)
            ->getContent();

        $this->assertSame(2, substr_count($html, 'bank-account-card__import-toggle'));
        $this->assertStringContainsString('name="bank_account_id" value="'.$current->id.'"', $html);
        $this->assertStringContainsString('name="bank_account_id" value="'.$other->id.'"', $html);
        $this->assertStringContainsString('id="statement_file_'.$current->id.'"', $html);
        $this->assertStringContainsString('id="statement_file_'.$other->id.'"', $html);
        $this->assertStringContainsString('var(--rune-duotone-primary', $html);
        $this->assertStringContainsString('bank-account-card--add', $html);
        $this->assertStringContainsString('id="bank-account-add-dialog"', $html);
        $this->assertStringContainsString('bank-account-card__billing-btn', $html);
        $this->assertStringNotContainsString('id="bank-billing-panel"', $html);
    }

    public function test_browse_mode_hides_the_per_card_import(): void
    {
        [$admin, $bank] = $this->makeBankWithAccounts();
        $admin->update(['mode' => 'Browse']);

        $html = $this->actingAs($admin->fresh())
            ->get(route('treasury.bank.index', ['bank' => $bank->id]))
            ->assertOk()
            ->assertDontSee(__('messages.bank_import_action'), false)
            ->getContent();

        $this->assertStringNotContainsString('bank-account-card__import', $html);
        $this->assertStringNotContainsString('id="bank-import-panel"', $html);
        $this->assertStringNotContainsString(route('treasury.bank.import'), $html);
    }

    public function test_missing_statement_file_reopens_that_account_import(): void
    {
        [$admin, $bank, $current, $other] = $this->makeBankWithAccounts();

        $html = $this->actingAs($admin)
            ->from(route('treasury.bank.index', ['bank' => $bank->id]))
            ->followingRedirects()
            ->post(route('treasury.bank.import'), [
                'bank_account_id' => $other->id,
            ])
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('id="statement_file_'.$other->id.'"', $html);
        $this->assertMatchesRegularExpression(
            '/bank-account-card__import"[^>]*x-data="\{ open: true \}"/',
            $html
        );
        $this->assertGreaterThanOrEqual(1, substr_count($html, 'x-data="{ open: false }"'));
        $this->assertStringNotContainsString('id="bank-import-panel"', $html);
        $this->assertStringContainsString('name="bank_account_id" value="'.$current->id.'"', $html);
    }

    public function test_cannot_import_onto_another_company_account(): void
    {
        [$admin] = $this->makeBankWithAccounts();
        $foreign = $this->makeForeignAccount();

        $this->actingAs($admin)
            ->from(route('treasury.bank.index'))
            ->post(route('treasury.bank.import'), [
                'bank_account_id' => $foreign->id,
                'statement_file' => UploadedFile::fake()->create('releve.xlsx', 20, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'),
            ])
            ->assertSessionHasErrors('bank_account_id');
    }

    /**
     * @return array{0: User, 1: Bank, 2: BankAccount, 3: BankAccount}
     */
    private function makeBankWithAccounts(): array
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

        $current = BankAccount::create([
            'bank_id' => $bank->id,
            'company_id' => $company->id,
            'account_number' => '111111',
            'label' => 'Compte courant',
        ]);
        $other = BankAccount::create([
            'bank_id' => $bank->id,
            'company_id' => $company->id,
            'account_number' => '222222',
            'label' => 'Livret',
        ]);

        $company->update(['billing_bank_account_id' => $current->id]);

        return [$admin, $bank, $current, $other];
    }

    private function makeForeignAccount(): BankAccount
    {
        $company = Company::factory()->create();
        $bank = Bank::create([
            'company_id' => $company->id,
            'name' => 'Banque étrangère',
        ]);

        return BankAccount::create([
            'bank_id' => $bank->id,
            'company_id' => $company->id,
            'account_number' => '999999',
            'label' => 'Compte tiers',
        ]);
    }
}
