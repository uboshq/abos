<?php

declare(strict_types=1);

namespace Tests\Feature\Shell;

use App\Core\Module\ModuleRegistry;
use App\Core\Navigation\LucideIcons;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ প্রতিটা মাস্টার তালিকা নিজের মডিউলে আর মাস্টার ডাটায় — দুই জায়গাতেই; আর তৈরির সারি মেনুতে নয়, "+" বোতামে — মালিক, ৩০ ডিসেম্বর ২০২৬:
 *   "সবগুলোর লিস্টও মাস্টার ডাটায়ও থাকবে, মানে 100% … দুই জায়গাতেই কাজ করা যাবে" · "প্লাস বাটন ক্রিয়েটগুলো প্লাস বাটনে ঢুকবে"।
 */
final class EveryMasterListSitsInMasterDataTooTest extends TestCase
{
    use RefreshDatabase;

    /**
     * `master` দলে লেখা, অথচ আলাদা মাস্টার তালিকা নয় — কারণসহ। ⛔ নতুন তালিকা এখানে নয়, সারিতে `'master_list' => true`।
     *
     * @var array<string, string>
     */
    private const NOT_A_LIST = [
        // একই তালিকার ছাঁকা রূপ — মূল তালিকাটা মাস্টার ডাটায় আছে (গ্রাহক, সরবরাহকারী)
        'customer.index' => 'the customer list, filtered by kind',
        'supplier.index' => 'the supplier list, filtered by kind',
        // মাস্টার ডাটার নিজের লেখা সারি একই ঠিকানায়
        'accounts.coa.index' => 'its own row in master data', 'accounts.till.index' => 'its own row in master data',
        'hr.employee.index' => 'its own row in master data', 'inventory.product.index' => 'its own row in master data',
        'inventory.warehouse.index' => 'its own row in master data',
        // কাজ বা কাগজ, তালিকা নয়
        'accounts.loan.index' => 'loan papers', 'hr.pf.proposal' => 'a proposed change', 'inventory.label.index' => 'prints labels',
        'mail.signature' => 'one person\'s own setting', 'production.cost.whatif' => 'a calculation', 'promotion.gift.index' => 'giving a gift',
        'promotion.loyalty.index' => 'balances of buyers', 'promotion.points.edit' => 'one settings form', 'promotion.points.liability' => 'a balance',
        'promotion.calendar' => 'a calendar of offers', 'restaurant.guest.index' => 'guests are customers', 'inventory.serial.index' => 'a search',
        'commerce.listing.import' => 'an upload', 'inventory.stock.index' => 'stock on hand',
        'beauty.book_now' => 'one link', 'beauty.franchise.redemptions' => 'a register', 'beauty.franchise.inspections' => 'a register',
        'beauty.rota.index' => 'the week\'s rota', 'beauty.rota.attendance' => 'a comparison', 'beauty.backbar.restock' => 'a task',
        'beauty.review.index' => 'feedback', 'beauty.lapsed.index' => 'a follow-up list', 'beauty.renewal.index' => 'a follow-up list',
        'beauty.offer.index' => 'offer results', 'beauty.pms.charges' => 'a matching screen', 'beauty.commission.index' => 'earned commission',
        'service.report.skills' => 'a report', 'service.ewaste.index' => 'a register', 'service.field.index' => 'field jobs', 'service.field.board' => 'a calendar',
        'service.field.day_sheet' => 'a day paper', 'service.today' => 'today\'s work', 'service.picklist' => 'today\'s work', 'service.unbilled' => 'work waiting for a bill',
        'service.part_returns' => 'a matching screen', 'service.books' => 'a matching screen', 'service.costs' => 'costs to post', 'service.van_shrinkage' => 'a shortage list',
        'service.loose_ends' => 'a follow-up list', 'service.month_end' => 'a month-end check', 'service.booking.index' => 'requests', 'service.pickup.index' => 'pickups',
        'service.estimate.index' => 'estimates',
        'pos.feedback' => 'what buyers said', 'pos.mushak_63' => 'tax papers', 'pos.efd_link' => 'one connection', 'pos.tax_free' => 'sales papers',
        'pos.void_audit' => 'a watch list', 'pos.manager_override' => 'a watch list', 'pos.cash_variance' => 'a watch list', 'pos.loss_prevention' => 'a watch list',
        'pos.settings' => 'one settings form', 'pos.display' => 'a screen for the buyer',
        'system_admin.company.profile' => 'one settings form', 'system_admin.package' => 'one page', 'system_admin.login-security' => 'one settings form',
        'system_admin.ownership.show' => 'one task',
    ];

    public function test_every_row_in_a_master_group_is_a_list_shared_with_master_data_or_named_as_something_else(): void
    {
        $forgotten = [];
        $lists = 0;

        foreach (app(ModuleRegistry::class)->all() as $module) {
            if ($module->nav['collects_lists'] ?? false) {
                continue;
            }

            foreach ($module->menu as $group => $rows) {
                foreach ($rows as $row) {
                    if (($row['master_list'] ?? false) === true) {
                        $lists++;

                        continue;
                    }
                    if ($group !== 'master' || str_starts_with((string) $row['route'], 'master_data.') || isset(self::NOT_A_LIST[$row['route']])) {
                        continue;
                    }
                    // ⓘ ধার-নেওয়া সারি (কমার্সের কুপন …) — নিজের মডিউলের সারিই চিহ্নিত
                    if (isset($row['from'])) {
                        continue;
                    }
                    $forgotten[] = $module->code.' '.$row['route'];
                }
            }
        }

        $this->assertGreaterThan(80, $lists, 'চিহ্নিত তালিকা প্রায় নেই — পরীক্ষাটা কিছু মাপছে না।');
        $this->assertSame([], $forgotten, "⛔ এই তালিকাগুলো মাস্টার ডাটায় ওঠে না — সারিতে 'master_list' => true দিন:\n".implode("\n", $forgotten));
    }

    /** ⭐ যা নিজের মডিউলে দেখা যায়, তা মাস্টার ডাটাতেও — একবারই, আর নিজের দল ও চিহ্নসহ */
    public function test_the_owner_finds_each_list_in_both_places(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);

        $menu = collect(app(MenuBuilder::class)->forUser($owner));
        $master = $menu->first(fn (array $m): bool => (bool) (app(ModuleRegistry::class)->get($m['code'])->nav['collects_lists'] ?? false));
        $this->assertNotNull($master, '⛔ মালিকের মেনুতে মাস্টার ডাটা নেই');
        $there = collect($master['groups'])->flatten(1)->map(fn (array $r): string => $this->plain((string) $r['url']));
        $this->assertSame($there->unique()->values()->all(), $there->values()->all(), '⛔ মাস্টার ডাটায় একই তালিকা দুবার');

        $flagged = [];
        foreach (app(ModuleRegistry::class)->all() as $module) {
            foreach ($module->menu as $rows) {
                foreach ($rows as $row) {
                    if (($row['master_list'] ?? false) === true) {
                        $flagged[] = $row['label'];
                    }
                }
            }
        }

        $checked = 0;
        foreach ($menu as $entry) {
            foreach (collect($entry['groups'])->flatten(1) as $row) {
                if ($entry['code'] === $master['code'] || ! in_array($row['key'], $flagged, true) || $row['url'] === null) {
                    continue;
                }
                $checked++;
                $this->assertContains($this->plain($row['url']), $there->all(), "⛔ {$entry['code']} {$row['key']}: মাস্টার ডাটায় নেই");
            }
        }
        $this->assertGreaterThan(25, $checked);
    }

    /** ⛔ তালিকা সোজা খুললে নিজের মডিউলের মেনু; মাস্টার ডাটা থেকে এলে (`_via`) মাস্টার ডাটার — কপিটা নিজের ঘর সাজে না (৩০ ডিসেম্বর ২০২৬) */
    public function test_a_list_opened_directly_keeps_its_own_modules_menu(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);

        foreach (['system_admin.user.index' => 'system_admin', 'notification.templates.index' => 'notification', 'finance.institution.index' => 'accounts'] as $route => $home) {
            $this->get(route($route))->assertOk();
            $this->assertSame([$home], $this->litIn($owner), "⛔ {$route}: সোজা খুললে অন্য মডিউলের মেনু");

            $this->get(route($route, ['_via' => 'master_data']))->assertOk();
            $this->assertSame(['master_data'], $this->litIn($owner), "⛔ {$route}: মাস্টার ডাটা থেকে এলেও মেনু সরে গেছে");

            session()->forget('menu.host');
        }
    }

    /** @return list<string> যে টাইলগুলোয় এই পাতার সারি জ্বলছে */
    private function litIn(User $user): array
    {
        return collect(app(MenuBuilder::class)->forUser($user))
            ->filter(fn (array $m): bool => collect($m['groups'])->flatten(1)->contains(fn (array $r): bool => (bool) ($r['active'] ?? false)))
            ->pluck('code')->unique()->values()->all();
    }

    /** ⓘ SAP আর Dynamic-এর তালিকাতেও প্রতিটার দল আর আলাদা চিহ্ন */
    public function test_each_collected_list_has_a_place_and_its_own_icon_in_every_look(): void
    {
        foreach (['menu-look.php', 'menu-look-unmerged.php'] as $file) {
            $look = require resource_path($file);
            $catalog = $look['modules']['master_data'];
            $icons = array_column($catalog, 1);
            $this->assertSame(array_values(array_unique($icons)), $icons, "⛔ {$file}: মাস্টার ডাটায় একই চিহ্ন দুবার");

            foreach (app(ModuleRegistry::class)->all() as $module) {
                foreach ($module->menu as $rows) {
                    foreach ($rows as $row) {
                        if (($row['master_list'] ?? false) !== true) {
                            continue;
                        }
                        $this->assertArrayHasKey($row['label'], $catalog, "⛔ {$file}: {$row['label']}");
                        $this->assertArrayHasKey($catalog[$row['label']][0], $look['kinds'], "⛔ {$file}: {$row['label']}");
                        $this->assertTrue(LucideIcons::has($catalog[$row['label']][1]), "⛔ {$file}: {$row['label']}");
                    }
                }
            }
        }
    }

    /** ⛔ তৈরির পাতা কোনো মডিউলের মেনুতে সারি নয় — "+" বোতামে আর নিজের তালিকায় */
    public function test_no_create_page_is_a_menu_row(): void
    {
        $found = [];
        foreach (glob(app_path('Modules/*/module.php')) ?: [] as $file) {
            $raw = require $file;
            $menus = [$raw['menu'] ?? [], ...array_filter(array_column((array) ($raw['editions'] ?? []), 'menu'))];
            foreach ($menus as $menu) {
                foreach ($menu as $rows) {
                    foreach ($rows as $row) {
                        if (str_ends_with((string) ($row['route'] ?? ''), '.create')) {
                            $found[] = $raw['code'].' '.$row['route'];
                        }
                    }
                }
            }
        }

        $this->assertSame([], $found, "⛔ তৈরির সারি মেনুতে — config/create_menu.php-তে দিন:\n".implode("\n", $found));
    }

    private function plain(string $url): string
    {
        return (string) preg_replace('/[?&]_via=[a-z_]+$/', '', $url);
    }
}
