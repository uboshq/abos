<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Tests\Concerns\MigratesFreshForRealCommits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৭২ — দুই ক্রেতা, শেষ একটা মাল, একই মুহূর্তে ([[TwoCountersRaceTest]]-এর অনলাইন জোড়া)।
 * ⓘ অর্ডার বসার লেনদেনে মাল ধরা হয় পণ্যের সারিতে তালা দিয়ে ([[SalesOrderService::confirm()]] → [[StockLock]]):
 *    প্রথম ক্রেতার লেনদেন শেষ না হলে দ্বিতীয়জন একই সারিতে ঢুকতে পারেন না; শেষ হলে দ্বিতীয়জন "নেই" পান — মজুদ ঋণাত্মক নয়।
 * ⓘ RefreshDatabase নয় — এক লেনদেনে মোড়া থাকলে দ্বিতীয় সংযোগ কিছুই দেখত না; তাই DatabaseMigrations আর নিজের আবর্জনা তোলা।
 */
final class TwoBuyersRaceForTheLastUnitOnlineTest extends TestCase
{
    use MigratesFreshForRealCommits;

    private Storefront $shop;

    private Product $item;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন ক্রেতার শুরুর বাকি-সীমা — ক্যাশ অন ডেলিভারি সীমায় মাপা হয় (নিয়ম ক, মালিক ১৭ ডিসেম্বর ২০২৬), শূন্য মানে শূন্য (১ অক্টোবর),
        //    নতুন ক্রেতা সীমা পান কেবল দোকানের সেটিং থেকে (CO, ২০ ডিসেম্বর; ডিফল্ট ০) — এই পরীক্ষা সীমা নিয়ে নয়, তাই যথেষ্ট সীমা
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '100000');

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $this->warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->item = Product::query()->create(['code' => 'RACE-1', 'name_en' => 'Last Unit Tea', 'name_bn' => 'Last Unit Tea', 'unit_id' => $tea->unit_id, 'is_active' => true]);
        app(StockService::class)->move(product: $this->item, warehouse: $this->warehouse, sourceType: 'test_opening', sourceId: 1, floor: '1');

        $list = PriceList::query()->create(['code' => 'TWEBRC', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->item->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBRC', 'name_en' => 'Web Race', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $this->warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->item->id, 'published' => true]);
        DeliveryZone::query()->create(['name' => 'Mymensingh city', 'areas' => 'Mymensingh', 'charge' => '60', 'days' => 2, 'is_active' => true]);

        // ⓘ দ্বিতীয় ক্রেতা — আলাদা সংযোগ, একই ডাটাবেস; তালার অপেক্ষা এক সেকেন্ড
        config(['database.connections.buyer_two' => config('database.connections.mysql')]);
        DB::purge('buyer_two');
        DB::connection('buyer_two')->statement('SET SESSION innodb_lock_wait_timeout = 1');
    }

    protected function tearDown(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        foreach (DB::select('SHOW TABLES') as $row) {
            $table = array_values((array) $row)[0];
            if ($table !== 'migrations') {
                DB::table($table)->truncate();
            }
        }
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        DB::purge('buyer_two');

        parent::tearDown();
    }

    public function test_the_second_buyer_waits_while_the_first_takes_the_last_unit(): void
    {
        DB::beginTransaction();

        try {
            // ⓘ প্রথম ক্রেতা শেষ মালটা ধরেছেন — লেনদেন এখনো শেষ হয়নি
            $this->buy('01719720001')->assertSessionHasNoErrors();
            $this->assertSame(1, OnlineOrder::query()->count());

            $this->expectException(QueryException::class);

            // ⛔ দ্বিতীয় ক্রেতা একই পণ্যের সারিতে তালা চাইতে গিয়ে আটকে যান
            DB::connection('buyer_two')->transaction(fn () => DB::connection('buyer_two')
                ->table('inv_products')->where('id', $this->item->id)->lockForUpdate()->first());
        } finally {
            DB::rollBack();
        }
    }

    public function test_after_the_first_order_the_second_buyer_is_refused_and_stock_never_goes_below_zero(): void
    {
        $this->buy('01719720001')->assertSessionHasNoErrors();
        $this->buy('01719720002')->assertSessionHasErrors();

        $this->assertSame(1, OnlineOrder::query()->count());
        $this->assertSame(0, bccomp(app(StockService::class)->availableQty($this->item, $this->warehouse), '0', 4));
        $this->assertSame(0, bccomp(app(StockService::class)->reservedQty($this->item, $this->warehouse), '1', 4));
    }

    private function buy(string $phone): TestResponse
    {
        return $this->post(route('commerce.storefront.checkout', $this->shop->public_id), ['name' => 'Race Buyer', 'phone' => $phone,
            'fulfilment' => 'delivery', 'ship_address' => 'House 7', 'ship_area' => 'Mymensingh', 'pay_mode' => 'cod', 'qty' => [$this->item->id => '1']]);
    }
}
