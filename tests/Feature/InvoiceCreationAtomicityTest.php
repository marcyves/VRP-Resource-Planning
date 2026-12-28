<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Course;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\Planning;
use App\Models\Program;
use App\Models\School;
use App\Models\Status;
use App\Models\User;
use App\Services\InvoiceService;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Régression 28/12/2026 : la création de facture n'était pas atomique.
 * Un échec de génération PDF (ou de liaison planning) laissait la facture
 * en base sans fichier, et le numéro suivant sautait.
 */
class InvoiceCreationAtomicityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
        $this->withoutVite();
        Storage::fake('local');
    }

    public function test_pdf_failure_leaves_no_invoice_and_no_linked_planning(): void
    {
        $context = $this->makeAgendaContext();

        $this->app->instance(InvoiceService::class, new class extends InvoiceService
        {
            public function saveToDisk(Invoice $invoice, $lines = null)
            {
                throw new \RuntimeException('Échec PDF simulé');
            }
        });

        $this->actingAs($context['admin'])
            ->from(route('invoice.create', ['school_id' => $context['school']->id]))
            ->post(route('invoice.store'), $this->storePayload($context))
            ->assertRedirect()
            ->assertSessionHas('danger');

        $this->assertDatabaseCount('invoices', 0);
        $this->assertNull($context['planning']->fresh()->invoice_id);
        Storage::assertMissing('invoices/XDM26001.pdf');
    }

    public function test_planning_link_failure_rolls_back_invoice_and_removes_pdf(): void
    {
        $context = $this->makeAgendaContext();

        $this->app->instance(InvoiceService::class, new class extends InvoiceService
        {
            public function linkPlanningToInvoice(string $schoolId, int $month, int $year, string $invoiceId, ?int $courseId = null)
            {
                throw new \RuntimeException('Échec liaison planning simulé');
            }
        });

        $this->actingAs($context['admin'])
            ->from(route('invoice.create', ['school_id' => $context['school']->id]))
            ->post(route('invoice.store'), $this->storePayload($context))
            ->assertRedirect()
            ->assertSessionHas('danger');

        // Le PDF avait été écrit avant l'échec : il doit être supprimé en
        // compensation, et la facture annulée par le rollback.
        $this->assertDatabaseCount('invoices', 0);
        $this->assertNull($context['planning']->fresh()->invoice_id);
        Storage::assertMissing('invoices/XDM26001.pdf');
    }

    public function test_successful_creation_keeps_invoice_pdf_and_planning_link(): void
    {
        $context = $this->makeAgendaContext();

        $this->actingAs($context['admin'])
            ->post(route('invoice.store'), $this->storePayload($context))
            ->assertRedirect(route('treasury.invoices.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('invoices', 1);
        $this->assertSame('XDM26001', $context['planning']->fresh()->invoice_id);
        Storage::assertExists('invoices/XDM26001.pdf');
    }

    /**
     * @return array{admin: User, company: Company, school: School, course: Course, planning: Planning}
     */
    private function makeAgendaContext(): array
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
            'name' => 'Client agenda',
            'code' => 'AG1',
            'company_id' => $company->id,
            'address' => '2 avenue Client',
            'city' => 'Lyon',
            'zip' => '69001',
            'country' => 'France',
        ]);

        $program = Program::factory()->create(['company_id' => $company->id]);
        $course = Course::factory()->create([
            'school_id' => $school->id,
            'program_id' => $program->id,
            'name' => 'Alpha Course',
            'short_name' => 'ALP',
            'rate' => 100,
            'year' => 2026,
        ]);
        $group = Group::query()->create([
            'name' => 'Group Alpha',
            'short_name' => 'GA',
            'company_id' => $company->id,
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

        return [
            'admin' => $admin,
            'company' => $company,
            'school' => $school,
            'course' => $course,
            'planning' => $planning,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function storePayload(array $context): array
    {
        return [
            'invoice_id' => '26001',
            'description' => 'Alpha Course',
            'month' => 4,
            'year' => 2026,
            'bill_date' => '15/04/2026',
            'school_id' => $context['school']->id,
            'course_id' => $context['course']->id,
        ];
    }
}
