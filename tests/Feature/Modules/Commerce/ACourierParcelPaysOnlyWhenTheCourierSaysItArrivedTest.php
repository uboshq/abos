<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Models\ShopCourierKey;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlinePayments;
use App\Modules\Commerce\Services\Shipments;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\ShipmentStatus;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\CardSettlement;
use App\Modules\Sales\Models\PriceListItem;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * ⭐ D4 (20 Dec 2026): কুরিয়ার — বুকে COD-এর অঙ্ক সার্ভারের হিসাব; খবরের ধাপ বিশ্বাস নয় (কুরিয়ারের সার্ভারে আবার জিজ্ঞেস);
 *    ভুল টোকেনে কিছুই নয়; পৌঁছালে COD-এর রসিদ একবারই, কুরিয়ারের clearing খাতে; শেষ ধাপ আর বদলায় না;
 *    কুরিয়ারের পরিশোধ কাউন্টারের কার্ডের একই settlement কাগজে, চার্জ = fee।
 */
final class ACourierParcelPaysOnlyWhenTheCourierSaysItArrivedTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private PaymentMethod $method;

    private CourierAccount $steadfast;

    private string $deliveryStatus = 'in_review';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        Queue::fake();

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $branch = Branch::query()->where('company_id', $company->id)->where('code', 'MMS')->firstOrFail();
        CompanyContext::set($company->id, $branch->id);
        app(SettingsService::class)->set('commerce.enabled', true);
        // ⓘ এই টেস্ট বাকির সীমা নিয়ে নয় — সেটা AnOnlineOrderPaidAheadSkipsTheCreditLimitTest-এ
        app(SettingsService::class)->set('commerce.online_credit_rule', 'never');

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEB9', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBC', 'name_en' => 'Web Courier', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $bank = $this->aBankLeaf();
        $this->method = PaymentMethod::query()->create(['code' => 'SFCOD', 'name_en' => 'Steadfast COD', 'kind' => 'mfs', 'account_id' => $bank->id, 'is_active' => true]);

        // ⓘ Steadfast-এর পরীক্ষার সার্ভার নেই — sandbox বন্ধ; আসল ঠিকানায় কিছুই যায় না (Http::fake)
        $this->steadfast = CourierAccount::query()->create(['courier' => 'steadfast', 'payment_method_id' => $this->method->id, 'sandbox' => false,
            'is_active' => true, 'hook_token' => str_repeat('a', 40), 'credentials' => ['api_key' => 'k', 'secret_key' => 's']]);
        DeliveryZone::query()->create(['name' => 'Mymensingh city', 'areas' => 'Mymensingh, Ganginarpar', 'courier' => 'steadfast', 'charge' => '60', 'days' => 2, 'is_active' => true]);

        Http::fake([
            'portal.packzy.com/api/v1/create_order' => Http::response(['status' => 200,
                'consignment' => ['consignment_id' => 7001, 'tracking_code' => 'SFTRK1', 'invoice' => 'x', 'status' => 'in_review']]),
            'portal.packzy.com/api/v1/status_by_cid/*' => fn () => Http::response(['status' => 200, 'delivery_status' => $this->deliveryStatus]),
        ]);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_booking_takes_the_cod_from_the_books_and_hands_the_order_over(): void
    {
        $order = $this->readyCodOrder();
        $due = app(OnlinePayments::class)->due($order);

        $this->get(route('commerce.order.show', $order))->assertOk()->assertSee(__('commerce::shipment.book'));

        $this->post(route('commerce.shipment.book', $order), [
            'courier_id' => $this->steadfast->id, 'zone_id' => DeliveryZone::query()->value('id'), 'weight_grams' => 700, 'cod' => '1',
        ])->assertSessionHasNoErrors();

        $shipment = Shipment::query()->firstOrFail();
        $this->assertSame('7001', $shipment->consignment_id);
        $this->assertSame(0, bccomp($due, (string) $shipment->cod_amount, 4), 'COD-এর অঙ্ক বাকি থেকে আসেনি');
        $this->assertSame(OnlineOrderStatus::HANDED_OVER, $order->fresh()?->status);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'create_order') && bccomp((string) $r['cod_amount'], (string) $due, 2) === 0);

        // ⛔ একই অর্ডারে দ্বিতীয় পার্সেল নয়
        $this->post(route('commerce.shipment.book', $order), ['courier_id' => $this->steadfast->id, 'weight_grams' => 700])->assertSessionHasErrors();
        $this->assertSame(1, Shipment::query()->count());
    }

    /** ⭐ জোনের চার্জ: অর্ডারে বসে, বাকিতে যোগ হয়, আর বিলের জন্য Sales-কে চুক্তি দিয়ে বলা হয় */
    public function test_the_zone_charge_rides_on_the_order_its_due_and_its_bill(): void
    {
        $order = $this->readyCodOrder();
        $total = (string) $order->salesOrder()->value('total');

        $this->assertSame(0, bccomp('60', (string) $order->delivery_charge, 4), 'জোনের চার্জ অর্ডারে বসেনি');
        $this->assertSame(0, bccomp(bcadd($total, '60', 4), app(OnlinePayments::class)->due($order), 4), 'বাকিতে চার্জ যোগ হয়নি');
        $this->assertSame(0, bccomp('60', app(\App\Core\Contracts\SalesOrderFreight::class)->chargeFor((int) $order->sales_order_id), 4));

        // ⓘ জোনের চার্জ পরে বদলালেও নেওয়া অর্ডারের চার্জ বদলায় না
        DeliveryZone::query()->update(['charge' => '90']);
        $this->assertSame(0, bccomp('60', (string) $order->fresh()?->delivery_charge, 4));
    }

    public function test_a_hook_with_the_wrong_token_or_bearer_changes_nothing(): void
    {
        $shipment = $this->booked();
        $this->deliveryStatus = 'delivered';

        $this->postJson('/api/commerce/courier/steadfast/'.str_repeat('b', 40), ['consignment_id' => '7001'])->assertNotFound();
        $this->postJson(route('api.commerce.courier.hook', ['steadfast', str_repeat('a', 40)]), ['consignment_id' => '7001', 'status' => 'delivered'])->assertOk();
        $this->postJson(route('api.commerce.courier.hook', ['steadfast', str_repeat('a', 40)]), ['consignment_id' => '7001', 'status' => 'delivered'],
            ['Authorization' => 'Bearer wrong'])->assertOk();

        $this->assertSame(ShipmentStatus::BOOKED, $shipment->fresh()?->status, 'সই ছাড়া খবরে ধাপ বদলাল');
        $this->assertSame(0, Voucher::query()->where('instrument_no', '7001')->count());
    }

    public function test_the_hooks_status_is_not_trusted_the_courier_server_is_asked(): void
    {
        $shipment = $this->booked();
        $this->deliveryStatus = 'pending';

        // ⓘ খবর বলে "পৌঁছেছে", সার্ভার বলে "পথে" — সার্ভারের কথাই
        $this->hook(['consignment_id' => '7001', 'status' => 'delivered', 'cod_amount' => 99999]);

        $fresh = $shipment->fresh();
        $this->assertSame(ShipmentStatus::IN_TRANSIT, $fresh?->status);
        $this->assertSame(0, bccomp('0', (string) $fresh?->collected, 4));
        $this->assertNull($fresh?->cod_voucher_id);
    }

    public function test_delivered_books_the_cod_once_into_the_couriers_clearing_and_the_final_step_stays(): void
    {
        $shipment = $this->booked();
        $order = OnlineOrder::query()->findOrFail($shipment->online_order_id);
        $this->deliveryStatus = 'delivered';

        $this->hook(['consignment_id' => '7001']);
        $this->hook(['consignment_id' => '7001']);

        $fresh = $shipment->fresh();
        $this->assertSame(ShipmentStatus::DELIVERED, $fresh?->status);
        $this->assertSame(0, bccomp((string) $fresh?->cod_amount, (string) $fresh?->collected, 4));
        $this->assertSame(1, Voucher::query()->where('instrument_no', '7001')->count(), 'COD-এর রসিদ দুবার বসল');
        $this->assertSame('paid', $order->fresh()?->payment_state);
        $this->assertSame('0', app(OnlinePayments::class)->due($order->fresh()));

        $voucher = Voucher::query()->with('lines')->findOrFail($fresh?->cod_voucher_id);
        $receivable = (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id;
        $this->assertSame(Voucher::RECEIPT, $voucher->type);
        $this->assertSame(Voucher::ORIGIN_COUNTER, $voucher->origin);
        $this->assertSame(0, bccomp((string) $voucher->lines->firstWhere('account_id', $receivable)?->credit, (string) $fresh?->collected, 2));
        $this->assertNotSame((int) $this->method->account_id, (int) $voucher->lines->first(fn ($l) => bccomp((string) $l->debit, '0', 4) > 0)?->account_id,
            'COD সোজা ব্যাংকে বসল — clearing খাতে বসার কথা');

        // ⛔ শেষ ধাপের পরে উল্টো খবর — কিছুই বদলায় না
        $this->deliveryStatus = 'pending';
        $this->hook(['consignment_id' => '7001']);
        $this->assertSame(ShipmentStatus::DELIVERED, $shipment->fresh()?->status);

        // ⭐ কুরিয়ারের পরিশোধ — কাউন্টারের কার্ডের একই settlement কাগজ, চার্জ fee
        // ⓘ ব্যাংক/বিকাশে টাকা গেলে লেনদেন নম্বর লাগে (হিসাবের নিয়ম, অক্টোবর ২০২৬; ফর্মে bank_reference) — আগে পরীক্ষা পাঠাত না (rt22b)
        $this->post(route('commerce.payment.submit'), [
            'payment_method_id' => $this->method->id, 'receipts' => [$voucher->id], 'fee' => '60', 'bank_date' => today()->toDateString(), 'bank_reference' => 'CRSET7001',
        ])->assertSessionHasNoErrors();
        $doc = CardSettlement::query()->with('lines')->firstOrFail();
        $this->assertSame((int) $voucher->id, (int) $doc->lines->first()?->receipt_id);
    }

    public function test_partial_delivery_waits_for_staff_to_say_how_much_was_collected(): void
    {
        $shipment = $this->booked();
        $this->deliveryStatus = 'partial_delivered';
        $this->hook(['consignment_id' => '7001']);

        $fresh = $shipment->fresh();
        $this->assertSame(ShipmentStatus::PARTIAL, $fresh?->status);
        $this->assertNull($fresh?->cod_voucher_id, 'আংশিকে অঙ্ক না জেনে রসিদ বসল');

        $this->post(route('commerce.shipment.collected', $shipment), ['collected' => bcadd((string) $fresh?->cod_amount, '1', 2)])->assertSessionHasErrors('collected');
        $this->post(route('commerce.shipment.collected', $shipment), ['collected' => '100'])->assertSessionHasNoErrors();

        $voucher = Voucher::query()->with('lines')->findOrFail($shipment->fresh()?->cod_voucher_id);
        $this->assertSame(0, bccomp('100', (string) $voucher->lines->sum('credit'), 2));
        $this->post(route('commerce.shipment.collected', $shipment), ['collected' => '50'])->assertSessionHasErrors('collected');
    }

    /** Gap 80: a shop with its own merchant account books and tracks with its own keys; the page never shows them; company keys untouched */
    public function test_a_shop_with_its_own_keys_books_and_tracks_with_them(): void
    {
        $this->put(route('commerce.courier.shop_keys', ['steadfast', $this->shop->id]), ['credentials' => ['api_key' => 'shop-key-1']])
            ->assertSessionHasErrors('credentials.secret_key');
        $this->put(route('commerce.courier.shop_keys', ['steadfast', $this->shop->id]), ['credentials' => ['api_key' => 'shop-key-1', 'secret_key' => 'shop-secret-1']])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, ShopCourierKey::query()->count());
        $raw = (string) DB::table('commerce_shop_courier_keys')->value('credentials');
        $this->assertStringNotContainsString('shop-key-1', $raw, 'keys stored encrypted');
        $this->get(route('commerce.courier.index'))->assertOk()->assertSee(__('commerce::shipment.shop_keys.own'))
            ->assertDontSee('shop-key-1')->assertDontSee('shop-secret-1');

        $shipment = $this->booked();
        $this->assertSame((int) $this->steadfast->id, (int) $shipment->courier_id, 'the parcel stays on the company account');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'create_order') && $r->hasHeader('Api-Key', 'shop-key-1') && $r->hasHeader('Secret-Key', 'shop-secret-1'));
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'create_order') && $r->hasHeader('Api-Key', 'k'));

        app(Shipments::class)->refresh($shipment);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'status_by_cid') && $r->hasHeader('Api-Key', 'shop-key-1'));
        $this->assertSame('k', $this->steadfast->fresh()?->secret('api_key'), 'company keys untouched');

        // the copy carrying the shop's keys is never written back
        $copy = $this->steadfast->fresh()?->forShop((int) $this->shop->id);
        $this->assertTrue((bool) $copy?->isBorrowed());
        try {
            $copy?->save();
            $this->fail('a borrowed copy was saved');
        } catch (\LogicException) {
        }

        // blank keeps, remove goes back to the company keys
        $this->put(route('commerce.courier.shop_keys', ['steadfast', $this->shop->id]), ['credentials' => ['api_key' => '', 'secret_key' => '']])->assertSessionHasNoErrors();
        $this->assertSame('shop-key-1', ShopCourierKey::query()->sole()->credentials['api_key']);
        $this->put(route('commerce.courier.shop_keys', ['steadfast', $this->shop->id]), ['remove' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(0, ShopCourierKey::query()->count());
        $this->assertFalse($this->steadfast->fresh()?->forShop((int) $this->shop->id)->isBorrowed());
    }

    private function readyCodOrder(): OnlineOrder
    {
        $customer = Customer::query()->orderBy('id')->firstOrFail();

        $this->post(route('commerce.order.store'), [
            'shop' => $this->shop->id, 'customer_id' => $customer->id, 'fulfilment' => 'delivery', 'pay_mode' => 'cod',
            'ship_name' => 'Karim', 'ship_phone' => '01711-222333', 'ship_address' => 'House 5, Road 9', 'ship_area' => 'Mymensingh',
            'lines' => [['product_id' => $this->tea->id, 'qty' => '2']],
        ])->assertSessionHasNoErrors();

        $order = OnlineOrder::query()->latest('id')->firstOrFail();
        $this->post(route('commerce.order.ready', $order))->assertSessionHasNoErrors();

        return $order->fresh();
    }

    private function booked(): Shipment
    {
        $order = $this->readyCodOrder();
        $this->post(route('commerce.shipment.book', $order), ['courier_id' => $this->steadfast->id, 'weight_grams' => 500])->assertSessionHasNoErrors();

        return Shipment::query()->firstOrFail();
    }

    /** @param array<string, mixed> $body */
    private function hook(array $body): void
    {
        $this->postJson(route('api.commerce.courier.hook', ['steadfast', str_repeat('a', 40)]), $body, ['Authorization' => 'Bearer '.str_repeat('a', 40)])->assertOk();
    }
}
