<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ExpenseReport;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseReportMonthOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
    }

    public function test_expense_report_cards_list_january_through_december(): void
    {
        $company = Company::factory()->create();
        $admin = User::factory()->create([
            'company_id' => $company->id,
            'status_id' => Status::ADMIN,
            'mode' => 'Edit',
            'password' => 'password',
        ]);

        $december = ExpenseReport::create([
            'company_id' => $company->id,
            'year' => 2026,
            'month' => 12,
            'status' => 'draft',
        ]);
        $march = ExpenseReport::create([
            'company_id' => $company->id,
            'year' => 2026,
            'month' => 3,
            'status' => 'draft',
        ]);
        $january = ExpenseReport::create([
            'company_id' => $company->id,
            'year' => 2026,
            'month' => 1,
            'status' => 'draft',
        ]);

        $this->actingAs($admin)
            ->withSession(['current_year' => 2026])
            ->get(route('treasury.expenses.index'))
            ->assertOk()
            ->assertSeeInOrder([
                route('treasury.reports.show', $january),
                route('treasury.reports.show', $march),
                route('treasury.reports.show', $december),
            ], false);
    }
}
