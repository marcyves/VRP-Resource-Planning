<?php

namespace Database\Factories;

use App\Models\Program;
use App\Models\School;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Course>
 */
class CourseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Course: '.rand(1, 10),
            'school_id' => School::factory(),
            'sessions' => 8,
            'session_length' => 2.0,
            'year' => '2023',
            'semester' => 'S1',
            'program_id' => Program::factory(),
            'rate' => 87.50,
            'short_name' => 'CRS',
            'active' => true,
        ];
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => [
            'active' => false,
        ]);
    }
}
