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

class BankBillingAccountCardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
        app()->setLocale('fr');
    }

    public function test_bank_page_shows_make_billing_button_on_account_cards(): void
    {
        [$admin, $bank, $current, $other] = $this->makeBankWithAccounts();

        $html = $this->actingAs($admin)
            ->get(route('treasury.bank.index', ['bank' => $bank->id]))
            ->assertOk()
            ->assertSee(__('messages.billing_bank_account_make'), false)
            ->assertSee(route('treasury.bank.accounts.make-billing', $other), false)
            ->assertDontSee('id="bank-billing-panel"', false)
            ->assertDontSee('id="billing_bank_account_id"', false)
            ->assertDontSee('id="bank-account-panel"', false)
            ->assertDontSee('id="bank-import-panel"', false)
            ->assertSee('bank-account-card--add', false)
            ->getContent();

        $this->assertStringContainsString('Faire de ce compte un compte de facturation', $html);
        $this->assertStringContainsString('bank-account-card__billing-btn', $html);
        $this->assertStringContainsString('var(--rune-duotone-primary', $html);
        $this->assertStringNotContainsString(route('treasury.bank.accounts.make-billing', $current), $html);
        $this->assertStringContainsString('bank-card__badge', $html);
        $this->assertStringNotContainsString('Ce compte est le compte de facturation.', $html);
        $this->assertSame(1, substr_count($html, 'bank-account-card--billing'));
    }

    public function test_can_make_an_account_the_billing_account(): void
    {
        [$admin, $bank, $current, $other] = $this->makeBankWithAccounts();

        $this->actingAs($admin)
            ->post(route('treasury.bank.accounts.make-billing', $other))
            ->assertRedirect(route('treasury.bank.index', ['bank' => $bank->id]))
            ->assertSessionHas('success', __('messages.billing_bank_account_updated'));

        $this->assertSame($other->id, $admin->company->fresh()->billing_bank_account_id);
        $this->assertNotSame($current->id, $admin->company->fresh()->billing_bank_account_id);

        $html = $this->actingAs($admin)
            ->get(route('treasury.bank.index', ['bank' => $bank->id]))
            ->assertOk()
            ->getContent();

        $this->assertStringNotContainsString(route('treasury.bank.accounts.make-billing', $other), $html);
        $this->assertStringContainsString(route('treasury.bank.accounts.make-billing', $current), $html);
        $this->assertStringContainsString('bank-account-card--billing', $html);
        $this->assertStringNotContainsString('Ce compte est le compte de facturation.', $html);
    }

    public function test_cannot_make_another_company_account_the_billing_account(): void
    {
        [$admin] = $this->makeBankWithAccounts();
        $foreign = $this->makeForeignAccount();

        $this->actingAs($admin)
            ->post(route('treasury.bank.accounts.make-billing', $foreign))
            ->assertForbidden();

        $this->assertNotSame($foreign->id, $admin->company->fresh()->billing_bank_account_id);
    }

    public function test_browse_mode_hides_the_make_billing_button(): void
    {
        [$admin, $bank, $current, $other] = $this->makeBankWithAccounts();
        $admin->update(['mode' => 'Browse']);

        $html = $this->actingAs($admin->fresh())
            ->get(route('treasury.bank.index', ['bank' => $bank->id]))
            ->assertOk()
            ->assertSee(__('messages.billing_bank_account'), false)
            ->assertDontSee(__('messages.billing_bank_account_make'), false)
            ->getContent();

        $this->assertStringNotContainsString(route('treasury.bank.accounts.make-billing', $other), $html);
        $this->assertStringNotContainsString(route('treasury.bank.accounts.make-billing', $current), $html);
        $this->assertStringContainsString('bank-card__badge', $html);
        $this->assertStringNotContainsString('Ce compte est le compte de facturation.', $html);
    }

    public function test_existing_put_still_updates_the_company_billing_account(): void
    {
        [$admin, $bank, , $other] = $this->makeBankWithAccounts();

        $this->actingAs($admin)
            ->put(route('treasury.bank.billing-account.update'), [
                'billing_bank_account_id' => $other->id,
                'bank' => $bank->id,
            ])
            ->assertRedirect(route('treasury.bank.index', ['bank' => $bank->id]));

        $this->assertSame($other->id, $admin->company->fresh()->billing_bank_account_id);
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
            'iban' => 'FR7611111111111111111111111',
        ]);
        $other = BankAccount::create([
            'bank_id' => $bank->id,
            'company_id' => $company->id,
            'account_number' => '222222',
            'label' => 'Livret',
            'iban' => 'FR7622222222222222222222222',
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
