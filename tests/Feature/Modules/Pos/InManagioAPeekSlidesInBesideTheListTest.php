<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ Managio-তে পিক ডান দিক থেকে আসে, পাশে "নতুন ট্যাবে" — মালিকের ok করা নমুনা ২, পর্দা ৩খ (১২ ডিসেম্বর ২০২৬)।
 * ⛔ ABOS/আদির পিক বদলায় না — মাঝখানের পপআপ, নতুন ট্যাবের লিংক নেই।
 */
class InManagioAPeekSlidesInBesideTheListTest extends TestCase
{
    use RefreshDatabase;

    private function page(string $edition): string
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);

        $user = User::factory()->create(['is_active' => true, 'current_company_id' => $company->id]);
        $user->companies()->attach($company->id, ['is_active' => true]);
        $user->givePermissionTo(Permission::findOrCreate('pos.view', 'web'));
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        config(['abos.edition' => $edition]);

        return (string) $this->actingAs($user->fresh())->get(route('pos.dashboard'))->assertOk()->getContent();
    }

    public function test_managio_slides_the_peek_in_from_the_right_with_a_new_tab_link(): void
    {
        $html = $this->page('managio');

        $this->assertStringContainsString('data-peek-side', $html);
        $this->assertStringContainsString('justify-content:flex-end', $html);
        $this->assertMatchesRegularExpression('/target="_blank"\s+rel="noopener"\s+data-peek-new-tab/', $html);
    }

    public function test_abos_keeps_its_centred_peek(): void
    {
        $html = $this->page('abos');

        $this->assertStringNotContainsString('data-peek-side', $html);
        $this->assertStringNotContainsString('data-peek-new-tab', $html);
        $this->assertStringContainsString('justify-content:center;align-items:flex-start', $html);
    }
}
