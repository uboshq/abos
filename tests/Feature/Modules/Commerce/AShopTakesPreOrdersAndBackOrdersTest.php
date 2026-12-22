<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\ShopShelf;
use App\Modules\Commerce\Support\ShelfState;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\SalesOrderService;
use App\Modules\Sales\Support\SalesOrderStatus;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ৬৫ — প্রি-অর্ডার (মজুদ ছাড়িয়েও, আসার দিনসহ; বিক্রয়ের "প্রি-অর্ডার" উৎসে), ব্যাক-অর্ডার (কেবল শেষ হলে),
 *    মজুদের পণ্যের সাথে এক অর্ডারে নয়; কর্মীর ফর্মে চাবি লাগে।
 */
final class AShopTakesPreOrdersAndBackOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_pre_order_goes_past_stock_with_its_date_and_back_order_only_when_sold_out(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন ক্রেতার শুরুর বাকি-সীমা — ক্যাশ অন ডেলিভারি সীমায় মাপা হয় (নিয়ম ক, মালিক ১৭ ডিসেম্বর ২০২৬), শূন্য মানে শূন্য (১ অক্টোবর),
        //    নতুন ক্রেতা সীমা পান কেবল দোকানের সেটিং থেকে (CO, ২০ ডিসেম্বর; ডিফল্ট ০) — এই পরীক্ষা সীমা নিয়ে নয়, তাই যথেষ্ট সীমা
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '100000');
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBAD', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBAD', 'name_en' => 'Web Advance', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        $listing = StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        $stock = (string) app(ShopShelf::class)->linesFor($shop, [$tea])[$tea->id]->sellable;
        $over = bcadd($stock, '5', 0);
        $send = fn (string $phone, string $qty) => $this->post(route('commerce.storefront.checkout', $shop->public_id),
            ['name' => 'Advance Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$tea->id => $qty]]);

        // ⓘ সাধারণ — মজুদের বেশি নয়
        $send('01719650001', $over)->assertSessionHasErrors('lines');

        // ⓘ চাবি ছাড়া বদল নয়; মালিক প্রি-অর্ডার বসান
        $day = now()->addDays(10)->toDateString();
        $this->actingAs(User::factory()->create())->put(route('commerce.listing.advance', $listing), ['advance_mode' => 'preorder', 'available_on' => $day])->assertForbidden();
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->put(route('commerce.listing.advance', $listing), ['advance_mode' => 'nonsense'])->assertSessionHasErrors('advance_mode');
        $this->put(route('commerce.listing.advance', $listing), ['advance_mode' => 'preorder', 'available_on' => $day])->assertSessionHasNoErrors();
        auth()->logout();

        $this->assertSame(ShelfState::PREORDER, app(ShopShelf::class)->linesFor($shop, [$tea])[$tea->id]->state);
        $this->get(route('commerce.storefront.show', $shop->public_id))->assertOk()->assertSee('data-advance="preorder"', false);

        $send('01719650002', $over)->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->latest('id')->firstOrFail();
        $this->assertSame($day, $order->expected_on?->toDateString());
        $this->assertSame(SalesOrderStatus::SOURCE_PREORDER, SalesOrder::acrossBranches()->whereKey($order->sales_order_id)->value('source'));

        // ⓘ আসার দিন পেরোলে আবার সাধারণ
        $this->travel(11)->days();
        $this->assertSame(ShelfState::ON_SALE, app(ShopShelf::class)->linesFor($shop, [$tea])[$tea->id]->state);
        $this->travelBack();

        // ⓘ ব্যাক-অর্ডার — মজুদ থাকলে সাধারণ (বিক্রয়ের অনলাইন উৎস)
        $listing->forceFill(['advance_mode' => 'backorder', 'available_on' => null])->save();
        $this->assertSame(ShelfState::ON_SALE, app(ShopShelf::class)->linesFor($shop, [$tea])[$tea->id]->state);
        $send('01719650003', '1')->assertSessionHasNoErrors();
        $this->assertSame(SalesOrderStatus::SOURCE_ONLINE, SalesOrder::acrossBranches()->whereKey(OnlineOrder::query()->latest('id')->value('sales_order_id'))->value('source'));
    }

    /** ⛔ CO 18 Dec — কোম্পানির "আদেশে মাল ধরা" চালু থাকলেও প্রি-অর্ডার কিছু ধরে না; সাধারণ অর্ডার তবু ধরে */
    public function test_a_pre_order_holds_no_stock_even_when_orders_hold_stock(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন ক্রেতার শুরুর বাকি-সীমা — ক্যাশ অন ডেলিভারি সীমায় মাপা হয় (নিয়ম ক, মালিক ১৭ ডিসেম্বর ২০২৬), শূন্য মানে শূন্য (১ অক্টোবর),
        //    নতুন ক্রেতা সীমা পান কেবল দোকানের সেটিং থেকে (CO, ২০ ডিসেম্বর; ডিফল্ট ০) — এই পরীক্ষা সীমা নিয়ে নয়, তাই যথেষ্ট সীমা
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '100000');
        app(SettingsService::class)->set('sales.reserve_on_order', true);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBAR', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBAR', 'name_en' => 'Web Reserve', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        $listing = StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true,
            'advance_mode' => 'preorder', 'available_on' => now()->addDays(5)->toDateString()]);

        $reserved = fn () => (string) app(StockService::class)->reservedQty($tea, $warehouse);
        $before = $reserved();
        $send = fn (string $phone) => $this->post(route('commerce.storefront.checkout', $shop->public_id),
            ['name' => 'Reserve Buyer', 'phone' => $phone, 'fulfilment' => 'pickup', 'pay_mode' => 'cod', 'qty' => [$tea->id => '2']]);

        $send('01719650011')->assertSessionHasNoErrors();
        $so = SalesOrder::acrossBranches()->whereKey(OnlineOrder::query()->latest('id')->value('sales_order_id'))->firstOrFail();
        $this->assertSame(SalesOrderStatus::SOURCE_PREORDER, $so->source);
        $this->assertFalse(app(SalesOrderService::class)->reservesOnOrder($so));
        $this->assertSame(0, bccomp($before, $reserved(), 4), 'pre-order holds nothing');

        // ⓘ সাধারণ অর্ডার — ধরে
        $listing->forceFill(['advance_mode' => null, 'available_on' => null])->save();
        $send('01719650012')->assertSessionHasNoErrors();
        $this->assertSame(0, bccomp(bcadd($before, '2', 4), $reserved(), 4), 'a normal order still holds');
    }
}
