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
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Support\SalesOrderStatus;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ডিজিটাল কমার্স D2 (18 Dec 2026): অনলাইন অর্ডার আসলে বিক্রয় আদেশ (এক ইঞ্জিন) —
 * দাম দোকানের তালিকা থেকে (ফর্মের দাম মানা হয় না), মাল ধরা পড়ে (কোম্পানির সুইচ বন্ধ থাকলেও), বাতিলে ছাড়ে;
 * ধাপ তৈরি → হাতে দেওয়া; চাবি ছাড়া কেউ অর্ডার নিতে পারে না; চারটা দরজাই খোলে।
 */
final class AnOnlineOrderIsASalesOrderThatHoldsItsGoodsTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Storefront $shop;

    private Product $tea;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ কোম্পানির সুইচ বন্ধই থাকে — অনলাইন আদেশ তবুও ধরবে
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        $this->warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();

        $list = PriceList::query()->create(['code' => 'TWEB2', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);

        $this->shop = Storefront::query()->create(['code' => 'WEBO', 'name_en' => 'Web', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT', 'show_sold_out' => true]);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $this->warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
    }

    public function test_an_order_taken_by_hand_becomes_a_sales_order_holds_the_goods_and_lets_them_go_on_cancel(): void
    {
        $stock = app(StockService::class);
        $before = $stock->availableQty($this->tea, $this->warehouse);
        $customer = Customer::query()->orderBy('id')->firstOrFail();

        $this->get(route('commerce.order.create', ['shop' => $this->shop->id]))->assertOk()->assertSee($this->tea->code);

        $this->post(route('commerce.order.store'), [
            'shop' => $this->shop->id, 'customer_id' => $customer->id, 'fulfilment' => 'delivery',
            'ship_name' => 'Rahim', 'ship_phone' => '01711-000000', 'ship_address' => 'House 1, Road 2', 'ship_area' => 'Mymensingh',
            // ⛔ ফর্মে লেখা দাম মানা হয় না
            'lines' => [['product_id' => $this->tea->id, 'qty' => '3', 'rate' => '1'], ['product_id' => '', 'qty' => '']],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $order = OnlineOrder::query()->with('salesOrder.lines')->latest('id')->firstOrFail();
        $so = $order->salesOrder;
        $this->assertNotNull($so);
        $this->assertSame(SalesOrderStatus::SOURCE_ONLINE, $so->source, 'অনলাইন অর্ডার বিক্রয় আদেশে উৎস ছাড়া বসল');
        $this->assertSame($this->warehouse->id, (int) $so->warehouse_id);
        $this->assertSame(0, bccomp('170', (string) $so->lines->first()?->rate, 4), 'দাম দোকানের তালিকা থেকে আসেনি');
        $this->assertSame('01711000000', $order->ship_phone);
        $this->assertSame(0, bccomp(bcsub($before, '3', 4), $stock->availableQty($this->tea, $this->warehouse), 4), 'অনলাইন অর্ডার মাল ধরল না');

        $this->get(route('commerce.order.index'))->assertOk()->assertSee($so->document_no);
        $this->get(route('commerce.order.delivery'))->assertOk()->assertSee($so->document_no);
        $this->get(route('commerce.order.pickup'))->assertOk()->assertDontSee($so->document_no);
        $this->get(route('commerce.order.show', $order))->assertOk()->assertSee('House 1, Road 2');

        $this->post(route('commerce.order.cancel', $order), ['reason' => 'Customer changed mind'])->assertSessionHasNoErrors();
        $this->assertSame(OnlineOrderStatus::CANCELLED, $order->fresh()?->status);
        $this->assertSame(0, bccomp($before, $stock->availableQty($this->tea, $this->warehouse), 4), 'বাতিলে ধরা মাল ছাড়ল না');
    }

    public function test_a_pickup_order_moves_ready_then_handed_over_and_needs_a_branch(): void
    {
        $customer = Customer::query()->orderBy('id')->firstOrFail();
        $line = [['product_id' => $this->tea->id, 'qty' => '1']];

        $this->post(route('commerce.order.store'), ['shop' => $this->shop->id, 'customer_id' => $customer->id, 'fulfilment' => 'pickup', 'lines' => $line])
            ->assertSessionHasErrors('pickup_branch_id');

        $this->post(route('commerce.order.store'), ['shop' => $this->shop->id, 'customer_id' => $customer->id, 'fulfilment' => 'pickup',
            'pickup_branch_id' => $this->shop->branch_id, 'lines' => $line])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->latest('id')->firstOrFail();

        // ⛔ ধাপ লাফানো যায় না
        $this->post(route('commerce.order.hand_over', $order))->assertSessionHasErrors('status');
        $this->post(route('commerce.order.ready', $order))->assertSessionHasNoErrors();
        $this->post(route('commerce.order.hand_over', $order))->assertSessionHasNoErrors();
        $this->assertSame(OnlineOrderStatus::HANDED_OVER, $order->fresh()?->status);

        $this->get(route('commerce.order.pickup'))->assertOk()->assertSee((string) $order->salesOrder?->document_no);
        $this->get(route('commerce.aisle.create'))->assertOk();
    }

    public function test_more_than_the_shelf_holds_is_refused_and_nothing_is_written(): void
    {
        $customer = Customer::query()->orderBy('id')->firstOrFail();
        $have = app(StockService::class)->availableQty($this->tea, $this->warehouse);

        $this->post(route('commerce.order.store'), ['shop' => $this->shop->id, 'customer_id' => $customer->id, 'fulfilment' => 'aisle',
            'pickup_branch_id' => $this->shop->branch_id, 'lines' => [['product_id' => $this->tea->id, 'qty' => bcadd($have, '1', 4)]]])
            ->assertSessionHasErrors('lines');

        $this->assertSame(0, OnlineOrder::query()->count());
    }

    public function test_a_stranger_can_neither_see_nor_take_an_order(): void
    {
        $stranger = User::factory()->create();
        $stranger->companies()->attach(CompanyContext::id(), ['is_active' => true]);
        $this->actingAs($stranger);

        $this->get(route('commerce.order.index'))->assertForbidden();
        $this->get(route('commerce.aisle.create'))->assertForbidden();
        $this->post(route('commerce.order.store'), ['shop' => $this->shop->id])->assertForbidden();
    }
}
