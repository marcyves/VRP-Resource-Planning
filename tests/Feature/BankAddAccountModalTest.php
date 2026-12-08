<?php

namespace Tests\Feature;

use App\Models\Bank;
use App\Models\BankAccount;
use App\Models\Company;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BankAddAccountModalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
        app()->setLocale('fr');
    }

    public function test_bank_page_shows_add_account_card_and_modal_instead_of_inline_form(): void
    {
        [$admin, $bank] = $this->makeBankWithAccount();

        $html = $this->actingAs($admin)
            ->get(route('treasury.bank.index', ['bank' => $bank->id]))
            ->assertOk()
            ->assertSee(__('messages.bank_account_add'), false)
            ->assertSee(route('treasury.bank.accounts.store'), false)
            ->assertDontSee('id="bank-account-panel"', false)
            ->assertDontSee('id="bank-billing-panel"', false)
            ->assertDontSee('id="bank-import-panel"', false)
            ->getContent();

        $this->assertStringContainsString('id="bank-account-add-dialog"', $html);
        $this->assertStringContainsString('bank-account-card--add', $html);
        $this->assertStringContainsString('data-bank-dialog-open="bank-account-add-dialog"', $html);
        $this->assertStringContainsString('name="account_form"', $html);
        $this->assertStringContainsString('var(--rune-duotone-primary', $html);
        $this->assertStringNotContainsString('id="bank-account-panel"', $html);
        $this->assertSame(1, substr_count($html, 'id="bank-account-add-dialog"'));
    }

    public function test_add_account_card_is_shown_when_the_bank_has_no_accounts(): void
    {
        [$admin, $bank] = $this->makeBank();

        $html = $this->actingAs($admin)
            ->get(route('treasury.bank.index', ['bank' => $bank->id]))
            ->assertOk()
            ->assertDontSee(__('messages.bank_no_accounts'), false)
            ->getContent();

        $this->assertStringContainsString('bank-account-card--add', $html);
        $this->assertStringContainsString('id="bank-account-add-dialog"', $html);
    }

    public function test_browse_mode_hides_the_add_account_card_and_modal(): void
    {
        [$admin, $bank] = $this->makeBankWithAccount();
        $admin->update(['mode' => 'Browse']);

        $html = $this->actingAs($admin->fresh())
            ->get(route('treasury.bank.index', ['bank' => $bank->id]))
            ->assertOk()
            ->assertDontSee(__('messages.bank_account_add'), false)
            ->getContent();

        $this->assertStringNotContainsString('bank-account-card--add', $html);
        $this->assertStringNotContainsString('id="bank-account-add-dialog"', $html);
        $this->assertStringNotContainsString('id="bank-account-panel"', $html);
    }

    public function test_can_create_an_account_and_stay_on_the_bank_page(): void
    {
        [$admin, $bank] = $this->makeBankWithAccount();

        $this->actingAs($admin)
            ->from(route('treasury.bank.index', ['bank' => $bank->id]))
            ->post(route('treasury.bank.accounts.store'), [
                'bank_id' => $bank->id,
                'account_form' => 'create',
                'account_number' => '333333',
                'label' => 'Livret A',
                'opening_date' => '2026-01-15',
                'opening_amount' => '250.50',
                'iban' => 'FR7633333333333333333333333',
            ])
            ->assertRedirect(route('treasury.bank.index', ['bank' => $bank->id]))
            ->assertSessionHas('success', __('messages.bank_account_created'));

        $this->assertDatabaseHas('bank_accounts', [
            'bank_id' => $bank->id,
            'company_id' => $admin->company_id,
            'account_number' => '333333',
            'label' => 'Livret A',
        ]);

        $html = $this->actingAs($admin)
            ->get(route('treasury.bank.index', ['bank' => $bank->id]))
            ->assertOk()
            ->assertSee('Livret A', false)
            ->assertSee('333333', false)
            ->getContent();

        $this->assertStringContainsString('bank-account-card--add', $html);
        $this->assertStringNotContainsString('id="bank-account-panel"', $html);
    }

    public function test_validation_errors_reopen_the_add_account_modal(): void
    {
        [$admin, $bank] = $this->makeBankWithAccount();

        $html = $this->actingAs($admin)
            ->from(route('treasury.bank.index', ['bank' => $bank->id]))
            ->followingRedirects()
            ->post(route('treasury.bank.accounts.store'), [
                'bank_id' => $bank->id,
                'account_form' => 'create',
                'account_number' => '',
                'label' => 'Sans numéro',
            ])
            ->assertOk()
            ->assertSee('Sans numéro', false)
            ->getContent();

        $this->assertStringContainsString('x-init="if (true) $el.showModal()"', $html);
        $this->assertStringNotContainsString('id="bank-account-panel"', $html);
    }

    public function test_duplicate_account_number_stays_on_the_bank_page_with_errors(): void
    {
        [$admin, $bank, $existing] = $this->makeBankWithAccount();

        $this->actingAs($admin)
            ->from(route('treasury.bank.index', ['bank' => $bank->id]))
            ->post(route('treasury.bank.accounts.store'), [
                'bank_id' => $bank->id,
                'account_form' => 'create',
                'account_number' => $existing->account_number,
                'label' => 'Doublon',
            ])
            ->assertRedirect(route('treasury.bank.index', ['bank' => $bank->id]))
            ->assertSessionHasErrors('account_number');

        $this->assertSame(1, BankAccount::query()->where('bank_id', $bank->id)->count());
    }

    public function test_cannot_create_an_account_on_another_company_bank(): void
    {
        [$admin] = $this->makeBank();
        $foreignCompany = Company::factory()->create();
        $foreignBank = Bank::create([
            'company_id' => $foreignCompany->id,
            'name' => 'Banque étrangère',
        ]);

        $this->actingAs($admin)
            ->post(route('treasury.bank.accounts.store'), [
                'bank_id' => $foreignBank->id,
                'account_form' => 'create',
                'account_number' => '888888',
                'label' => 'Compte tiers',
            ])
            ->assertSessionHasErrors('bank_id');

        $this->assertDatabaseMissing('bank_accounts', [
            'account_number' => '888888',
            'label' => 'Compte tiers',
        ]);
    }

    /**
     * @return array{0: User, 1: Bank}
     */
    private function makeBank(): array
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

        return [$admin, $bank];
    }

    /**
     * @return array{0: User, 1: Bank, 2: BankAccount}
     */
    private function makeBankWithAccount(): array
    {
        [$admin, $bank] = $this->makeBank();

        $account = BankAccount::create([
            'bank_id' => $bank->id,
            'company_id' => $admin->company_id,
            'account_number' => '111111',
            'label' => 'Compte courant',
            'iban' => 'FR7611111111111111111111111',
        ]);

        $admin->company->update(['billing_bank_account_id' => $account->id]);

        return [$admin, $bank, $account];
    }
}
