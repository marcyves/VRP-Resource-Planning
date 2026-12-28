<?php

namespace Tests\Feature;

use App\Models\Course;
use App\Models\Program;
use App\Models\School;
use App\Models\User;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProgramDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StatusSeeder::class);
        $this->withoutVite();
    }

    public function test_program_with_courses_cannot_be_deleted_and_flashes_in_use(): void
    {
        $user = User::factory()->create();
        $program = Program::factory()->create(['company_id' => $user->company_id]);
        $school = School::factory()->create(['company_id' => $user->company_id]);
        Course::factory()->create([
            'school_id' => $school->id,
            'program_id' => $program->id,
        ]);

        $this->actingAs($user)
            ->delete(route('program.destroy', $program->id))
            ->assertRedirect(route('program.index'))
            ->assertSessionHas('danger', __('messages.program_delete_in_use'));

        $this->assertDatabaseHas('programs', ['id' => $program->id]);
    }

    public function test_empty_program_can_be_deleted(): void
    {
        $user = User::factory()->create();
        $program = Program::factory()->create(['company_id' => $user->company_id]);

        $this->actingAs($user)
            ->delete(route('program.destroy', $program->id))
            ->assertRedirect(route('program.index'))
            ->assertSessionHas('success', __('messages.program_deleted_success'));

        $this->assertDatabaseMissing('programs', ['id' => $program->id]);
    }
}
