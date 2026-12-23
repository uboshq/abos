<?php

declare(strict_types=1);

namespace Tests\Feature\Managio;

use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ Managio-র ছাঁটা মেনু — ক্রয়, মজুদ আর পুরস্কার (মালিক, ২০ ডিসেম্বর ২০২৬; E:\ABOS\মালিকের-ফাইল\ম্যানেজিও-মেনু-ছাঁটাই-২০-ডিসেম্বর.md)।
 *
 * ⛔ পাহারা: তিন সুইচ ("পূর্ণ ক্রয় পদ্ধতি", "পূর্ণ মজুদ পদ্ধতি", "আরও পুরস্কার পদ্ধতি") Managio-তে ডিফল্ট বন্ধ, ABOS-এ চালু; বন্ধে সরানো
 *   পর্দা মেনুতে নেই আর ঠিকানায় ৪০৪, রাখা পর্দা খোলে; চালু করলে সব ফেরে; প্রমোশন Managio-তে মেনু ছাড়া চলে, তবু তার অফারের পাতা
 *   খোলে; ABOS আগের মতো; আর তাকে বসানোর পর্দা না থাকলে কাউন্টারে কেনা মাল সোজা বিক্রয়যোগ্য।
 */
final class AManagioShopSeesOnlyItsOwnScreensTest extends TestCase
{
    use RefreshDatabase;

    /**
     * ⓘ purchase.part_factory — ক্রয়ের "মান যাচাই" সারি (inventory.qc.index ধার করা) এই চাবিতে চলে (২২ ডিসেম্বর); দোকানের ব্যবসার
     *   ধরন বসালে BusinessKindSetup এটা বন্ধ করে, তাই দোকানের ছবিতে এটাও বন্ধ — কোম্পানির নিজের সুইচ, সংস্করণের লুকানো নয়।
     */
    private const SWITCHES = ['purchase.full_process', 'inventory.full_process', 'pos.more_rewards', 'purchase.part_factory'];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
    }

    protected function tearDown(): void
    {
        config(['abos.edition' => 'abos']);
        parent::tearDown();
    }

    /** ⓘ Managio — সংস্করণ আর তার ডিফল্ট (module.php বুটের সময় পড়া হয়, তাই এখানে হাতে বসানো; ডিফল্ট নিজে আলাদা পরীক্ষায়) */
    private function managio(bool $full = false): void
    {
        config(['abos.edition' => 'managio']);
        foreach (self::SWITCHES as $key) {
            app(SettingsService::class)->set($key, $full);
        }
    }

    /** @return list<array{0: string, 1: array<string, string>}> */
    private static function hidden(): array
    {
        return [
            ['purchase.requisition.index', []], ['purchase.rfq.index', []], ['purchase.contract.index', []], ['purchase.order.index', []],
            ['purchase.company_link.index', []], ['purchase.cost_report.index', []],
            ['purchase.report.show', ['slug' => 'register']], ['purchase.report.show', ['slug' => 'pending-orders']],
            ['purchase.report.show', ['slug' => 'settlement']], ['purchase.report.show', ['slug' => 'return-on-capital']],
            ['inventory.warehouse.index', []], ['inventory.stock.placement', []], ['inventory.stock.issue', []], ['inventory.stock.lot', []],
            ['inventory.qc.index', []], ['inventory.stock.movement', []],
            ['inventory.report.show', ['slug' => 'stock-value']], ['inventory.report.show', ['slug' => 'stock-alerts']],
            ['inventory.report.show', ['slug' => 'lot-trace']], ['inventory.report.show', ['slug' => 'count-vs-book']],
            ['pos.stamp_cards', []], ['pos.cashback', []], ['pos.referrals', []], ['pos.birthday_rewards', []], ['pos.happy_hours', []],
            ['pos.memberships', []], ['pos.special_discounts', []],
        ];
    }

    /** @return list<array{0: string, 1: array<string, string>}> */
    private static function kept(): array
    {
        return [
            ['purchase.bill.index', []], ['purchase.return.index', []], ['pos.purchase', []],
            ['purchase.report.show', ['slug' => 'by-supplier']], ['purchase.report.show', ['slug' => 'analysis']],
            ['purchase.report.show', ['slug' => 'price-history']], ['purchase.report.show', ['slug' => 'payment-due']],
            ['inventory.product.index', []], ['inventory.stock.index', []], ['inventory.stock.opening', []], ['inventory.stock.adjust', []],
            ['inventory.count.index', []], ['inventory.serial.index', []], ['inventory.label.index', []],
            ['inventory.report.show', ['slug' => 'stock-summary']], ['inventory.report.show', ['slug' => 'stock-ledger']],
            ['inventory.report.show', ['slug' => 'replenishment']], ['inventory.report.show', ['slug' => 'slow-dead']],
            ['inventory.report.show', ['slug' => 'adjustments']], ['inventory.stock.age', []],
            ['promotion.index', []], ['promotion.coupon.index', []], ['promotion.loyalty.index', []], ['pos.gift_cards', []],
            ['promotion.report.show', ['slug' => 'discounts']],
        ];
    }

    /** @return list<string> মেনুর সব ঠিকানা */
    private function menuUrls(): array
    {
        $urls = [];
        foreach (app(MenuBuilder::class)->forUser($this->owner, false) as $module) {
            foreach ($module['groups'] as $rows) {
                foreach ($rows as $row) {
                    if (($row['url'] ?? null) !== null) {
                        // ⓘ মেনুর ঠিকানায় কোন মডিউল থেকে খোলা তার চিহ্ন (?_via=…) বসে — পাতাটা একই, তাই তুলনা চিহ্ন ছাড়া (mnr3)
                        $urls[] = rtrim((string) preg_replace('/([?&])_via=[a-z_]+(&|$)/', '$1', (string) $row['url']), '?&');
                    }
                }
            }
        }

        return $urls;
    }

    /** ⓘ ২২ ডিসেম্বর ২০২৬ (মালিক): এক সফটওয়্যার, সবখানে সব চালু — কেবল কোম্পানির নিজের সুইচ বন্ধ করে */
    public function test_the_three_switches_are_on_by_default_everywhere(): void
    {
        foreach (['abos' => true, 'managio' => true] as $edition => $on) {
            config(['abos.edition' => $edition]);
            foreach (['Purchase' => 'purchase.full_process', 'Inventory' => 'inventory.full_process', 'Pos' => 'pos.more_rewards'] as $dir => $key) {
                $raw = require base_path("app/Modules/{$dir}/module.php");
                $declared = collect($raw['settings'])->firstWhere('key', $key);
                $this->assertNotNull($declared, "⛔ {$key} ঘোষিত নয়।");
                $this->assertSame($on, $declared['default'], "⛔ {$edition}-এ {$key}-এর ডিফল্ট ভুল।");
            }
        }
    }

    public function test_in_managio_the_trimmed_screens_are_gone_from_the_menu_and_their_addresses_say_404(): void
    {
        $this->managio();

        $urls = $this->menuUrls();
        foreach (self::hidden() as [$route, $params]) {
            $this->get(route($route, $params))->assertNotFound();
            $this->assertNotContains(route($route, $params), $urls, "⛔ {$route} মেনুতে রয়ে গেল।");
        }
        foreach (self::kept() as [$route, $params]) {
            $this->get(route($route, $params))->assertOk();
        }

        // ⭐ প্রমোশন মেনু ছাড়া চলে — নিজের পাতাগুলো (দিনপঞ্জি) মেনুতে নেই, অফারের পাতা রিটেইলের ভাগ থেকে খোলে
        $this->assertNotContains(route('promotion.calendar'), $urls, '⛔ প্রমোশনের নিজের মেনু Managio-তে দেখা গেল।');
        $this->assertContains(route('promotion.index'), $urls, '⛔ অফারের সারি রিটেইলের ভাগে নেই।');
        // ⓘ মেনু ছাঁটাই, নিয়ম ক (মালিক, ২২ ডিসেম্বর ২০২৬): রিপোর্ট রিপোর্ট-সেন্টারে, মেনুতে নয় (Pos-এর সারি `center_only`) — তবু খোলে
        $this->assertNotContains(route('promotion.report.show', ['slug' => 'discounts']), $urls, '⛔ অফারের রিপোর্ট মেনুতে — নিয়ম ক বলে কেবল রিপোর্ট-সেন্টারে।');
        $this->get(route('promotion.report.show', ['slug' => 'discounts']))->assertOk();
    }

    /** ⭐ লেবেল, মাল গোনা আর IMEI খোঁজ Managio-র মেনুতে একবারই — রিটেইলের ভাগে (গভীর অডিট, ২১ ডিসেম্বর ২০২৬: দুই নামে দুই জায়গায় ছিল) */
    public function test_the_shop_screens_sit_once_in_the_managio_menu(): void
    {
        $this->managio();
        $urls = $this->menuUrls();

        foreach (['inventory.label.index', 'inventory.count.index', 'inventory.serial.index'] as $route) {
            $this->assertSame(1, count(array_keys($urls, route($route), true)), "⛔ {$route} মেনুতে একবার নয়।");
        }

        config(['abos.edition' => 'abos']);
        $abos = $this->menuUrls();
        $this->assertGreaterThanOrEqual(1, count(array_keys($abos, route('inventory.count.index'), true)),
            '⛔ ABOS-এ মজুদের মেনু থেকে মাল গোনা হারাল। মজুদের সারি: '.implode(' ', array_filter($abos, fn (string $u): bool => str_contains($u, '/inventory/'))));
    }

    public function test_switching_them_on_brings_every_screen_back(): void
    {
        $this->managio(full: true);

        foreach ([...self::hidden(), ...self::kept()] as [$route, $params]) {
            $this->get(route($route, $params))->assertOk();
        }
    }

    public function test_abos_keeps_every_screen_as_before(): void
    {
        $urls = $this->menuUrls();
        foreach ([...self::hidden(), ...self::kept()] as [$route, $params]) {
            $this->get(route($route, $params))->assertOk();
        }
        $this->assertContains(route('promotion.calendar'), $urls, '⛔ ABOS-এ প্রমোশনের মেনু হারাল।');
        $this->assertNotContains(route('promotion.report.show', ['slug' => 'discounts']), $this->retailRows(), '⛔ ABOS-এর রিটেইল মেনু বদলাল।');
    }

    /** @return list<string> */
    private function retailRows(): array
    {
        foreach (app(MenuBuilder::class)->forUser($this->owner, false) as $module) {
            if ($module['code'] === 'pos') {
                return collect($module['groups'])->flatten(1)->pluck('url')->filter()->values()->all();
            }
        }

        return [];
    }

    /**
     * ⛔ তাকে বসানোর পর্দা না থাকলে কেনা মাল অবিক্রেয় পড়ে থাকত (ডেমোতে একবার হয়েছিল) — Managio-তে কাউন্টারে কেনা মাল সোজা
     *   বিক্রয়যোগ্য; পূর্ণ পদ্ধতিতে আগের মতো বসানোর অপেক্ষায়।
     */
    public function test_goods_bought_at_the_counter_are_sellable_at_once_without_placement(): void
    {
        app(StandardChart::class)->install();
        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $product = Product::query()->firstOrFail();
        $stock = app(StockService::class);
        $buy = fn (): mixed => $this->post(route('purchase.direct.store'), [
            'supplier_id' => Supplier::query()->firstOrFail()->id,
            'warehouse_id' => $warehouse->id,
            'trx_date' => now()->toDateString(),
            'supplier_bill_no' => 'MGO-'.fake()->unique()->numberBetween(1000, 9999),
            'from' => 'pos',
            'lines' => [['product_id' => $product->id, 'qty' => '10', 'rate' => '60', 'sales_price' => '90']],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->managio();
        $before = $stock->availableQty($product, $warehouse);
        $buy();
        $this->assertSame(0, bccomp(bcsub($stock->availableQty($product, $warehouse), $before, 4), '10', 4), '⛔ Managio-তে কেনা মাল বসানোর অপেক্ষায় আটকে গেল।');
        $this->assertSame(0, bccomp((string) $stock->statesFor($product, $warehouse)['unplaced'], '0', 4));

        // ⓘ পূর্ণ পদ্ধতি — আগের নিয়ম: মাল এসেছে, বিক্রয়যোগ্য হয় বসানোর পরে
        $this->managio(full: true);
        $before = $stock->availableQty($product, $warehouse);
        $buy();
        $this->assertSame(0, bccomp($stock->availableQty($product, $warehouse), $before, 4));
    }
}
