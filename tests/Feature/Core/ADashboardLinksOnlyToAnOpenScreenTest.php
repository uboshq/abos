<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\OpenLink;
use App\Models\Company;
use App\Models\User;
use App\Modules\MasterData\Support\MasterLists;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * A dashboard figure links only to a screen that opens (owner, 20 Dec 2026; Managio demo: 13 KPI tiles and "Details →"
 * went to a 404, and "My backup" sat in the menu of a manager who got a 403).
 *
 * Claims:
 *  - OpenLink gives the door's answer: a switched-off screen gives '', an open one keeps its address;
 *  - links it cannot judge (another host, '#', an unknown address) are left alone;
 *  - the chart board draws no "Details →" and no tile link to a closed screen, and keeps the figure;
 *  - every dashboard view that draws a link asks OpenLink first;
 *  - the "My backup" row is shown by the backup door's own owner check, not by a permission key.
 */
final class ADashboardLinksOnlyToAnOpenScreenTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $owner = app(\App\Core\Services\Ownership::class)->activeOwnersIn($company->id)->first();
        $this->assertInstanceOf(User::class, $owner, 'the setup is wrong: the demo company has no owner');
        $this->owner = $owner;
        $this->actingAs($this->owner);
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
    }

    public function test_a_switched_off_screen_gets_no_link_and_an_open_one_keeps_it(): void
    {
        $url = route('master_data.location.index');

        app(SettingsService::class)->set(MasterLists::SETTING, true);
        $this->assertTrue(OpenLink::opens($url), 'the setup is wrong: locations should be open');

        app(SettingsService::class)->set(MasterLists::SETTING, false);
        $this->assertFalse(OpenLink::opens($url), 'a switched-off screen still gets a link');
        $this->assertSame('', OpenLink::of($url));

        $open = route('sales.invoice.index');
        $this->assertSame($open, OpenLink::of($open));
    }

    public function test_links_it_cannot_judge_are_left_alone(): void
    {
        foreach (['#rows', 'mailto:a@b.test', 'https://example.test/purchase/orders', url('/no-such-address-here')] as $href) {
            $this->assertSame($href, OpenLink::of($href), $href);
        }

        $this->assertSame('', OpenLink::of(''));
        $this->assertSame('', OpenLink::of(null));
    }

    public function test_the_chart_board_draws_no_link_to_a_closed_screen(): void
    {
        app(SettingsService::class)->set(MasterLists::SETTING, false);
        $closed = route('master_data.location.index');
        $open = route('sales.invoice.index');

        $card = fn (string $title, string $href) => ['kind' => 'kpis', 'title' => $title, 'value' => '', 'sub' => '', 'colour' => 'var(--color-brand-600)',
            'legend' => [], 'href' => $href, 'data' => ['items' => [['label' => $title.' item', 'value' => '4', 'note' => '', 'hint' => '', 'tone' => 'neutral', 'href' => $href, 'up' => null]]]];

        $html = Blade::render('@include("dashboard.viz-board", ["vizCards" => $cards])', ['cards' => [$card('Closed', $closed), $card('Open', $open)]]);

        $this->assertStringNotContainsString('href="'.$closed.'"', $html, 'a figure still links to a closed screen');
        $this->assertStringContainsString('href="'.$open.'"', $html, 'an open screen lost its link');
        $this->assertStringContainsString('Closed item', $html, 'the figure itself must stay, only the link goes');
    }

    public function test_every_dashboard_view_that_draws_a_link_asks_first(): void
    {
        $views = [
            'resources/views/dashboard/viz-board.blade.php' => 2,
            'resources/views/dashboard/module-v2.blade.php' => 4,
            'resources/views/dashboard/module.blade.php' => 7,
            'resources/views/dashboard/watch-box.blade.php' => 1,
            'resources/views/components/dashboard/board-chart.blade.php' => 2,
            'resources/views/components/dashboard/chart.blade.php' => 2,
            'resources/views/components/dashboard/hero-listing.blade.php' => 1,
            'resources/views/workspace/partials/home-tile.blade.php' => 1,
        ];

        foreach ($views as $file => $asks) {
            $source = (string) file_get_contents(base_path($file));
            $this->assertSame($asks, substr_count($source, 'OpenLink::of('), "{$file} draws a dashboard link without asking whether its screen opens");
        }
    }

    public function test_my_backup_shows_only_where_its_door_opens(): void
    {
        // ⓘ ২১ ডিসেম্বর ২০২৬ (bf3c81a1e): মেনুতে "আমার ব্যাকআপ" একটাই — সার্ভারের কপির পাতা সেখানকার তৃতীয় বাক্স থেকে খোলে, একই দরজা জিজ্ঞেস করে
        $page = (string) file_get_contents(base_path('app/Modules/SystemAdmin/Resources/views/own-backup/index.blade.php'));
        $this->assertStringContainsString('@if (\\App\\Http\\Controllers\\Platform\\CompanyBackupController::shownInMenu())', $page, '⛔ সার্ভারের কপির বাক্স দরজা না জিজ্ঞেস করে আঁকা');
        $this->assertStringContainsString("route('platform.cbk.index')", $page, '⛔ সার্ভারের কপির পাতায় যাওয়ার পথ নেই');

        config(['abos.platform.enabled' => true]);
        $this->assertTrue(\App\Http\Controllers\Platform\CompanyBackupController::shownInMenu(), 'the owner must see his backup row');

        $manager = User::factory()->create(['is_active' => true]);
        $this->actingAs($manager);
        $this->assertFalse(\App\Http\Controllers\Platform\CompanyBackupController::shownInMenu(), 'a non-owner saw a row that answers 403');

        config(['abos.platform.enabled' => false]);
        $this->actingAs($this->owner);
        $this->assertFalse(\App\Http\Controllers\Platform\CompanyBackupController::shownInMenu(), 'with the platform off the door is 404');
    }
}
