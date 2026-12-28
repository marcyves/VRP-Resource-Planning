<?php

namespace Database\Seeders;

use App\Models\Company;
use Illuminate\Database\Seeder;

class CompanySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Company::factory()->create([
            'name' => 'Demo Company',
            'bill_prefix' => 'DEMO',
        ]);
        Company::factory()->create([
            'name' => 'XDM Consulting',
            'bill_prefix' => 'XDM',
        ]);
    }
}
