<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Course;
use App\Models\Group;
use App\Models\GroupCourse;
use App\Models\Program;
use App\Models\School;
use App\Models\User;
use App\Support\SchoolContext;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GroupCourseLinkRulesTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StatusSeeder::class);
        $this->companyId = Company::factory()->create()->id;
    }

    private function makeSchool(string $context): School
    {
        return School::create([
            'name' => 'School '.$context,
            'company_id' => $this->companyId,
            'context' => $context,
        ]);
    }

    private function makeCourse(School $school): Course
    {
        $program = Program::factory()->create(['company_id' => $this->companyId]);

        return Course::factory()->create([
            'school_id' => $school->id,
            'program_id' => $program->id,
        ]);
    }

    public function test_group_index_lists_groups(): void
    {
        $user = User::factory()->create(['company_id' => $this->companyId]);

        Group::create([
            'name' => 'Visible Group',
            'short_name' => 'VG1',
            'size' => 5,
            'company_id' => $this->companyId,
            'active' => true,
            'year' => now()->format('Y'),
        ]);

        $this->actingAs($user)
            ->get(route('group.index'))
            ->assertOk()
            ->assertSee('Visible Group', false);
    }

    public function test_education_allows_second_course_link(): void
    {
        $user = User::factory()->create(['company_id' => $this->companyId, 'mode' => 'Edit']);
        $school = $this->makeSchool(SchoolContext::EDUCATION);
        $courseA = $this->makeCourse($school);
        $courseB = $this->makeCourse($school);

        $group = Group::create([
            'name' => 'G1',
            'short_name' => 'G1X',
            'size' => 10,
            'company_id' => $this->companyId,
            'active' => true,
            'year' => now()->format('Y'),
        ]);

        GroupCourse::create([
            'group_id' => $group->id,
            'course_id' => $courseA->id,
        ]);

        $this->actingAs($user)
            ->withSession(['course_id' => $courseB->id, 'course' => $courseB->name])
            ->post(route('group.link', $group->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue(
            GroupCourse::where('group_id', $group->id)->where('course_id', $courseB->id)->exists()
        );
    }

    public function test_mentoring_allows_second_activity_link(): void
    {
        $user = User::factory()->create(['company_id' => $this->companyId]);
        $school = $this->makeSchool(SchoolContext::MENTORING);
        $courseA = $this->makeCourse($school);
        $courseB = $this->makeCourse($school);

        $group = Group::create([
            'name' => 'Student',
            'short_name' => 'STU',
            'size' => 1,
            'company_id' => $this->companyId,
            'active' => true,
            'year' => now()->format('Y'),
        ]);

        GroupCourse::create([
            'group_id' => $group->id,
            'course_id' => $courseA->id,
        ]);

        $this->actingAs($user)
            ->withSession(['course_id' => $courseB->id, 'course' => $courseB->name])
            ->post(route('group.link', $group->id))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue(
            GroupCourse::where('group_id', $group->id)->where('course_id', $courseB->id)->exists()
        );
    }

    public function test_education_course_show_shows_available_groups_section(): void
    {
        config(['app.locale' => 'fr']);

        $user = User::factory()->create(['company_id' => $this->companyId, 'mode' => 'Edit']);
        $school = $this->makeSchool(SchoolContext::EDUCATION);
        $course = $this->makeCourse($school);

        $this->actingAs($user)
            ->get(route('course.show', $course->id))
            ->assertOk()
            ->assertSee(__('messages.groups_available'), false);
    }

    public function test_mentoring_course_show_shows_available_students_section(): void
    {
        config(['app.locale' => 'fr']);

        $user = User::factory()->create(['company_id' => $this->companyId, 'mode' => 'Edit']);
        $school = $this->makeSchool(SchoolContext::MENTORING);
        $course = $this->makeCourse($school);

        $this->actingAs($user)
            ->get(route('course.show', $course->id))
            ->assertOk()
            ->assertSee('Étudiants disponibles', false);
    }
}
