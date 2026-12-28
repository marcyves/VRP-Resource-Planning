<?php

namespace Tests\Feature;

use App\Classes\InvoiceGenerator;
use App\Models\Company;
use App\Models\Course;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\Planning;
use App\Models\Program;
use App\Models\School;
use App\Models\Status;
use App\Models\User;
use App\Services\ElectronicInvoicing\ElectronicInvoiceCiiBuilder;
use App\Services\InvoiceService;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InvoiceBonusLineTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
        Storage::fake('local');
    }

    public function test_agenda_create_form_exposes_bonus_ht_ttc_fields(): void
    {
        $context = $this->makeAgendaContext();

        $this->actingAs($context['admin'])
            ->get(route('invoice.create', [
                'school_id' => $context['school']->id,
                'course_id' => $context['course']->id,
                'month' => 4,
                'year' => 2026,
                'cmd' => 'detailed',
            ]))
            ->assertOk()
            ->assertSee('name="bonus_label"', false)
            ->assertSee('name="bonus_amount_ht"', false)
            ->assertSee('name="bonus_amount_ttc"', false)
            ->assertSee('fromBonusHt()', false)
            ->assertSee('fromBonusTtc()', false)
            ->assertSee(__('messages.invoice_bonus'), false)
            ->assertSee(__('messages.invoice_bonus_default_label'), false);
    }

    public function test_on_demand_create_form_does_not_expose_bonus_fields(): void
    {
        $context = $this->makeOnDemandContext();

        $html = $this->actingAs($context['admin'])
            ->get(route('invoice.create', [
                'school_id' => $context['school']->id,
                'month' => 4,
                'year' => 2026,
            ]))
            ->assertOk()
            ->assertSee('name="amount_ht"', false)
            ->getContent();

        $this->assertStringNotContainsString('name="bonus_amount_ht"', $html);
        $this->assertStringNotContainsString('name="bonus_label"', $html);
    }

    public function test_store_persists_bonus_ttc_without_changing_session_amount(): void
    {
        $context = $this->makeAgendaContext();

        $this->actingAs($context['admin'])
            ->post(route('invoice.store'), $this->storePayload($context, [
                'description' => $context['course']->name,
                'course_id' => $context['course']->id,
                'bonus_label' => 'Prime déplacement',
                'bonus_amount_ht' => 50,
            ]))
            ->assertRedirect(route('treasury.invoices.index'));

        $invoice = Invoice::query()->first();
        $this->assertNotNull($invoice);
        $this->assertSame('Prime déplacement', $invoice->bonus_label);
        $this->assertEqualsWithDelta(240.0, (float) $invoice->amount, 0.02);
        $this->assertEqualsWithDelta(60.0, (float) $invoice->bonus_amount, 0.02);
        $this->assertEqualsWithDelta(200.0, $invoice->sessionAmountHt(), 0.02);
        $this->assertEqualsWithDelta(50.0, $invoice->bonusAmountHt(), 0.02);
        $this->assertEqualsWithDelta(250.0, $invoice->amountHt(), 0.02);
        $this->assertEqualsWithDelta(300.0, $invoice->amountTtc(), 0.02);
    }

    public function test_store_converts_typed_bonus_ttc_to_ht_on_pdf_line(): void
    {
        $context = $this->makeAgendaContext();

        $this->actingAs($context['admin'])
            ->post(route('invoice.store'), $this->storePayload($context, [
                'description' => $context['course']->name,
                'course_id' => $context['course']->id,
                'bonus_amount_ttc' => 60,
            ]))
            ->assertRedirect(route('treasury.invoices.index'));

        $invoice = Invoice::query()->first();
        $this->assertEqualsWithDelta(60.0, (float) $invoice->bonus_amount, 0.02);
        $this->assertSame(__('messages.invoice_bonus_default_label'), $invoice->bonus_label);

        $lines = app(InvoiceService::class)->resolveLines($invoice);
        $bonusLine = $this->bonusLine($lines);
        $this->assertNotNull($bonusLine);
        $this->assertSame(__('messages.invoice_bonus_default_label'), $bonusLine[0]);
        $this->assertSame('20%', $bonusLine[1]);
        $this->assertEqualsWithDelta(50.0, (float) $bonusLine[2], 0.001);
        $this->assertSame(1, $bonusLine[3]);
        $this->assertSame('T', $bonusLine[5]);

        $this->assertPdfBonusLine($invoice, __('messages.invoice_bonus_default_label'), '50.00', '250.00', '300.00');
    }

    public function test_store_empty_or_zero_bonus_keeps_agenda_invoice_unchanged(): void
    {
        $context = $this->makeAgendaContext();

        foreach ([
            [],
            ['bonus_amount_ht' => 0],
            ['bonus_amount_ttc' => 0],
            ['bonus_label' => 'Prime', 'bonus_amount_ht' => ''],
        ] as $bonus) {
            Invoice::query()->delete();
            Planning::query()->update(['invoice_id' => null]);

            $this->actingAs($context['admin'])
                ->post(route('invoice.store'), $this->storePayload($context, array_merge([
                    'description' => $context['course']->name,
                    'course_id' => $context['course']->id,
                    'invoice_id' => '26001',
                ], $bonus)))
                ->assertRedirect(route('treasury.invoices.index'));

            $invoice = Invoice::query()->first();
            $this->assertNull($invoice->bonus_label);
            $this->assertNull($invoice->bonus_amount);
            $this->assertEqualsWithDelta(240.0, (float) $invoice->amount, 0.02);
            $this->assertEqualsWithDelta(240.0, $invoice->amountTtc(), 0.02);
            $this->assertNull($this->bonusLine(app(InvoiceService::class)->resolveLines($invoice)));
        }
    }

    public function test_store_rejects_negative_bonus(): void
    {
        $context = $this->makeAgendaContext();

        foreach ([
            ['bonus_amount_ht' => -10],
            ['bonus_amount_ttc' => -12],
        ] as $bonus) {
            Invoice::query()->delete();

            $this->actingAs($context['admin'])
                ->from(route('invoice.create', [
                    'school_id' => $context['school']->id,
                    'course_id' => $context['course']->id,
                ]))
                ->post(route('invoice.store'), $this->storePayload($context, array_merge([
                    'description' => $context['course']->name,
                    'course_id' => $context['course']->id,
                ], $bonus)))
                ->assertRedirect()
                ->assertSessionHasErrors('bonus_amount_ht');

            $this->assertDatabaseCount('invoices', 0);
        }
    }

    public function test_on_demand_store_ignores_posted_bonus_fields(): void
    {
        $context = $this->makeOnDemandContext();

        $this->actingAs($context['admin'])
            ->post(route('invoice.store'), $this->storePayload($context, [
                'description' => 'Prestation hors agenda',
                'amount_ht' => 100,
                'bonus_label' => 'Ne doit pas apparaître',
                'bonus_amount_ht' => 50,
            ]))
            ->assertRedirect(route('treasury.invoices.index'));

        $invoice = Invoice::query()->first();
        $this->assertNull($invoice->bonus_label);
        $this->assertNull($invoice->bonus_amount);
        $this->assertEqualsWithDelta(120.0, (float) $invoice->amount, 0.02);
        $this->assertCount(1, app(InvoiceService::class)->resolveLines($invoice));
    }

    public function test_pdf_comment_stays_unpriced_when_bonus_is_present(): void
    {
        $context = $this->makeAgendaContext();
        $comment = 'Mention PO-42 pour le client';

        $this->actingAs($context['admin'])
            ->post(route('invoice.store'), $this->storePayload($context, [
                'description' => $context['course']->name,
                'course_id' => $context['course']->id,
                'comment' => $comment,
                'bonus_amount_ht' => 50,
            ]))
            ->assertRedirect(route('treasury.invoices.index'));

        $fresh = Invoice::query()->first()->load(['company', 'school']);
        $pdf = new InvoiceGenerator($fresh);
        $pdf->setCompression(false);
        $pdf->AddPage();
        $pdf->drawInvoiceContent($fresh->company, $fresh->school, app(InvoiceService::class)->resolveLines($fresh));
        $binary = $pdf->Output('', 'S');

        $this->assertStringContainsString($comment, $binary);
        $this->assertStringContainsString(__('messages.invoice_bonus_default_label'), $binary);
        $this->assertStringContainsString($context['course']->name, $binary);
    }

    public function test_cii_emits_priced_bonus_line_and_grand_total(): void
    {
        $context = $this->makeAgendaContext();

        $this->actingAs($context['admin'])
            ->post(route('invoice.store'), $this->storePayload($context, [
                'description' => $context['course']->name,
                'course_id' => $context['course']->id,
                'bonus_label' => 'Prime déplacement',
                'bonus_amount_ht' => 50,
            ]))
            ->assertRedirect(route('treasury.invoices.index'));

        $invoice = Invoice::query()->first()->load(['company', 'school']);
        $xml = (new ElectronicInvoiceCiiBuilder)->build($invoice);

        $this->assertStringContainsString('Prime déplacement', $xml);
        $this->assertStringContainsString($context['course']->name, $xml);
        $this->assertStringContainsString('>250.00<', $xml);
        $this->assertStringContainsString('>300.00<', $xml);
        $this->assertStringContainsString('>50.00<', $xml);
    }

    public function test_treasury_invoice_list_renders_when_school_is_a_joined_name(): void
    {
        $context = $this->makeOnDemandContext();

        Invoice::create([
            'id' => '26999',
            'description' => 'Facture liste prime',
            'bill_date' => '2026-04-15',
            'amount' => 120,
            'bonus_label' => 'Prime déplacement',
            'bonus_amount' => 60,
            'company_id' => $context['company']->id,
            'school_id' => $context['school']->id,
        ]);

        $row = Invoice::query()
            ->select(['invoices.*', 'schools.name as school'])
            ->join('schools', 'schools.id', '=', 'invoices.school_id')
            ->where('invoices.id', '26999')
            ->first();

        $this->assertNotNull($row);
        $this->assertIsString($row->getAttributes()['school'] ?? null);
        $this->assertEqualsWithDelta(150.0, $row->amountHt(), 0.02);
        $this->assertEqualsWithDelta(180.0, $row->amountTtc(), 0.02);

        $this->actingAs($context['admin'])
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.invoices.index'))
            ->assertOk()
            ->assertSee('Facture liste prime', false)
            ->assertSee('Prime déplacement', false)
            ->assertSee('150,00 €', false)
            ->assertSee('180,00 €', false);
    }

    public function test_edit_updates_bonus_until_paid(): void
    {
        $context = $this->makeAgendaContext();

        $this->actingAs($context['admin'])
            ->post(route('invoice.store'), $this->storePayload($context, [
                'description' => $context['course']->name,
                'course_id' => $context['course']->id,
                'bonus_amount_ht' => 50,
            ]))
            ->assertRedirect(route('treasury.invoices.index'));

        $invoice = Invoice::query()->first();

        $this->actingAs($context['admin'])
            ->get(route('invoice.edit', $invoice))
            ->assertOk()
            ->assertSee('name="bonus_amount_ht"', false)
            ->assertSee(__('messages.invoice_bonus'), false);

        $this->actingAs($context['admin'])
            ->patch(route('invoice.update', $invoice), [
                'id' => $invoice->id,
                'description' => $context['course']->name,
                'amount' => $invoice->sessionAmountHt(),
                'bonus_label' => 'Prime revue',
                'bonus_amount_ttc' => 120,
            ])
            ->assertRedirect(route('treasury.invoices.index'));

        $fresh = $invoice->fresh();
        $this->assertSame('Prime revue', $fresh->bonus_label);
        $this->assertEqualsWithDelta(240.0, (float) $fresh->amount, 0.02);
        $this->assertEqualsWithDelta(120.0, (float) $fresh->bonus_amount, 0.02);
        $this->assertEqualsWithDelta(360.0, $fresh->amountTtc(), 0.02);

        $this->actingAs($context['admin'])
            ->from(route('invoice.edit', $fresh))
            ->patch(route('invoice.update', $fresh), [
                'id' => $fresh->id,
                'description' => $context['course']->name,
                'amount' => $fresh->sessionAmountHt(),
                'bonus_amount_ht' => -5,
            ])
            ->assertRedirect()
            ->assertSessionHasErrors('bonus_amount_ht');

        $this->assertEqualsWithDelta(120.0, (float) $fresh->fresh()->bonus_amount, 0.02);
    }

    /**
     * @return array{admin: User, company: Company, school: School}
     */
    private function makeOnDemandContext(): array
    {
        $company = Company::factory()->create([
            'bill_prefix' => 'XDM',
            'name' => 'XDM Test',
            'address' => '1 rue Test',
            'city' => 'Paris',
            'zip' => '75001',
            'country' => 'France',
        ]);

        $admin = User::factory()->create([
            'company_id' => $company->id,
            'status_id' => Status::ADMIN,
            'mode' => 'Edit',
            'password' => 'password',
        ]);

        $school = School::query()->create([
            'name' => 'Client hors agenda',
            'code' => 'HOA1',
            'company_id' => $company->id,
            'address' => '2 avenue Client',
            'city' => 'Lyon',
            'zip' => '69001',
            'country' => 'France',
        ]);

        return [
            'admin' => $admin,
            'company' => $company,
            'school' => $school,
        ];
    }

    /**
     * @return array{admin: User, company: Company, school: School, course: Course, planning: Planning}
     */
    private function makeAgendaContext(): array
    {
        $context = $this->makeOnDemandContext();

        $program = Program::factory()->create(['company_id' => $context['company']->id]);
        $course = Course::factory()->create([
            'school_id' => $context['school']->id,
            'program_id' => $program->id,
            'name' => 'Alpha Course',
            'short_name' => 'ALP',
            'rate' => 100,
            'year' => 2026,
        ]);
        $group = Group::query()->create([
            'name' => 'Group Alpha',
            'short_name' => 'GA',
            'company_id' => $context['company']->id,
            'size' => 10,
            'active' => true,
            'year' => 2026,
        ]);
        $planning = Planning::create([
            'begin' => '2026-04-10 10:00:00',
            'end' => '2026-04-10 12:00:00',
            'location' => 'na',
            'group_id' => $group->id,
            'course_id' => $course->id,
        ]);

        return $context + [
            'course' => $course,
            'planning' => $planning,
        ];
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function storePayload(array $context, array $overrides = []): array
    {
        return array_merge([
            'invoice_id' => '26001',
            'description' => 'Facture test',
            'month' => 4,
            'year' => 2026,
            'bill_date' => '15/04/2026',
            'school_id' => $context['school']->id,
        ], $overrides);
    }

    /**
     * @param  array<int, array<int, mixed>>  $lines
     * @return array<int, mixed>|null
     */
    private function bonusLine(array $lines): ?array
    {
        $priced = array_values(array_filter(
            $lines,
            fn (array $line): bool => ($line[5] ?? '') === 'T' && is_numeric($line[2] ?? null) && (int) ($line[3] ?? 0) === 1
        ));

        if ($priced === []) {
            $priced = array_values(array_filter(
                $lines,
                fn (array $line): bool => ($line[5] ?? '') === 'T'
            ));
            if (count($priced) < 2) {
                return null;
            }

            return $priced[array_key_last($priced)];
        }

        return $priced[array_key_last($priced)];
    }

    private function assertPdfBonusLine(Invoice $invoice, string $designation, string $ht, string $totalHt, string $totalTtc): void
    {
        $fresh = $invoice->fresh()->load(['company', 'school']);

        $pdf = new class($fresh) extends InvoiceGenerator
        {
            public string $expectedDesignation = '';

            /** @var list<string> */
            public array $cellsAfterDesignation = [];

            public bool $seenDesignation = false;

            public function Cell($w, $h = 0, $txt = '', $border = 0, $ln = 0, $align = '', $fill = false, $link = '', $stretch = 0, $ignore_min_height = false, $calign = 'T', $valign = 'M')
            {
                if ($txt === $this->expectedDesignation) {
                    $this->seenDesignation = true;
                } elseif ($this->seenDesignation && is_string($txt) && $txt !== '') {
                    $this->cellsAfterDesignation[] = $txt;
                }

                return parent::Cell($w, $h, $txt, $border, $ln, $align, $fill, $link, $stretch, $ignore_min_height, $calign, $valign);
            }
        };
        $pdf->expectedDesignation = $designation;
        $pdf->setCompression(false);
        $pdf->AddPage();
        $pdf->drawInvoiceContent($fresh->company, $fresh->school, app(InvoiceService::class)->resolveLines($fresh));

        $this->assertTrue($pdf->seenDesignation);
        $this->assertGreaterThanOrEqual(3, count($pdf->cellsAfterDesignation));
        $this->assertSame('20%', $pdf->cellsAfterDesignation[0]);
        $this->assertSame($ht, $pdf->cellsAfterDesignation[1], 'P.U. HT must show HT, not the TTC figure');
        $this->assertSame('1.00', $pdf->cellsAfterDesignation[2]);
        $this->assertSame($ht, $pdf->cellsAfterDesignation[3], 'Line total must be HT');
        $this->assertContains($totalHt, $pdf->cellsAfterDesignation);
        $this->assertContains($totalTtc, $pdf->cellsAfterDesignation);

        $binary = $pdf->Output('', 'S');
        $this->assertStringContainsString($designation, $binary);
        $this->assertStringContainsString($ht, $binary);
        $this->assertStringContainsString($totalHt, $binary);
        $this->assertStringContainsString($totalTtc, $binary);
        $this->assertStringContainsString('Total TTC', $binary);
        $this->assertStringContainsString('Total HT', $binary);
        $this->assertStringContainsString('P.U. HT', $binary);
    }
}
