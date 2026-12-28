<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseFormRenderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StatusSeeder::class);
        $this->withoutVite();
    }

    public function test_create_expense_form_tag_is_not_leaked_as_text(): void
    {
        $user = User::factory()->create();

        $html = $this->actingAs($user)
            ->get(route('treasury.expenses.create'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString(
            '<form',
            $html
        );
        $this->assertStringContainsString(
            'class="group-form treasury-expense-form nice-form"',
            $html
        );
        $this->assertStringNotContainsString(
            '<form>'."\n".'            class=',
            $html
        );
    }

    public function test_recurring_expense_errors_are_translated_and_clean(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('treasury.expenses.store'), [
                'expense_date' => '2026-12-28',
                'label' => 'Abonnement',
                'amount' => 10,
                'is_recurring' => 1,
            ])
            ->assertSessionHasErrors([
                'recurring_frequency' => __('messages.recurring_frequency_required'),
                'recurring_until' => __('messages.recurring_until_required'),
            ]);
    }
}
