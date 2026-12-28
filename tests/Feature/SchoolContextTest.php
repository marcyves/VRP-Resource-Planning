<?php

namespace Tests\Feature;

use App\Enums\ElectronicInvoiceStatus;
use App\Models\Company;
use App\Models\Course;
use App\Models\Group;
use App\Models\Invoice;
use App\Models\Planning;
use App\Models\School;
use App\Models\User;
use App\Support\Money;
use App\Support\SchoolContext;
use Database\Seeders\CompanySeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SchoolContextTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            StatusSeeder::class,
            CompanySeeder::class,
        ]);

        // Auto-increment ids drift between tests (transaction rollback does
        // not reset them): never hard-code the seeded company id.
        $this->companyId = (int) Company::query()->where('bill_prefix', 'XDM')->value('id');
    }

    public function test_school_defaults_to_education_context(): void
    {
        $school = School::factory()->create(['company_id' => $this->companyId]);

        $this->assertSame(SchoolContext::EDUCATION, $school->fresh()->context);
        $this->assertFalse($school->fresh()->isMentoring());
    }

    public function test_school_update_persists_mentoring_context(): void
    {
        $user = User::factory()->create(['company_id' => $this->companyId]);
        $school = School::factory()->create([
            'company_id' => $this->companyId,
            'context' => SchoolContext::EDUCATION,
        ]);

        $this->actingAs($user)
            ->put(route('school.update', $school->id), [
                'name' => $school->name,
                'code' => $school->code,
                'context' => SchoolContext::MENTORING,
            ])
            ->assertRedirect();

        $this->assertSame(SchoolContext::MENTORING, $school->fresh()->context);
        $this->assertTrue($school->fresh()->isMentoring());
    }

    public function test_mentoring_school_show_uses_overlay_labels(): void
    {
        $user = User::factory()->create(['company_id' => $this->companyId]);
        $school = School::factory()->create([
            'company_id' => $this->companyId,
            'context' => SchoolContext::MENTORING,
        ]);

        $this->actingAs($user)
            ->get(route('school.show', $school))
            ->assertOk()
            ->assertSee(__('messages.school_context_mentoring'), false)
            ->assertSee('Parc.', false)
            ->assertSee('Étud.', false);
    }

    public function test_education_school_show_keeps_standard_table_headers(): void
    {
        config(['app.locale' => 'fr']);

        $user = User::factory()->create(['company_id' => $this->companyId]);
        $school = School::factory()->create([
            'company_id' => $this->companyId,
            'context' => SchoolContext::EDUCATION,
        ]);

        $this->actingAs($user)
            ->get(route('school.show', $school))
            ->assertOk()
            ->assertSee(__('messages.course_table_th_program'), false)
            ->assertDontSee('Parc.', false);
    }

    public function test_home_list_unaffected_by_mentoring_school(): void
    {
        config(['app.locale' => 'fr']);

        $user = User::factory()->create(['company_id' => $this->companyId]);
        School::factory()->create([
            'company_id' => $this->companyId,
            'context' => SchoolContext::MENTORING,
            'name' => 'Mentor School',
        ]);

        $this->actingAs($user)
            ->get(route('home'))
            ->assertOk()
            ->assertDontSee('Parc.', false)
            ->assertDontSee(__('messages.school_context_mentoring'), false);
    }

    public function test_billing_is_a_full_tab_and_tabs_stay_visible_on_billing_panel(): void
    {
        config(['app.locale' => 'fr']);

        $user = User::factory()->create(['company_id' => $this->companyId]);
        $school = School::factory()->create(['company_id' => $this->companyId]);

        $billingUrl = route('school.show', $school).'?panel=billing';

        $this->actingAs($user)
            ->get(route('school.show', $school))
            ->assertOk()
            ->assertSee($billingUrl, false)
            ->assertSee(__('messages.billing'), false);

        $this->actingAs($user)
            ->get($billingUrl)
            ->assertOk()
            ->assertSee('module-tabs', false)
            ->assertSee($billingUrl, false)
            ->assertSee(route('school.show', $school).'?panel=courses', false);
    }

    public function test_summary_band_shows_unbilled_outstanding_and_next_session_on_every_panel(): void
    {
        config(['app.locale' => 'fr']);

        $user = User::factory()->create(['company_id' => $this->companyId, 'mode' => 'Edit']);
        $school = School::factory()->create(['company_id' => $this->companyId]);
        $course = Course::factory()->create([
            'school_id' => $school->id,
            'name' => 'ISM Bandeau',
            'rate' => 100,
        ]);
        $group = Group::factory()->create(['company_id' => $this->companyId]);

        // Past unbilled session: 2 h x 100 HT = 200 HT / 240 TTC.
        Planning::create([
            'begin' => now()->subDays(3)->setTime(9, 0),
            'end' => now()->subDays(3)->setTime(11, 0),
            'location' => 'na',
            'group_id' => $group->id,
            'course_id' => $course->id,
        ]);
        // Next session.
        Planning::create([
            'begin' => now()->addDays(5)->setTime(9, 0),
            'end' => now()->addDays(5)->setTime(11, 0),
            'location' => 'na',
            'group_id' => $group->id,
            'course_id' => $course->id,
        ]);
        // Outstanding invoice: 120 TTC.
        Invoice::create([
            'id' => '26901',
            'description' => 'Facture bandeau',
            'bill_date' => now()->subDays(10)->toDateString(),
            'amount' => 120,
            'paid_at' => null,
            'company_id' => $this->companyId,
            'school_id' => $school->id,
            'electronic_invoice_status' => ElectronicInvoiceStatus::Ready,
        ]);

        foreach (['courses', 'billing', 'details'] as $panel) {
            $this->actingAs($user)
                ->get(route('school.show', $school).'?panel='.$panel)
                ->assertOk()
                ->assertSee('school-summary-band', false)
                ->assertSee(Money::format(240), false)
                ->assertSee(Money::format(120), false)
                ->assertSee('ISM Bandeau', false);
        }

        // Delete school lives in Details danger zone, not in the courses toolbar.
        $this->actingAs($user)
            ->get(route('school.show', $school).'?panel=courses')
            ->assertOk()
            ->assertSee(__('messages.add_course'), false)
            ->assertDontSee(__('messages.danger_zone'), false);

        $this->actingAs($user)
            ->get(route('school.show', $school).'?panel=details')
            ->assertOk()
            ->assertSee(__('messages.danger_zone'), false)
            ->assertSeeText(__('messages.delete_school'));
    }
}
