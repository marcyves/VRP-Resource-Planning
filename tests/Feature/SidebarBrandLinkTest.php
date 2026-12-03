<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Status;
use App\Models\User;
use Database\Seeders\StatusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarBrandLinkTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(StatusSeeder::class);
    }

    public function test_tenant_brand_is_a_single_link_to_invoice_summary(): void
    {
        $company = Company::factory()->create(['name' => 'XDM Consulting']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'status_id' => Status::ADMIN,
            'mode' => 'Edit',
        ]);

        $html = $this->actingAs($user)
            ->get(route('planning.index'))
            ->assertOk()
            ->getContent();

        $brand = $this->brandMarkup($html);
        $treasury = e(route('treasury.index'));

        $this->assertStringContainsString('href="'.$treasury.'" class="app-sidebar__brand-link"', $brand);
        $this->assertStringContainsString('XDM Consulting', $brand);
        $this->assertStringContainsString(e(config('app.name')), $brand);
        $this->assertSame(1, substr_count($brand, 'href="'));
        $this->assertStringNotContainsString(e(route('planning.index')), $brand);
        $this->assertStringNotContainsString(e(route('company.show')), $brand);
    }

    public function test_following_the_company_name_opens_synthese_not_agenda(): void
    {
        $company = Company::factory()->create(['name' => 'Atelier Bandeau']);
        $user = User::factory()->create([
            'company_id' => $company->id,
            'status_id' => Status::ADMIN,
            'mode' => 'Edit',
        ]);

        $html = $this->actingAs($user)
            ->get(route('planning.index'))
            ->assertOk()
            ->getContent();

        $this->assertTrue(
            (bool) preg_match('/href="([^"]+)" class="app-sidebar__brand-link"/', $this->brandMarkup($html), $matches)
        );
        $this->assertSame(route('treasury.index'), html_entity_decode($matches[1], ENT_QUOTES, 'UTF-8'));

        $this->actingAs($user)
            ->get($matches[1])
            ->assertOk()
            ->assertSee(__('messages.summary'), false)
            ->assertSee(__('messages.invoice_dashboard_title', ['year' => now()->year]), false)
            ->assertSee('module-tabs', false)
            ->assertSee('invoice-dashboard', false);
    }

    public function test_super_admin_brand_still_opens_companies(): void
    {
        $user = User::factory()->create([
            'company_id' => null,
            'status_id' => Status::superAdminId(),
        ]);

        $html = $this->actingAs($user)
            ->get(route('super-admin.companies.index'))
            ->assertOk()
            ->getContent();

        $brand = $this->brandMarkup($html);
        $this->assertStringContainsString(
            'href="'.e(route('super-admin.companies.index')).'" class="app-sidebar__brand-link"',
            $brand
        );
        $this->assertStringNotContainsString(e(route('treasury.index')), $brand);
        $this->assertStringNotContainsString(e(route('planning.index')), $brand);
    }

    private function brandMarkup(string $html): string
    {
        $this->assertTrue(
            (bool) preg_match('/class="app-sidebar__brand"(.*?)class="app-sidebar__nav"/s', $html, $matches),
            'Sidebar brand block should be present'
        );

        return $matches[1];
    }
}
