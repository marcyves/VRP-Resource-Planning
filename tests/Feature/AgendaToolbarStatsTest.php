<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Course;
use App\Models\Group;
use App\Models\Planning;
use App\Models\Program;
use App\Models\School;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgendaToolbarStatsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
    }

    public function test_hours_schools_and_budget_live_in_the_period_toolbar(): void
    {
        $html = $this->actingAs($this->makeAdmin()['admin'])
            ->get(route('planning.index'))
            ->assertOk()
            ->assertSee('planning-toolbar__stats', false)
            ->assertSee('planning-toolbar__period', false)
            ->assertSee('planning-view-toggle', false)
            ->assertDontSee('class="page-meta"', false)
            ->getContent();

        $toolbar = $this->toolbarMarkup($html);
        $this->assertStringContainsString('planning-toolbar__stats', $toolbar);
        $this->assertStringContainsString('0 '.mb_strtolower(__('messages.hours')), $toolbar);
        $this->assertStringContainsString('0 '.mb_strtolower(__('messages.schools')), $toolbar);
        $this->assertStringContainsString('0,00 €', $toolbar);
        $this->assertStringContainsString('planning-view-toggle', $toolbar);
        $this->assertLessThan(
            strpos($toolbar, 'planning-toolbar__period'),
            strpos($toolbar, 'planning-toolbar__stats')
        );
    }

    public function test_toolbar_stats_show_period_totals_and_link_when_unbilled(): void
    {
        $context = $this->makeAdmin();
        $school = School::query()->create([
            'name' => 'Client Agenda',
            'code' => 'CAG',
            'company_id' => $context['company']->id,
        ]);
        $program = Program::factory()->create(['company_id' => $context['company']->id]);
        $course = Course::factory()->create([
            'school_id' => $school->id,
            'program_id' => $program->id,
            'year' => 2026,
            'session_length' => 2.0,
            'rate' => 87.50,
            'short_name' => 'CAG1',
        ]);
        $group = Group::query()->create([
            'name' => 'Groupe Agenda',
            'short_name' => 'GAG',
            'company_id' => $context['company']->id,
            'size' => 12,
            'active' => true,
            'year' => 2026,
        ]);

        Planning::create([
            'begin' => '2026-08-18 10:00:00',
            'end' => '2026-08-18 12:00:00',
            'location' => 'na',
            'group_id' => $group->id,
            'course_id' => $course->id,
        ]);

        $html = $this->actingAs($context['admin'])
            ->withSession([
                'current_year' => 2026,
                'current_month' => 8,
            ])
            ->get(route('planning.index'))
            ->assertOk()
            ->getContent();

        $toolbar = $this->toolbarMarkup($html);
        $this->assertStringContainsString('2 '.mb_strtolower(__('messages.hours')), $toolbar);
        $this->assertStringContainsString('1 '.mb_strtolower(__('messages.schools')), $toolbar);
        $this->assertStringContainsString('210,00 €', $toolbar);
        $this->assertStringContainsString('href="'.e(route('billing.prepare')).'"', $toolbar);
        $this->assertStringNotContainsString('class="page-meta"', $html);
    }

    /**
     * @return array{admin: User, company: Company}
     */
    private function makeAdmin(): array
    {
        $company = Company::factory()->create();
        $admin = User::factory()->create([
            'company_id' => $company->id,
            'status_id' => Status::ADMIN,
            'mode' => 'Edit',
            'password' => 'password',
        ]);

        return ['admin' => $admin, 'company' => $company];
    }

    private function toolbarMarkup(string $html): string
    {
        $this->assertTrue(
            (bool) preg_match('/planning-toolbar[\s\S]*?planning-calendar-container/s', $html, $matches),
            'Period toolbar should wrap hours, schools and budget'
        );

        return $matches[0];
    }
}
