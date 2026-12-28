<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Course;
use App\Models\Group;
use App\Models\Planning;
use App\Models\Program;
use App\Models\School;
use App\Models\User;
use Database\Seeders\CompanySeeder;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanningViewTest extends TestCase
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

    public function test_planning_index_defaults_to_month_view(): void
    {
        $user = User::factory()->create(['company_id' => $this->companyId]);

        $this->actingAs($user)
            ->get(route('planning.index'))
            ->assertOk()
            ->assertSee(__('messages.month'), false)
            ->assertSee(__('messages.week'), false)
            ->assertSee('planning-view-toggle', false)
            ->assertDontSee('week-agenda', false);
    }

    public function test_planning_index_week_view_renders_seven_day_row(): void
    {
        $user = User::factory()->create(['company_id' => $this->companyId]);

        $this->actingAs($user)
            ->withSession([
                'current_year' => 2026,
                'current_month' => 8,
                'planning_week_start' => '2026-08-17',
            ])
            ->get(route('planning.index', ['view' => 'week']))
            ->assertOk()
            ->assertSee('week-agenda', false)
            ->assertSee('view=week', false)
            // ISO dates only appear on create buttons (Edit mode + course
            // selected, covered below); here the period title proves the week.
            ->assertSee('17–23', false)
            ->assertSee('8h', false)
            ->assertSee('20h', false);
    }

    public function test_planning_previous_in_week_view_goes_back_one_week(): void
    {
        $user = User::factory()->create(['company_id' => $this->companyId]);

        $this->actingAs($user)
            ->withSession([
                'planning_view' => 'week',
                'planning_week_start' => '2026-08-17',
                'current_month' => 8,
                'current_year' => 2026,
            ])
            ->get(route('planning.previous'))
            ->assertOk();

        $this->assertSame('week', session('planning_view'));
        $this->assertSame('2026-08-10', session('planning_week_start'));
    }

    public function test_week_view_matches_sessions_by_full_date_not_day_number(): void
    {
        $user = User::factory()->create(['company_id' => $this->companyId]);
        $school = School::factory()->create(['company_id' => $this->companyId]);
        $program = Program::factory()->create(['company_id' => $this->companyId]);
        $course = Course::factory()->create([
            'school_id' => $school->id,
            'program_id' => $program->id,
            'year' => 2026,
            'short_name' => 'SEP1',
        ]);
        $augustCourse = Course::factory()->create([
            'school_id' => $school->id,
            'program_id' => $program->id,
            'year' => 2026,
            'short_name' => 'AUG1',
        ]);
        $group = Group::factory()->create(['company_id' => $this->companyId]);

        Planning::create([
            'begin' => '2026-09-01 10:00:00',
            'end' => '2026-09-01 12:00:00',
            'location' => 'na',
            'group_id' => $group->id,
            'course_id' => $course->id,
        ]);
        Planning::create([
            'begin' => '2026-08-01 10:00:00',
            'end' => '2026-08-01 12:00:00',
            'location' => 'na',
            'group_id' => $group->id,
            'course_id' => $augustCourse->id,
        ]);

        $html = $this->actingAs($user)
            ->withSession([
                'current_year' => 2026,
                'current_month' => 9,
                'planning_week_start' => '2026-08-31',
            ])
            ->get(route('planning.index', ['view' => 'week']))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('SEP1', $html);
        $this->assertStringNotContainsString('AUG1', $html);
    }

    public function test_month_view_shows_sessions_in_calendar_year_even_when_course_year_differs(): void
    {
        $user = User::factory()->create(['company_id' => $this->companyId]);
        $school = School::factory()->create(['company_id' => $this->companyId]);
        $program = Program::factory()->create(['company_id' => $this->companyId]);
        $course = Course::factory()->create([
            'school_id' => $school->id,
            'program_id' => $program->id,
            'year' => 2026,
            'short_name' => 'C2026',
        ]);
        $group = Group::factory()->create(['company_id' => $this->companyId]);

        Planning::create([
            'begin' => '2027-01-15 10:00:00',
            'end' => '2027-01-15 12:00:00',
            'location' => 'na',
            'group_id' => $group->id,
            'course_id' => $course->id,
        ]);

        $this->actingAs($user)
            ->withSession([
                'current_year' => 2027,
                'current_month' => 1,
            ])
            ->get(route('planning.index'))
            ->assertOk()
            ->assertSee('C2026', false);
    }

    public function test_week_view_offers_slot_create_buttons_when_course_selected(): void
    {
        // Slot create buttons only render in Edit mode with a course selected.
        $user = User::factory()->create(['company_id' => $this->companyId, 'mode' => 'Edit']);
        $school = School::factory()->create(['company_id' => $this->companyId]);
        $program = Program::factory()->create(['company_id' => $this->companyId]);
        $course = Course::factory()->create([
            'school_id' => $school->id,
            'program_id' => $program->id,
        ]);

        $this->actingAs($user)
            ->withSession([
                'course_id' => $course->id,
                'current_year' => 2026,
                'current_month' => 8,
                'planning_week_start' => '2026-08-17',
            ])
            ->get(route('planning.index', ['view' => 'week']))
            ->assertOk()
            ->assertSee('week-agenda__slot--create', false)
            ->assertSee('data-create-hour="10"', false);
    }

    public function test_start_create_from_week_slot_presets_hour(): void
    {
        $user = User::factory()->create(['company_id' => $this->companyId]);
        $school = School::factory()->create(['company_id' => $this->companyId]);
        $program = Program::factory()->create(['company_id' => $this->companyId]);
        $course = Course::factory()->create([
            'school_id' => $school->id,
            'program_id' => $program->id,
        ]);

        $this->actingAs($user)
            ->withSession(['course_id' => $course->id])
            ->post(route('planning.create.start'), [
                'date' => '2026-08-18',
                'hour' => 14,
                'minutes' => 0,
                'course' => $course->id,
            ])
            ->assertRedirect(route('planning.create'));

        $this->assertSame(14, session('planning_create_hour'));
        $this->assertSame(0, session('planning_create_minutes'));
    }

    public function test_create_form_computes_default_end_from_course_session_length(): void
    {
        $user = User::factory()->create();
        $school = School::query()->create([
            'name' => 'School week',
            'company_id' => $user->company_id,
        ]);
        $program = Program::factory()->create(['company_id' => $user->company_id]);
        $course = Course::factory()->create([
            'school_id' => $school->id,
            'program_id' => $program->id,
            'name' => 'Week create course',
            'short_name' => 'WCC',
            'session_length' => 2.0,
            'rate' => 80,
        ]);

        $this->actingAs($user)
            ->withSession(['course_id' => $course->id])
            ->post(route('planning.create.start'), [
                'date' => '2026-08-18',
                'hour' => 14,
                'minutes' => 0,
                'course' => $course->id,
            ])
            ->assertRedirect(route('planning.create'));

        $html = $this->actingAs($user)
            ->get(route('planning.create'))
            ->assertOk()
            ->assertSee(__('messages.duration_standard'), false)
            ->assertSee(__('messages.end'), false)
            ->assertSee('80,00 €/h', false)
            ->getContent();

        $this->assertMatchesRegularExpression('/id="end"[^>]*>[\s\S]*<option value="16"\s+selected/', $html);
        $this->assertMatchesRegularExpression('/name="end_minutes"[^>]*>[\s\S]*<option value="0"\s+selected/', $html);
    }
}
