<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\Hub;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Rider;
use App\Modules\Commerce\Models\RiderRun;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\QuickCommerce;
use App\Modules\Commerce\Services\Shipments;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\ShipmentStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\HasABankLeaf;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ D7 (29 Dec 2026) — কুইক কমার্স:
 *    এলাকা খোলা হাবের হলে হাবের গুদাম আর কথা দেওয়া সময়; বন্ধ বা ভিড়ে সাধারণ ডেলিভারি;
 *    তোলা শেষ = অর্ডার তৈরি; রাইডারের পার্সেল কুরিয়ারের একই ইঞ্জিনে — পৌঁছালে COD-এর রসিদ একবার;
 *    অর্ডারের পাতা থেকে সরাসরি "own" নয়; না পৌঁছালে কারণ লাগে; পাওনা কেবল সফল ডেলিভারিতে, দেওয়া লিখলে সারি খালি।
 */
final class AHubOrderIsPickedRiddenAndPaidThroughTheSameParcelEngineTest extends TestCase
{
    use HasABankLeaf;
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Customer $buyer;

    private Hub $hub;

    private Rider $rider;

    private int $userId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        app(SettingsService::class)->set('sales.reserve_on_order', false);
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBQ', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBQ', 'name_en' => 'Web Quick', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $this->hub = Hub::query()->create(['storefront_id' => $this->shop->id, 'warehouse_id' => $warehouse->id, 'name' => 'Ganginarpar hub',
            'areas' => ['Ganginarpar', 'Kachari'], 'promise_minutes' => 30, 'max_open' => 0, 'is_active' => true]);
        $this->rider = Rider::query()->create(['hub_id' => $this->hub->id, 'name' => 'Rafiq', 'phone' => '01719700001', 'pay_per_drop' => '40', 'is_active' => true]);

        $this->buyer = $this->branchCustomers((int) $branch->id, 1)[0];
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->userId = (int) $owner->id;
        $this->actingAs($owner);
    }

    public function test_an_area_of_an_open_hub_gets_the_hub_and_a_promise_otherwise_normal_delivery(): void
    {
        $quick = $this->order('  ganginarpar ');
        $this->assertSame($this->hub->id, (int) $quick->hub_id);
        $this->assertEqualsWithDelta(now()->addMinutes(30)->timestamp, $quick->promised_at?->timestamp, 120);

        $this->assertNull($this->order('Mymensingh Sadar')->hub_id);

        // ⓘ বন্ধের সময়ে বা ভিড় সীমা ছুঁলে — সাধারণ ডেলিভারি
        $this->hub->update(['opens_at' => now()->addHours(2)->format('H:i'), 'closes_at' => now()->addHours(3)->format('H:i')]);
        $this->assertNull($this->order('Kachari')->hub_id);
        $this->hub->update(['opens_at' => null, 'closes_at' => null, 'max_open' => 1]);
        $this->assertNull($this->order('Kachari')->hub_id, 'ভিড় সীমা (১টা খোলা) ছুঁয়েও হাবে গেল');
    }

    public function test_picked_ridden_delivered_books_the_cod_once_and_the_rider_is_owed_until_paid(): void
    {
        $order = $this->order('Kachari');
        $quick = app(QuickCommerce::class);

        $quick->startPick($order, $this->userId);
        $this->assertSame(OnlineOrderStatus::READY, $quick->donePick($order, $this->userId)->status);
        $this->assertNotNull($order->fresh()?->picked_at);

        // ⛔ নিজের রাইডারের কুরিয়ার চালু না থাকলে পাঠানো যায় না
        $this->assertRefused(fn () => $quick->dispatch($order, $this->rider, $this->userId), 'rider_id');

        $method = PaymentMethod::query()->create(['code' => 'RIDERCOD', 'name_en' => 'Rider cash', 'kind' => 'cash', 'account_id' => $this->aBankLeaf()->id, 'is_active' => true]);
        $own = CourierAccount::query()->create(['courier' => 'own', 'payment_method_id' => $method->id, 'sandbox' => false, 'is_active' => true,
            'hook_token' => str_repeat('b', 40), 'credentials' => []]);

        $run = $quick->dispatch($order, $this->rider, $this->userId);
        $this->assertSame(OnlineOrderStatus::HANDED_OVER, $order->fresh()?->status);
        $this->assertSame('own', $run->shipment?->courier);
        $this->assertSame((int) $own->id, (int) $run->shipment?->courier_id);

        // ⛔ একই অর্ডারে দ্বিতীয় রাইডার নয়; ⛔ সরাসরি পথে "own" বুক নয়
        $this->assertRefused(fn () => $quick->dispatch($order, $this->rider, $this->userId), 'order');
        $this->assertRefused(fn () => app(Shipments::class)->book($this->readyOrder(), $own, null, 1, null), 'courier');

        $this->assertRefused(fn () => $quick->step($run, RiderRun::DELIVERED, null), 'step');
        $quick->step($run, RiderRun::OUT, null);
        $this->assertSame(ShipmentStatus::IN_TRANSIT, $run->shipment->fresh()?->status);
        $done = $quick->step($run, RiderRun::DELIVERED, null);

        $shipment = $done->shipment->fresh();
        $this->assertSame(ShipmentStatus::DELIVERED, $shipment?->status);
        $this->assertNotNull($shipment?->cod_voucher_id);
        $this->assertSame(1, Voucher::query()->where('instrument_no', $shipment?->consignment_id)->count());
        $this->assertSame(0, bccomp('40', (string) $done->pay, 4));

        $sheet = $quick->paySheet();
        $this->assertCount(1, $sheet);
        $this->assertSame(1, (int) $sheet[0]->drops);
        $this->assertSame(0, bccomp('40', (string) $sheet[0]->pay, 2));
        $this->assertSame(0, bccomp((string) $shipment?->collected, (string) $sheet[0]->cash, 2));

        $this->post(route('commerce.quick.settle', $this->rider), ['ref' => 'PV-0001'])->assertSessionHasNoErrors();
        $this->assertSame([], $quick->paySheet());
        $this->assertSame('PV-0001', $done->fresh()?->settled_ref);
    }

    public function test_a_failed_run_needs_a_reason_and_earns_nothing(): void
    {
        $order = $this->order('Kachari');
        $quick = app(QuickCommerce::class);
        $quick->donePick($order, $this->userId);
        $method = PaymentMethod::query()->create(['code' => 'RIDERC2', 'name_en' => 'Rider cash', 'kind' => 'cash', 'account_id' => $this->aBankLeaf()->id, 'is_active' => true]);
        CourierAccount::query()->create(['courier' => 'own', 'payment_method_id' => $method->id, 'sandbox' => false, 'is_active' => true,
            'hook_token' => str_repeat('c', 40), 'credentials' => []]);
        $run = $quick->dispatch($order, $this->rider, $this->userId);

        $this->assertRefused(fn () => $quick->step($run, RiderRun::FAILED, ' '), 'note');
        $failed = $quick->step($run, RiderRun::FAILED, 'Phone off');

        $this->assertSame(ShipmentStatus::RETURNED, $failed->shipment->fresh()?->status);
        $this->assertSame(0, bccomp('0', (string) $failed->pay, 4));
        $this->assertNull($failed->shipment->fresh()?->cod_voucher_id);
        $this->assertSame([], $quick->paySheet());
    }

    public function test_the_queue_and_setup_pages_open(): void
    {
        $this->order('Kachari');
        $this->get(route('commerce.quick.index'))->assertOk()->assertSee('Ganginarpar hub');
        $this->get(route('commerce.quick.setup'))->assertOk()->assertSee('Rafiq');
        $this->get(route('commerce.quick.pay'))->assertOk();

        // ⛔ হাবের গুদাম দোকানের গুদামের একটা
        $other = Warehouse::query()->whereNotIn('id', $this->shop->warehouses()->pluck('warehouse_id'))->value('id');
        if ($other !== null) {
            $this->post(route('commerce.quick.hub.save'), ['storefront_id' => $this->shop->id, 'warehouse_id' => $other, 'name' => 'X', 'areas' => 'A',
                'promise_minutes' => 20])->assertSessionHasErrors('warehouse_id');
        }
    }

    private function order(string $area): OnlineOrder
    {
        return app(OnlineOrders::class)->place($this->shop, [
            'customer_id' => (int) $this->buyer->id, 'fulfilment' => 'delivery', 'pay_mode' => 'cod',
            'ship_name' => 'Buyer', 'ship_phone' => '01719700099', 'ship_address' => 'House 1', 'ship_area' => $area,
        ], [['product_id' => $this->tea->id, 'qty' => '1']]);
    }

    private function readyOrder(): OnlineOrder
    {
        $orders = app(OnlineOrders::class);

        return $orders->markReady($this->order('Mymensingh Sadar'));
    }

    private function assertRefused(callable $fn, string $key): void
    {
        try {
            $fn();
            $this->fail('expected a refusal on '.$key);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey($key, $e->errors());
        }
    }
}
