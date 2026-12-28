<?php

namespace Database\Factories;

use App\Models\Company;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Group>
 */
class GroupFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Group: '.rand(1, 10),
            'company_id' => Company::factory(),
            'short_name' => 'GRP',
            'size' => 15,
            'active' => true,
            'year' => '2026',
        ];
    }
}
