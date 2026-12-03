<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Invoice;
use App\Models\School;
use App\Models\Status;
use App\Models\User;
use App\Services\InvoiceDashboardService;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceDashboardOutstandingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
    }

    public function test_outstanding_is_unpaid_invoices_issued_this_year_not_issued_minus_collected(): void
    {
        $year = 2026;
        $context = $this->makeContext();

        Invoice::create([
            'id' => 'OUT001',
            'description' => 'Émise impayée',
            'bill_date' => "{$year}-03-10",
            'amount' => 120,
            'paid_at' => null,
            'company_id' => $context['company']->id,
            'school_id' => $context['school']->id,
        ]);
        Invoice::create([
            'id' => 'OUT002',
            'description' => 'Émise impayée 2',
            'bill_date' => "{$year}-06-01",
            'amount' => 240,
            'paid_at' => null,
            'company_id' => $context['company']->id,
            'school_id' => $context['school']->id,
        ]);
        Invoice::create([
            'id' => 'OUT003',
            'description' => 'Émise encaissée cette année',
            'bill_date' => "{$year}-02-15",
            'amount' => 360,
            'paid_at' => "{$year}-04-20",
            'company_id' => $context['company']->id,
            'school_id' => $context['school']->id,
        ]);
        Invoice::create([
            'id' => 'OUT004',
            'description' => 'Ancienne encaissée cette année',
            'bill_date' => ($year - 1).'-11-01',
            'amount' => 480,
            'paid_at' => "{$year}-01-12",
            'company_id' => $context['company']->id,
            'school_id' => $context['school']->id,
        ]);
        Invoice::create([
            'id' => 'OUT005',
            'description' => 'Ancienne encore impayée',
            'bill_date' => ($year - 1).'-08-01',
            'amount' => 600,
            'paid_at' => null,
            'company_id' => $context['company']->id,
            'school_id' => $context['school']->id,
        ]);

        $dashboard = app(InvoiceDashboardService::class)->build($context['admin'], $year);
        $totals = $dashboard['totals'];

        $this->assertSame(3, $totals['issued_count']);
        $this->assertEqualsWithDelta(720.0, $totals['issued_amount'], 0.02);
        $this->assertEqualsWithDelta(600.0, $totals['issued_amount_ht'], 0.02);

        $this->assertSame(2, $totals['paid_count']);
        $this->assertEqualsWithDelta(840.0, $totals['paid_amount'], 0.02);

        $this->assertSame(2, $totals['outstanding_count']);
        $this->assertEqualsWithDelta(360.0, $totals['outstanding_amount'], 0.02);
        $this->assertEqualsWithDelta(300.0, $totals['outstanding_amount_ht'], 0.02);

        $naiveIssuedMinusCollected = $totals['issued_amount'] - $totals['paid_amount'];
        $this->assertNotEqualsWithDelta(
            $naiveIssuedMinusCollected,
            $totals['outstanding_amount'],
            0.02,
            'À encaisser must be unpaid issued invoices, not issued minus collected'
        );
    }

    public function test_synthese_renders_outstanding_card_after_collected_on_first_row(): void
    {
        $year = 2026;
        $context = $this->makeContext();

        Invoice::create([
            'id' => 'SYN001',
            'description' => 'À encaisser',
            'bill_date' => "{$year}-05-01",
            'amount' => 120,
            'paid_at' => null,
            'company_id' => $context['company']->id,
            'school_id' => $context['school']->id,
        ]);

        $html = $this->actingAs($context['admin'])
            ->withSession(['current_year' => (string) $year])
            ->get(route('treasury.index'))
            ->assertOk()
            ->assertSee('1 facture à encaisser', false)
            ->assertSee(__('messages.invoice_dashboard_outstanding_hint'), false)
            ->assertSee('100,00 €', false)
            ->assertSee('120,00 €', false)
            ->assertSee('invoice-dashboard-kpis__row--invoices', false)
            ->assertSee('invoice-dashboard-kpis__row--activity', false)
            ->assertSee('invoice-metric--outstanding', false)
            ->assertSee('var(--rune-duotone-primary', false)
            ->getContent();

        $collectedPos = strpos($html, 'invoice-metric--paid');
        $outstandingPos = strpos($html, 'invoice-metric--outstanding');
        $plannedPos = strpos($html, 'invoice-metric--planned');
        $rowInvoicesPos = strpos($html, 'invoice-dashboard-kpis__row--invoices');
        $rowActivityPos = strpos($html, 'invoice-dashboard-kpis__row--activity');
        $projectedPos = strpos($html, 'invoice-metric--projected');

        $this->assertNotFalse($collectedPos);
        $this->assertNotFalse($outstandingPos);
        $this->assertNotFalse($plannedPos);
        $this->assertTrue($rowInvoicesPos < $collectedPos && $collectedPos < $outstandingPos && $outstandingPos < $plannedPos);
        $this->assertTrue($plannedPos < $rowActivityPos && $rowActivityPos < $projectedPos);
    }

    public function test_company_name_banner_opens_invoice_summary(): void
    {
        $context = $this->makeContext();

        $html = $this->actingAs($context['admin'])
            ->get(route('planning.index'))
            ->assertOk()
            ->getContent();

        $this->assertBrandOpensTreasury($html, $context['company']->name);
    }

    public function test_brand_logo_and_app_name_do_not_open_agenda(): void
    {
        $context = $this->makeContext();

        $html = $this->actingAs($context['admin'])
            ->get(route('home'))
            ->assertOk()
            ->getContent();

        $this->assertBrandOpensTreasury($html, $context['company']->name);
    }

    private function assertBrandOpensTreasury(string $html, string $companyName): void
    {
        $this->assertTrue(
            (bool) preg_match('/class="app-sidebar__brand"(.*?)class="app-sidebar__nav"/s', $html, $matches),
            'Sidebar brand block should be present'
        );

        $brand = $matches[1];
        $treasury = e(route('treasury.index'));
        $planning = e(route('planning.index'));

        $this->assertStringContainsString($treasury, $brand);
        $this->assertStringContainsString('app-sidebar__brand-link', $brand);
        $this->assertStringContainsString($companyName, $brand);
        $this->assertStringNotContainsString($planning, $brand);
        $this->assertStringNotContainsString('app-sidebar__brand-logo', $brand);
    }

    /**
     * @return array{admin: User, company: Company, school: School}
     */
    private function makeContext(): array
    {
        $company = Company::factory()->create([
            'name' => 'Atelier Synthèse',
            'bill_prefix' => 'SYN',
        ]);

        $admin = User::factory()->create([
            'company_id' => $company->id,
            'status_id' => Status::ADMIN,
            'mode' => 'Edit',
            'password' => 'password',
        ]);

        $school = School::query()->create([
            'name' => 'Client Synthèse',
            'code' => 'SYN1',
            'company_id' => $company->id,
        ]);

        return [
            'admin' => $admin,
            'company' => $company,
            'school' => $school,
        ];
    }
}
