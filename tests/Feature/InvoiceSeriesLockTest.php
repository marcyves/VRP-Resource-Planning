<?php

namespace Tests\Feature;

use App\Enums\ElectronicInvoiceStatus;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\School;
use App\Models\Status;
use App\Models\User;
use App\Services\InvoiceService;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceSeriesLockTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
    }

    public function test_latest_unpaid_invoice_can_be_edited_and_deleted(): void
    {
        [$user, $older, $latest] = $this->makeSeries();

        $this->actingAs($user)
            ->get(route('invoice.edit', $latest))
            ->assertOk();

        $this->actingAs($user)
            ->patch(route('invoice.update', $latest), [
                'id' => $latest->id,
                'description' => 'Corrigée',
                'amount' => 100,
            ])
            ->assertRedirect(route('treasury.invoices.index'));

        $this->assertSame('Corrigée', $latest->fresh()->description);

        $this->actingAs($user)
            ->from(route('treasury.invoices.index'))
            ->delete(route('invoice.destroy', $latest))
            ->assertRedirect(route('treasury.invoices.index'));

        $this->assertDatabaseMissing('invoices', ['id' => $latest->id, 'company_id' => $user->company_id]);
        $this->assertDatabaseHas('invoices', ['id' => $older->id, 'company_id' => $user->company_id]);
    }

    public function test_older_unpaid_invoice_cannot_be_edited_or_deleted(): void
    {
        [$user, $older, $latest] = $this->makeSeries();

        $this->actingAs($user)
            ->get(route('invoice.edit', $older))
            ->assertRedirect(route('treasury.invoices.index'))
            ->assertSessionHas('danger', __('messages.invoice_series_locked'));

        $this->actingAs($user)
            ->patch(route('invoice.update', $older), [
                'id' => $older->id,
                'description' => 'Altérée',
                'amount' => 100,
            ])
            ->assertRedirect(route('treasury.invoices.index'))
            ->assertSessionHas('danger', __('messages.invoice_series_locked'));

        $this->assertSame('Ancienne', $older->fresh()->description);

        $this->actingAs($user)
            ->delete(route('invoice.destroy', $older))
            ->assertRedirect(route('treasury.invoices.index'))
            ->assertSessionHas('danger', __('messages.invoice_series_locked'));

        $this->assertDatabaseHas('invoices', ['id' => $older->id, 'company_id' => $user->company_id]);
        $this->assertDatabaseHas('invoices', ['id' => $latest->id, 'company_id' => $user->company_id]);
    }

    public function test_latest_paid_invoice_remains_locked(): void
    {
        [$user, , $latest] = $this->makeSeries(latestPaid: true);

        $this->actingAs($user)
            ->get(route('invoice.edit', $latest))
            ->assertRedirect(route('treasury.invoices.index'))
            ->assertSessionHas('danger', __('messages.invoice_paid_locked'));

        $this->actingAs($user)
            ->delete(route('invoice.destroy', $latest))
            ->assertRedirect(route('treasury.invoices.index'))
            ->assertSessionHas('danger', __('messages.invoice_paid_locked'));

        $this->assertDatabaseHas('invoices', ['id' => $latest->id, 'company_id' => $user->company_id]);
    }

    public function test_treasury_list_greys_older_invoices_with_series_tooltip(): void
    {
        [$user, $older, $latest] = $this->makeSeries();

        $html = $this->actingAs($user)
            ->withSession(['current_year' => now()->year])
            ->get(route('treasury.invoices.index'))
            ->assertOk()
            ->assertSee(__('messages.invoice_series_locked'), false)
            ->assertDontSee(__('messages.invoice_paid_locked'), false)
            ->getContent();

        $this->assertStringNotContainsString('action="'.route('invoice.edit', $older->id).'"', $html);
        $this->assertStringNotContainsString('action="'.route('invoice.destroy', $older->id).'"', $html);
        $this->assertStringContainsString('action="'.route('invoice.edit', $latest->id).'"', $html);
        $this->assertStringContainsString('action="'.route('invoice.destroy', $latest->id).'"', $html);
        $this->assertSame(1, substr_count($html, 'icon--edit icon--disabled'));
        $this->assertSame(1, substr_count($html, 'icon--delete icon--disabled'));
    }

    public function test_lock_is_scoped_to_the_company_numbering_series(): void
    {
        [$userA, $olderA, $latestA] = $this->makeSeries(prefix: 'XDM', olderId: '26001', latestId: '26002');
        [$userB, $olderB, $latestB] = $this->makeSeries(prefix: 'ABC', olderId: '26010', latestId: '26011');

        $this->assertTrue($latestA->isLastInNumberingSeries());
        $this->assertFalse($olderA->isLastInNumberingSeries());
        $this->assertTrue($latestB->isLastInNumberingSeries());
        $this->assertFalse($olderB->isLastInNumberingSeries());

        $this->actingAs($userA)
            ->get(route('invoice.edit', $olderA))
            ->assertRedirect(route('treasury.invoices.index'));

        $this->actingAs($userB)
            ->get(route('invoice.edit', $latestB))
            ->assertOk();

        $this->actingAs($userA)
            ->get(route('invoice.edit', $latestA))
            ->assertOk();
    }

    public function test_deleting_the_latest_invoice_reuses_its_number_without_a_gap(): void
    {
        [$user, $older, $latest] = $this->makeSeries();

        $this->actingAs($user)
            ->from(route('treasury.invoices.index'))
            ->delete(route('invoice.destroy', $latest))
            ->assertRedirect();

        $this->assertSame(
            $latest->id,
            app(InvoiceService::class)->calculateNextInvoiceId($user)
        );
        $this->assertTrue($older->fresh()->isLastInNumberingSeries());
    }

    /**
     * @return array{0: User, 1: Invoice, 2: Invoice}
     */
    private function makeSeries(
        bool $latestPaid = false,
        string $prefix = 'XDM',
        string $olderId = '26001',
        string $latestId = '26002',
    ): array {
        $company = Company::factory()->create([
            'bill_prefix' => $prefix,
            'name' => $prefix.' Test',
            'address' => '1 rue Test',
            'city' => 'Paris',
            'zip' => '75001',
            'country' => 'France',
        ]);

        $user = User::factory()->create([
            'company_id' => $company->id,
            'status_id' => Status::ADMIN,
            'mode' => 'Edit',
            'password' => 'password',
        ]);

        $school = School::query()->create([
            'name' => 'Client '.$prefix,
            'company_id' => $company->id,
            'address' => '2 avenue Client',
            'city' => 'Lyon',
            'zip' => '69001',
            'country' => 'France',
        ]);

        $older = $this->makeInvoice($company, $school, $olderId, 'Ancienne');
        $latest = $this->makeInvoice($company, $school, $latestId, 'Dernière', $latestPaid);

        return [$user, $older, $latest];
    }

    private function makeInvoice(
        Company $company,
        School $school,
        string $id,
        string $description,
        bool $paid = false,
    ): Invoice {
        return Invoice::create([
            'id' => $id,
            'description' => $description,
            'bill_date' => now()->toDateString(),
            'amount' => 120,
            'paid_at' => $paid ? now() : null,
            'company_id' => $company->id,
            'school_id' => $school->id,
            'electronic_invoice_status' => ElectronicInvoiceStatus::Ready,
        ]);
    }
}
