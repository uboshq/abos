<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Contracts\SalesOrderHolds;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OrderHolds;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Services\DeliveryChallanService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ২৯-এর রিভিউ (Service Mgt) — আটকানো অনলাইন অর্ডারের মাল বিক্রয়ের পর্দা দিয়েও বেরোয় না ([[SalesOrderHolds]]);
 *    কুরিয়ার বুক চলাকালে আটকানো "ব্যস্ত"; বাড়িতে পাঠানোর অর্ডার একসাথে "হাতে দেওয়া" নয়।
 */
final class AHeldOrderCannotLeaveThroughTheSalesScreenTest extends TestCase
{
    use RefreshDatabase;

    public function test_sales_refuses_a_challan_for_a_held_online_order_and_the_courier_lock_is_shared(): void
    {
        $this->seed(DemoSeeder::class);
        Queue::fake();
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ নতুন অনলাইন ক্রেতার শুরুর বাকি-সীমা (CO, 20 Dec 2026) — নিয়ম ক-তে ক্যাশ অন ডেলিভারি সীমায় মাপা হয়, আর নতুন ক্রেতা সীমা ০ নিয়ে
        //   জন্মান; এই পরীক্ষা বাকির নিয়মের নয়, তাই দোকানের নিজের সেটিংয়ে শুরুর সীমা (ch1, 20 Dec 2026)
        app(SettingsService::class)->set('commerce.new_buyer_credit_limit', '1000000');
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBHS', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $shop = Storefront::query()->create(['code' => 'WEBHS', 'name_en' => 'Web Hold Sales', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => Warehouse::query()->where('code', 'WH-MMS')->value('id')]);
        StorefrontProduct::query()->create(['storefront_id' => $shop->id, 'product_id' => $tea->id, 'published' => true]);

        $this->post(route('commerce.storefront.checkout', $shop->public_id),
            ['name' => 'Held Sales Buyer', 'phone' => '01719900041', 'fulfilment' => 'pickup', 'qty' => [$tea->id => '1']])->assertSessionHasNoErrors();
        $order = OnlineOrder::query()->sole();
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);

        // ⛔ কুরিয়ার বুক চলছে (একই Cache তালা) — আটকানো "ব্যস্ত"
        $busy = Cache::lock('commerce.ship.'.$order->id, 60);
        $this->assertTrue($busy->get());
        $this->post(route('commerce.order.hold', $order), ['hold_reason' => 'Wrong colour'])->assertSessionHasErrors('hold_reason');
        $busy->release();

        app(OrderHolds::class)->hold($order, 'Wrong colour', $owner->id);
        $this->assertSame('Wrong colour', app(SalesOrderHolds::class)->heldReason((int) $order->sales_order_id));

        // ⛔ বিক্রয়ের পর্দার চালান — কারণসহ ফেরে
        try {
            app(DeliveryChallanService::class)->create(
                ['customer_id' => $order->customer_id, 'warehouse_id' => $order->warehouse_id, 'sales_order_id' => $order->sales_order_id, 'trx_date' => now()->toDateString()],
                [['product_id' => $tea->id, 'delivered_qty' => '1', 'rate' => '170']],
            );
            $this->fail('a held order made a challan');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('Wrong colour', (string) collect($e->errors())->flatten()->first());
        }

        // ⓘ আটকানো অর্ডারে তালিকায় বাছাইয়ের ঘর নেই
        $this->get(route('commerce.order.index'))->assertOk()->assertDontSee('value="'.$order->public_id.'" form="order-bulk"', false);

        app(OrderHolds::class)->release($order);
        $this->assertNull(app(SalesOrderHolds::class)->heldReason((int) $order->sales_order_id));
    }
}
