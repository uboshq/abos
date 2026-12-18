<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\DeliveryChallan;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\DeliveryChallanService;
use App\Modules\Sales\Services\SalesInvoiceService;
use App\Modules\Sales\Services\SalesOrderService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ D4 (20 Dec 2026, CO-র শর্ত): জোনের ডেলিভারি চার্জ বিক্রয় আদেশের বিলে — বিক্রির মূল পথ [[SalesInvoiceService::create()]]।
 *    ১) চালান থেকে বিলে একবারই; ২) সেই বিল বাতিল হলে পরের বিলে, দুই বিলে দুবার নয়; ৩) কমার্স বন্ধ বা অনলাইন নয় এমন আদেশে শূন্য;
 *    ৪) হাতে দেওয়া freight_charge যা দেওয়া তাই।
 */
final class TheDeliveryChargeReachesTheBillOnceTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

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
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');
        Customer::query()->update(['credit_limit' => '1000000000']);

        $this->warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBF', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBF', 'name_en' => 'Web Freight', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $this->warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);
        DeliveryZone::query()->create(['name' => 'Mymensingh city', 'areas' => 'Mymensingh', 'charge' => '60', 'days' => 2, 'is_active' => true]);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_the_charge_goes_on_the_first_bill_only(): void
    {
        $challan = $this->challanOf($this->onlineOrder()->salesOrder()->firstOrFail());

        $first = $this->bill($challan, '1');
        $second = $this->bill($challan, '1');

        $this->assertSame(0, bccomp('60', (string) $first->freight_charge, 4), 'প্রথম বিলে জোনের চার্জ বসেনি');
        $this->assertSame(0, bccomp('0', (string) $second->freight_charge, 4), 'একই আদেশের দ্বিতীয় বিলে চার্জ আবার বসল');
    }

    public function test_a_cancelled_bill_lets_the_next_bill_carry_it_and_never_twice(): void
    {
        $challan = $this->challanOf($this->onlineOrder()->salesOrder()->firstOrFail());

        $first = $this->bill($challan, '1');
        app(SalesInvoiceService::class)->cancel($first, 'ভুল বিল');

        $next = $this->bill($challan, '1');
        $after = $this->bill($challan, '1');

        $this->assertSame(0, bccomp('60', (string) $next->freight_charge, 4), 'বাতিলের পরের বিলে চার্জ ফিরল না');
        $this->assertSame(0, bccomp('0', (string) $after->freight_charge, 4), 'দুই চালু বিলে চার্জ দুবার বসল');
        $this->assertSame(1, SalesInvoice::query()->where('status', '!=', 'cancelled')->where('freight_charge', '>', 0)->count());
    }

    public function test_with_commerce_off_the_bill_has_no_charge(): void
    {
        $challan = $this->challanOf($this->onlineOrder()->salesOrder()->firstOrFail());
        app(SettingsService::class)->set('commerce.enabled', false);

        $this->assertSame(0, bccomp('0', (string) $this->bill($challan, '1')->freight_charge, 4), 'কমার্স বন্ধ, তবু বিলে চার্জ');
    }

    public function test_an_order_that_is_not_online_has_no_charge(): void
    {
        $orders = app(SalesOrderService::class);
        $order = $orders->confirm($orders->create(
            ['customer_id' => Customer::query()->orderBy('id')->value('id'), 'warehouse_id' => $this->warehouse->id, 'trx_date' => now()->toDateString()],
            [['product_id' => $this->tea->id, 'ordered_qty' => '5', 'rate' => '170']],
        ));

        $this->assertSame(0, bccomp('0', (string) $this->bill($this->challanOf($order), '1')->freight_charge, 4), 'অনলাইন নয় এমন আদেশের বিলে চার্জ');
    }

    public function test_a_freight_charge_given_by_hand_is_kept(): void
    {
        $challan = $this->challanOf($this->onlineOrder()->salesOrder()->firstOrFail());

        $this->assertSame(0, bccomp('25', (string) $this->bill($challan, '1', '25')->freight_charge, 4), 'হাতে দেওয়া ভাড়া বদলে গেল');
        $this->assertSame(0, bccomp('0', (string) $this->bill($challan, '1', '0')->freight_charge, 4), 'হাতে দেওয়া শূন্য বদলে গেল');
    }

    private function onlineOrder(): OnlineOrder
    {
        $order = app(OnlineOrders::class)->place($this->shop, [
            'customer_id' => (int) Customer::query()->orderBy('id')->value('id'), 'fulfilment' => 'delivery', 'pay_mode' => 'cod',
            'ship_name' => 'Karim', 'ship_phone' => '01711222333', 'ship_address' => 'House 5', 'ship_area' => 'Mymensingh',
        ], [['product_id' => $this->tea->id, 'qty' => '5']]);

        $this->assertSame(0, bccomp('60', (string) $order->delivery_charge, 4), 'দৃশ্যটাই ভুল — অর্ডারে চার্জ নেই');

        return $order;
    }

    private function challanOf(SalesOrder $order): DeliveryChallan
    {
        $line = $order->lines()->firstOrFail();
        $challans = app(DeliveryChallanService::class);

        return $challans->confirm($challans->create([
            'sales_order_id' => $order->id, 'customer_id' => $order->customer_id, 'warehouse_id' => $order->warehouse_id,
            'trx_date' => now()->toDateString(), 'own_transport' => true,
        ], [['product_id' => $line->product_id, 'sales_order_line_id' => $line->id, 'delivered_qty' => '5', 'rate' => '170']])->fresh());
    }

    private function bill(DeliveryChallan $challan, string $qty, ?string $freight = null): SalesInvoice
    {
        $line = $challan->lines()->firstOrFail();
        $data = ['delivery_challan_id' => $challan->id, 'customer_id' => $challan->customer_id, 'warehouse_id' => $challan->warehouse_id, 'trx_date' => now()->toDateString()];

        if ($freight !== null) {
            $data['freight_charge'] = $freight;
        }

        return app(SalesInvoiceService::class)->create($data, [
            ['product_id' => $line->product_id, 'delivery_challan_line_id' => $line->id, 'qty' => $qty, 'rate' => '170', 'discount' => '0'],
        ]);
    }
}
