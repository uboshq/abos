<?php

declare(strict_types=1);

namespace Tests\Feature\Core;

use App\Core\Module\ModuleDefinition;
use App\Core\Module\ModuleRegistry;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * ⭐ রিটেইল ম্যানেজমেন্টের ৮ মেনু — মালিক, ১২ ডিসেম্বর ২০২৬ (নমুনা ২ "ওকে, শুরু করো কাজ")।
 *
 * "এত মডিউলে এত মেনু বাড়াবো না" — Managio-তে দোকানের সব এক মডিউলে: ড্যাশবোর্ড, POS, পারচেজ, সাপ্লায়ার, কাস্টমার, পণ্য ও দাম,
 * রিপোর্ট, সেটিং। ⛔ ABOS/আদিতে POS মডিউলের মেনু যেমন ছিল তেমনই — সাপ্লায়ার, কাস্টমার সেখানে নিজের মডিউলে।
 */
class RetailManagementHasItsOwnEightMenusTest extends TestCase
{
    use RefreshDatabase;

    /** ⓘ ৮ ভাগ (মেনু), প্রতিটার প্রথম সারি — ভাগ একা হলে সারিটাই মেনু, নইলে চাপলে ভিতরের মেনু খোলে */
    private const EIGHT = [
        'dashboard' => 'pos.dashboard', 'pos' => 'sales.pos.index', 'buying' => 'pos.purchase',
        'suppliers' => 'supplier.index', 'customers' => 'customer.index', 'products' => 'inventory.product.index',
        'reports' => 'pos.reports', 'settings' => 'pos.settings',
    ];

    /** ⓘ ভিতরের মেনু — মালিক, ১২ ডিসেম্বর ২০২৬ (ক্রয় কাউন্টারের নমুনা "ওকে") */
    private const INSIDE = [
        'buying' => ['pos.purchase', 'purchase.bill.index', 'purchase.order.index', 'purchase.return.index'],
        // ⓘ ধরন ধরে তালিকা — মালিক, ১৬ ডিসেম্বর ২০২৬ (ডেমোতে সব ধরন চালু)
        'suppliers' => ['supplier.index', 'supplier.index', 'supplier.service.index', 'supplier.service.index', 'supplier.service.index', 'supplier.service.index', 'purchase.payment.index', 'supplier.report.show', 'supplier.report.show', 'accounts.report.show'],
        'products' => ['inventory.product.index', 'inventory.label.index', 'inventory.warehouse.index', 'promotion.index', 'sales.price_change.create'],
        // ⓘ পয়েন্ট খাতা — মালিক, ১৫ ডিসেম্বর ২০২৬
        'customers' => ['customer.index', 'customer.index', 'customer.index', 'customer.index', 'customer.index', 'customer.index', 'customer.index', 'promotion.loyalty.index'],
    ];

    private function posIn(string $edition): ModuleDefinition
    {
        config(['abos.edition' => $edition]);
        $module = (new ModuleRegistry(app_path('Modules'), 'App\\Modules'))->get('pos');
        $this->assertNotNull($module);

        return $module;
    }

    /** @return list<string> */
    private function routes(ModuleDefinition $module): array
    {
        $routes = [];
        foreach ($module->menu as $rows) {
            foreach ($rows as $row) {
                $routes[] = (string) $row['route'];
            }
        }

        return $routes;
    }

    public function test_managio_shows_the_eight_retail_menus_in_the_samples_order(): void
    {
        $module = $this->posIn('managio');
        $this->assertSame(array_keys(self::EIGHT), $module->nav['panel_sections']);
        $this->assertTrue($module->nav['lone_rows_plain']);

        $bySection = [];
        foreach ($module->menu as $rows) {
            foreach ($rows as $row) {
                $this->assertArrayHasKey($row['section'] ?? '', self::EIGHT, "ভাগ ছাড়া সারি: {$row['route']}");
                $bySection[$row['section']][] = (string) $row['route'];
            }
        }

        foreach (self::EIGHT as $section => $first) {
            $expected = self::INSIDE[$section] ?? [$first];
            sort($expected);
            $got = $bySection[$section] ?? [];
            sort($got);
            $this->assertSame($expected, $got, "ভাগ {$section}");
            $this->assertContains($first, $got);
        }
    }

    public function test_abos_and_adi_keep_the_pos_menu_without_sections(): void
    {
        $this->assertArrayNotHasKey('panel_sections', $this->posIn('abos')->nav);
        $this->assertArrayNotHasKey('lone_rows_plain', $this->posIn('abos')->nav);
    }

    public function test_sections_without_a_brand_menu_stop_the_boot(): void
    {
        config(['abos.edition' => 'managio']);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/editions\\.managio\\.panel_sections needs editions\\.managio\\.menu/');

        ModuleDefinition::fromArray([
            'code' => 'shop',
            'name' => ['en' => 'POS', 'bn' => 'POS'],
            'nav' => ['section' => 'business', 'order' => 10],
            'editions' => ['managio' => ['name' => ['en' => 'Retail Management', 'bn' => 'রিটেইল ম্যানেজমেন্ট'], 'panel_sections' => ['a']]],
        ], 'test/module.php', 'App\\Modules\\Shop');
    }

    public function test_abos_and_adi_keep_the_pos_menu_as_it_was(): void
    {
        $routes = $this->routes($this->posIn('abos'));

        $this->assertNotContains('supplier.index', $routes);
        $this->assertNotContains('customer.index', $routes);
        // ⓘ সেটিং-এর পর্দা তৈরি (১২ ডিসেম্বর ২০২৬) — ABOS/আদির POS মেনুতেও "শীঘ্রই"-এর জায়গায় আসল পর্দা
        // ⓘ রিটেইল ক্রয় কাউন্টার (১২ ডিসেম্বর ২০২৬, নমুনার পর্দা ২) — কাউন্টার আর শিফটের মাঝে আসল পর্দা
        // ⭐ কাউন্টার আর শিফট এখন আসল পর্দা (মালিক, ১৩ ডিসেম্বর ২০২৬ রাত: "পজ কাউন্টারটা খুলতেছে না" — ওরা "শীঘ্রই"-তে যেত)
        $this->assertSame(['sales.pos.index', 'pos.purchase', 'sales.shift.index', 'pos.soon', 'pos.settings'], $routes);

        // ⛔ প্রতিটা সারির নাম মেনুর দলে আছে — না থাকলে সারিটা দল ছাড়া নিচে আলগা পড়ে ("POS"/"শিফট", ১৩ ডিসেম্বর ২০২৬ রাত)
        $placed = (require resource_path('menu-look.php'))['modules']['pos'] ?? null;
        $this->assertIsArray($placed, 'menu-look.php-তে POS-এর সারির তালিকা নেই');
        foreach ($this->posIn('abos')->menu as $rows) {
            foreach ($rows as $row) {
                $this->assertArrayHasKey((string) $row['label'], $placed, "POS মেনুর সারি দল পায়নি: {$row['label']}");
            }
        }
    }

    public function test_every_retail_menu_opens_a_real_address(): void
    {
        foreach ($this->routes($this->posIn('managio')) as $route) {
            $this->assertTrue(Route::has($route), "রিটেইল মেনুর ঠিকানা নেই: {$route}");
        }
    }

    public function test_the_retail_pages_open_with_the_pos_key_and_stay_shut_without_it(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        Permission::findOrCreate('pos.view', 'web');

        $person = User::factory()->create(['current_company_id' => $company->id]);
        $person->companies()->attach($company->id);

        $this->actingAs($person)->get(route('pos.soon', ['page' => 'counter']))->assertForbidden();
        $this->actingAs($person)->get(route('pos.dashboard'))->assertForbidden();
        $this->actingAs($person)->get(route('pos.reports'))->assertForbidden();

        $person->givePermissionTo('pos.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($person->fresh())->get(route('pos.soon', ['page' => 'counter']))->assertOk();
        // ⛔ কাউন্টার দেখার চাবিতে সেটিং বদলানো যায় না — আলাদা চাবি pos.settings.manage
        $this->actingAs($person->fresh())->get(route('pos.settings'))->assertForbidden();
        $this->actingAs($person->fresh())->get(route('pos.dashboard'))->assertOk();
        $this->actingAs($person->fresh())->get(route('pos.reports'))->assertOk();
    }

    public function test_a_retail_row_borrowing_another_modules_page_must_say_whose_it_is(): void
    {
        config(['abos.edition' => 'managio']);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches("/borrowed from 'supplier'/");

        ModuleDefinition::fromArray([
            'code' => 'shop',
            'name' => ['en' => 'POS', 'bn' => 'POS'],
            'nav' => ['section' => 'business', 'order' => 10],
            'permissions' => ['shop.view'],
            'editions' => ['managio' => [
                'name' => ['en' => 'Retail Management', 'bn' => 'রিটেইল ম্যানেজমেন্ট'],
                'menu' => ['master' => [['label' => 'x', 'route' => 'customer.index', 'permission' => 'customer.view', 'from' => 'supplier']]],
            ]],
        ], 'test/module.php', 'App\\Modules\\Shop');
    }

    public function test_a_retail_menu_that_is_not_a_map_stops_the_boot(): void
    {
        config(['abos.edition' => 'abos']);
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/editions\\.managio\\.menu must be a map/');

        ModuleDefinition::fromArray([
            'code' => 'shop',
            'name' => ['en' => 'POS', 'bn' => 'POS'],
            'nav' => ['section' => 'business', 'order' => 10],
            'editions' => ['managio' => ['name' => ['en' => 'Retail Management', 'bn' => 'রিটেইল ম্যানেজমেন্ট'], 'menu' => 'supplier.index']],
        ], 'test/module.php', 'App\\Modules\\Shop');
    }

    /** ⓘ OneNameInTwoMenus-এর একই নিয়ম, Managio-র মেনুতে — এক নাম দুই পর্দায় গেলে দোকানদার জানবেন না কোনটায় ঢুকবেন */
    public function test_in_managio_no_menu_name_leads_to_two_screens(): void
    {
        config(['abos.edition' => 'managio']);
        $registry = new ModuleRegistry(app_path('Modules'), 'App\\Modules');

        foreach (['bn', 'en'] as $locale) {
            $byName = [];
            foreach ($registry->all() as $module) {
                foreach ($module->menu as $rows) {
                    foreach ($rows as $row) {
                        $byName[(string) __($row['label'], [], $locale)][$row['route']] = "{$module->code} → {$row['route']}";
                    }
                }
            }

            $clashes = array_filter($byName, fn (array $targets): bool => count($targets) > 1);
            $this->assertSame([], $clashes, "[{$locale}] Managio-তে এক নাম, একাধিক পর্দা");
        }
    }
}
