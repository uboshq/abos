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

    /*
     * ⓘ ১৬ ডিসেম্বর ২০২৬ রাত (be529ce11, লাইভে) — আন্তর্জাতিক রিটেইলের কর্মসূচি আর নিয়ন্ত্রণে রিটেইল ম্যানেজমেন্ট ৮ থেকে ১৫ ভাগে;
     *    আর ১৫ ডিসেম্বরের নিয়মে (brand = শুধু চেহারা) ABOS/আদিও একই মেনু, একই ভাগ (CO-র সিদ্ধান্ত ক, fc20, ১৯ ডিসেম্বর ২০২৬)।
     *    আগের ৮ ভাগ আর ABOS-এর ৫ সারির মেনু b21b205be-এর।
     */
    /** ⓘ ভাগ (মেনু), প্রতিটার প্রথম সারি — ভাগ একা হলে সারিটাই মেনু, নইলে চাপলে ভিতরের মেনু খোলে */
    private const SECTIONS = [
        'dashboard' => 'pos.dashboard',
        'pos' => 'sales.pos.index',
        'selling' => 'pos.receipts',
        'buying' => 'pos.purchase',
        'store_stock' => 'inventory.count.index',
        'shift' => 'sales.shift.index',
        'loyalty' => 'promotion.loyalty.index',
        // ⓘ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬, 97180a59e): "দাম বদল" এখন + বোতামে — ভাগের প্রথম সারি লেবেল
        'pricing' => 'inventory.label.index',
        'omnichannel' => 'commerce.order.pickup',
        'compliance' => 'pos.mushak_63',
        'control' => 'pos.void_audit',
        'staff' => 'pos.cashiers',
        'devices' => 'pos.registers',
        'reports' => 'pos.reports',
        'settings' => 'pos.kinds',
    ];

    /** ⓘ ভিতরের মেনু — একাধিক সারির ভাগ */
    private const INSIDE = [
        // ⓘ পুরনো পণ্যের বিক্রেতা (পুরনো-পণ্য-বিক্রেতা-পরিকল্পনা, পথ ক, ২৯ ডিসেম্বর ২০২৬) — কেবল ফোন-গ্যাজেটের দোকানে দেখায় (shown_when)
        'selling' => ['pos.receipts', 'sales.return.index', 'pos.held_bills', 'pos.layaway', 'pos.preorders', 'pos.gift_cards', 'pos.store_credit', 'customer.report.show', 'pos.installments', 'pos.e_receipts', 'sales.used_seller.index', 'sales.doctor.index', 'inventory.serial.index', 'pos.warranty'],
        // ⓘ দোকানের ক্রয় কাউন্টার আর তার বিলের তালিকা (54d456005, মালিক ১৮ ডিসেম্বর ২০২৬) — দুটোই কেবল Managio-তে দেখায় (shown_when)
        'buying' => ['pos.purchase', 'purchase.bill.index'],
        'store_stock' => ['inventory.count.index', 'inventory.transfer.index', 'pos.reorder'],
        // ⓘ কার্ড/বিকাশের টাকা মেলানো (CO, ২১ ডিসেম্বর ২০২৬; [[CardSettle]])
        'shift' => ['sales.shift.index', 'pos.cash_in_out', 'pos.card_settle'],
        'loyalty' => ['promotion.loyalty.index', 'promotion.index', 'promotion.coupon.index', 'promotion.report.show', 'pos.memberships', 'promotion.gift.index', 'pos.stamp_cards', 'pos.cashback', 'pos.referrals', 'pos.birthday_rewards', 'pos.bundles', 'pos.happy_hours', 'pos.special_discounts', 'pos.feedback'],
        // ⓘ 97180a59e: গিফট কার্ডের দ্বিতীয় সারি (পুরস্কারের ভাগে) গেছে, "বিক্রি"-র সারি থাকে; দাম বদল আর অন্য শাখার মাল দেখে বিক্রি + বোতামে
        'pricing' => ['inventory.label.index', 'pos.markdowns'],
        'omnichannel' => ['commerce.order.pickup', 'commerce.order.delivery', 'commerce.order.index'],
        'compliance' => ['pos.mushak_63', 'pos.efd_link', 'pos.tax_free'],
        'control' => ['pos.void_audit', 'pos.manager_override', 'pos.cash_variance', 'pos.loss_prevention'],
        'staff' => ['pos.cashiers', 'sales.commission.index', 'sales.target.index'],
        'devices' => ['pos.registers', 'pos.settings', 'pos.display'],
        'settings' => ['pos.kinds', 'pos.emi_plans', 'pos.card_machines', 'pos.settings'],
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
        $this->assertSame(array_keys(self::SECTIONS), $module->nav['panel_sections']);
        /*
         * ⓘ এক সারির ভাগ (ড্যাশবোর্ড, রিপোর্ট) মাথা ছাড়া সরাসরি সারি — মালিক, ১২ ডিসেম্বর ২০২৬ (471c1a87e, নমুনা "ওকে")।
         *   be529ce11 এটা বদলায়নি (কেবল Pos/module.php — ভাগ আর সারি), আর ১৬ ডিসেম্বরের fcca35186 এর উপরেই দাঁড়ানো;
         *   [[ModuleDefinition::editionNav()]] ভাগ থাকলেই বসায়। ⛔ fc20-এ লেখা "আর বসে না" কোডের সাথে মেলেনি (fc22b)।
         */
        $this->assertTrue($module->nav['lone_rows_plain'] ?? false, '⛔ এক সারির ভাগ আবার মাথাসহ — মালিকের ১২ ডিসেম্বরের "ওকে"-র উল্টো');

        $bySection = [];
        foreach ($module->menu as $rows) {
            foreach ($rows as $row) {
                $this->assertArrayHasKey($row['section'] ?? '', self::SECTIONS, "ভাগ ছাড়া সারি: {$row['route']}");
                $bySection[$row['section']][] = (string) $row['route'];
            }
        }

        foreach (self::SECTIONS as $section => $first) {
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
        // ⓘ brand = শুধু চেহারা (১৫ ডিসেম্বর ২০২৬) — ABOS/আদিতেও রিটেইলের একই ভাগ (be529ce11, fc20)
        $this->assertSame(array_keys(self::SECTIONS), $this->posIn('abos')->nav['panel_sections'] ?? null);
        $this->assertSame($this->posIn('managio')->nav['panel_sections'], $this->posIn('abos')->nav['panel_sections']);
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
        // ⓘ be529ce11 (১৬ ডিসেম্বর ২০২৬ রাত, লাইভে) — রিটেইলের পুরো মেনু, Managio-র সাথে এক (fc20)
        $this->assertSame([
            'pos.dashboard',
            'sales.pos.index',
            'pos.receipts',
            'sales.return.index',
            'pos.held_bills',
            'pos.layaway',
            'pos.preorders',
            'pos.gift_cards',
            'pos.store_credit',
            'customer.report.show',
            'pos.installments',
            'pos.e_receipts',
            // ⓘ ২৯ ডিসেম্বর ২০২৬ — কেবল ফোন-গ্যাজেটের দোকানে (shown_when), ডিপোর মেনুতে দেখা যায় না
            'sales.used_seller.index',
            'sales.doctor.index',
            'inventory.serial.index',
            'pos.warranty',
            'pos.purchase',
            'purchase.bill.index',
            'sales.shift.index',
            'pos.cash_in_out',
            'pos.card_settle',
            'inventory.count.index',
            'inventory.transfer.index',
            'pos.reorder',
            'promotion.loyalty.index',
            'promotion.index',
            'promotion.coupon.index',
            // ⓘ "আরও পুরস্কার" বন্ধে অফারের রিপোর্ট পুরস্কারের ভাগে (Managio ছাঁটা, মালিক ২০ ডিসেম্বর ২০২৬; shown_when);
            //   গিফট কার্ডের এই দ্বিতীয় সারি মেনু ছাঁটাই নিয়ম ক-তে গেছে (মালিক, ২২ ডিসেম্বর ২০২৬, 97180a59e) — "বিক্রি"-র সারি থাকে
            'promotion.report.show',
            'pos.memberships',
            'promotion.gift.index',
            'pos.stamp_cards',
            'pos.cashback',
            'pos.referrals',
            'pos.birthday_rewards',
            'pos.bundles',
            'pos.happy_hours',
            'pos.special_discounts',
            'pos.feedback',
            // ⓘ দাম বদল আর অন্য শাখার মাল দেখে বিক্রি এখন + বোতামে (97180a59e)
            'inventory.label.index',
            'pos.markdowns',
            'commerce.order.pickup',
            'commerce.order.delivery',
            'commerce.order.index',
            'pos.mushak_63',
            'pos.efd_link',
            'pos.tax_free',
            'pos.void_audit',
            'pos.manager_override',
            'pos.cash_variance',
            'pos.loss_prevention',
            'pos.cashiers',
            'sales.commission.index',
            'sales.target.index',
            'pos.registers',
            'pos.settings',
            'pos.display',
            'pos.reports',
            'pos.kinds',
            'pos.emi_plans',
            'pos.card_machines',
            'pos.settings',
        ], $routes);
        $this->assertSame($this->routes($this->posIn('managio')), $routes);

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

        $this->actingAs($person)->get(route('pos.receipts'))->assertForbidden();
        $this->actingAs($person)->get(route('pos.dashboard'))->assertForbidden();
        $this->actingAs($person)->get(route('pos.reports'))->assertForbidden();

        $person->givePermissionTo('pos.view');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->actingAs($person->fresh())->get(route('pos.receipts'))->assertOk();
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
