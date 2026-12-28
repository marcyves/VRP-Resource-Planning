<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UxQuickWinsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(StatusSeeder::class);
        $this->withoutVite();
    }

    public function test_shell_shows_french_mode_label_dynamic_footer_logo_home_and_confirm_dialog(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create([
            'company_id' => $company->id,
            'status_id' => Status::ADMIN,
            'mode' => 'Browse',
        ]);

        $response = $this->actingAs($user)->get(route('home'));

        $response->assertOk();
        $response->assertSee('Consulter', false);
        $response->assertDontSee('>Browse<', false);
        $response->assertSee('&copy; '.date('Y'), false);
        $response->assertSee('href="'.route('home').'" class="app-sidebar__brand-link"', false);
        $response->assertSee('id="confirm-dialog"', false);
    }
}
