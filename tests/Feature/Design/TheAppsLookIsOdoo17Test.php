<?php

declare(strict_types=1);

namespace Tests\Feature\Design;

use App\Core\Support\CompanyContext;
use App\Core\Support\LookRegistry;
use App\Core\Support\PageCss;
use App\Core\Support\Ui;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ "Apps" = Odoo 17 Enterprise — সাদা ৪৬px বার, অ্যাপের মেনু বারের ভিতরে, হোম = Home Menu।
 *
 * মালিক, ৩০ নভেম্বর ২০২৬: "অরিজিনালে যা যা আছে 100% তাই তাই নেবা"; সাদা বার কো-অর্ডিনেটরের রায়, Odoo-র নিজের 17.0 ডকসের
 * ছবি ধরে (`NEXUS ERP/design-references/looks/odoo-17/CHECKLIST.md`)।
 *
 * দাবিগুলো: বার সাদা আর বেগুনি কেবল "নতুন"-এ; মেনুর আলাদা সারি নেই, মেনু বারে; হোমে অ্যাপের মেনু, আর হোমের পুরনো অংশ নিচে
 * থেকেই যায় — কোনো সংখ্যা হারায় না; অন্য রূপে এর কিছুই বসে না।
 */
class TheAppsLookIsOdoo17Test extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->user = User::query()->where('email', 'owner@abos.test')->firstOrFail();
    }

    private function seeAs(string $look, string $route = 'dashboard'): string
    {
        $this->user->forceFill(['ui' => $look])->save();

        return (string) $this->actingAs($this->user)->get(route($route))->assertOk()->getContent();
    }

    public function test_the_bar_is_odoo_17_enterprise_white_and_the_purple_is_only_on_new(): void
    {
        $light = LookRegistry::tokens('apps', 'light');

        $this->assertSame('#ffffff', $light['--color-topbar'], '⛔ Odoo 17 Enterprise-এর বার সাদা — বেগুনি বার Odoo 16/Community-র।');
        $this->assertSame('#017e84', $light['--color-link'], 'লিংক আর অঙ্ক Odoo-র টিল ($o-enterprise-action-color)।');
        $this->assertSame('4px', $light['--radius-field'], 'কোণ ৪px ($o-border-radius)।');
        $this->assertSame('none', Ui::topnav('apps'), '⛔ অ্যাপের মেনুর আলাদা সারি — Odoo 17-এ মেনু বারের ভিতরে।');
        $this->assertSame(['resources/css/apps-look.css'], PageCss::look('apps'));
    }

    public function test_the_app_menus_sit_in_the_bar_next_to_the_app_name(): void
    {
        $html = $this->seeAs('apps', 'sales.invoice.index');

        $this->assertStringContainsString('data-odoo-menus', $html, 'অ্যাপের মেনু বারে বসেনি।');
        $this->assertStringContainsString('data-app-menu', $html);
        $this->assertStringNotContainsString('<nav class="topnav', $html, '⛔ মেনুর আলাদা সারি ফিরে এসেছে।');
    }

    public function test_the_home_is_the_home_menu_and_nothing_below_it_is_lost(): void
    {
        $html = $this->seeAs('apps');

        $this->assertStringContainsString('data-odoo-home', $html, 'Odoo-র Home Menu আঁকা হয়নি।');
        $this->assertStringContainsString('data-home-units', $html, '⛔ হোমের পুরনো অংশ (চার্ট, সূচক, টাকার বাক্স) হারাল।');

        foreach (['rose', 'navy', 'blue', 'dynamic'] as $look) {
            $other = $this->seeAs($look);
            $this->assertStringNotContainsString('data-odoo-home', $other, "Odoo-র Home Menu '{$look}' রূপেও বসল।");
            $this->assertStringNotContainsString('data-odoo-menus', $other, "Odoo-র মেনু '{$look}' রূপেও বসল।");
        }
    }
}
