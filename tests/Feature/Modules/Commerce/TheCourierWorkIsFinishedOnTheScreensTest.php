<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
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
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\HasABankLeaf;
use Tests\TestCase;

/**
 * The courier work staff do every day, from the screens (31 Dec 2026): the courier's own reason, no second parcel after a lost
 * answer, parcels asked by themselves, cancel and send again, key check, place lists, many at once, and labels.
 */
final class TheCourierWorkIsFinishedOnTheScreensTest extends TestCase
{
    use HasABankLeaf;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private PaymentMethod $method;

    private CourierAccount $steadfast;

    private string $deliveryStatus = 'in_review';

    private bool $there = false;

    private bool $keysWork = true;

    private bool $cancelOk = true;

    private ?\Closure $create = null;

    private ?\Closure $pathaoAnswer = null;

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
            'portal.packzy.com/api/v1/create_order' => fn () => ($this->create ?? fn () => Http::response(['status' => 200,
                'consignment' => ['consignment_id' => 7001 + Shipment::query()->count(), 'tracking_code' => 'SFTRK'.Shipment::query()->count(), 'status' => 'in_review']]))(),
            'portal.packzy.com/api/v1/status_by_cid/*' => fn () => Http::response(['status' => 200, 'delivery_status' => $this->deliveryStatus]),
            'portal.packzy.com/api/v1/status_by_invoice/*' => fn () => $this->there ? Http::response(['status' => 200, 'delivery_status' => 'in_review']) : Http::response('Not Found', 404),
            'portal.packzy.com/api/v1/get_balance' => fn () => $this->keysWork ? Http::response(['status' => 200, 'current_balance' => 1250]) : Http::response('Unauthorized', 401),
            '*/aladdin/api/v1/issue-token' => Http::response(['access_token' => 'PT', 'expires_in' => 3600]),
            '*/aladdin/api/v1/stores*' => Http::response(['data' => ['data' => [['store_id' => 55, 'store_name' => 'Main']], 'last_page' => 1]]),
            '*/aladdin/api/v1/city-list' => Http::response(['data' => ['data' => [['city_id' => 2, 'city_name' => 'Mymensingh'], ['city_id' => 1, 'city_name' => 'Dhaka'], ['city_id' => 'x']]]]),
            '*/aladdin/api/v1/orders' => fn () => ($this->pathaoAnswer ?? fn () => Http::response(['code' => 200, 'data' => ['consignment_id' => 'PA1', 'delivery_fee' => 60]]))(),
            '*/aladdin/api/v1/orders/PA1/cancel' => fn () => $this->cancelOk ? Http::response(['code' => 200, 'message' => 'Order cancelled']) : Http::response(['code' => 422, 'message' => 'Already picked'], 422),
        ]);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_the_courier_reason_is_shown_when_it_refuses(): void
    {
        $order = $this->readyCodOrder();
        $this->create = fn () => Http::response(['status' => 400, 'errors' => ['recipient_phone' => ['The recipient phone must be 11 digits.']]], 400);
        $this->ship($order)->assertSessionHasErrors(['courier' => __('commerce::shipment.refuse.courier_said_why', ['why' => 'The recipient phone must be 11 digits.'])]);
        $this->assertNull($order->fresh()?->ship_unsure_at, 'a clear no is not an unsure booking');
    }

    public function test_a_lost_answer_never_books_the_same_goods_twice(): void
    {
        $order = $this->readyCodOrder();
        $this->create = fn () => Http::response('', 504);
        $this->ship($order)->assertSessionHasErrors(['courier' => __('commerce::shipment.refuse.unsure')]);
        $this->assertNotNull($order->fresh()?->ship_unsure_at);
        $this->get(route('commerce.order.show', $order))->assertOk()->assertSee('data-ship-unsure', false);

        // the courier has it: even "I looked, it is not there" does not send it again
        $this->create = null;
        $this->there = true;
        $sent = $this->sentBookings();
        $this->ship($order, ['not_there' => '1'])->assertSessionHasErrors('courier');
        $this->assertSame($sent, $this->sentBookings());

        // staff copy the number from the portal instead
        $this->post(route('commerce.shipment.record', $order), ['courier_id' => $this->steadfast->id, 'tracking' => 'SF-9001'])->assertSessionHasNoErrors();
        $this->assertSame(1, Shipment::query()->count());
        $this->assertNull($order->fresh()?->ship_unsure_at);

        // another order, and this time the courier says it never got it: booked at once
        $second = $this->readyCodOrder();
        $this->create = fn () => Http::response('', 504);
        $this->ship($second)->assertSessionHasErrors('courier');
        $this->create = null;
        $this->there = false;
        $this->ship($second)->assertSessionHasNoErrors();
        $this->assertSame(2, Shipment::query()->count());
    }

    public function test_the_open_parcels_are_asked_by_themselves_and_the_cod_is_booked(): void
    {
        $order = $this->readyCodOrder();
        $this->ship($order)->assertSessionHasNoErrors();
        $this->deliveryStatus = 'delivered';
        $this->artisan('commerce:parcels-refresh')->expectsOutput('asked: 0, moved: 0')->assertSuccessful();
        $this->travel(4)->hours();
        $this->artisan('commerce:parcels-refresh')->expectsOutput('asked: 1, moved: 1')->assertSuccessful();
        $this->artisan('commerce:parcels-refresh')->expectsOutput('asked: 0, moved: 0')->assertSuccessful();

        $shipment = Shipment::query()->firstOrFail();
        $this->assertSame(ShipmentStatus::DELIVERED, $shipment->status);
        $this->assertNotNull($shipment->cod_voucher_id);
    }

    public function test_a_parcel_cancelled_at_the_courier_can_be_sent_again_by_another(): void
    {
        $pathao = $this->pathao();
        $order = $this->readyCodOrder();
        $this->ship($order, ['courier_id' => $pathao->id])->assertSessionHasNoErrors();
        $shipment = Shipment::query()->firstOrFail();

        $this->cancelOk = false;
        $this->post(route('commerce.shipment.cancel', $shipment))->assertSessionHasErrors('courier');
        $this->assertSame(ShipmentStatus::BOOKED, $shipment->fresh()?->status);

        $this->cancelOk = true;
        $this->post(route('commerce.shipment.cancel', $shipment))->assertSessionHasNoErrors();
        $this->assertSame(ShipmentStatus::CANCELLED, $shipment->fresh()?->status);
        $this->assertSame(OnlineOrderStatus::READY, $order->fresh()?->status);

        $this->ship($order)->assertSessionHasNoErrors();
        $sf = Shipment::query()->latest('id')->firstOrFail();
        // Steadfast has no cancel in its API: say so, change nothing
        $this->post(route('commerce.shipment.cancel', $sf))->assertSessionHasErrors('courier');
        $this->assertSame(ShipmentStatus::BOOKED, $sf->fresh()?->status);

        // cancelled in its portal: the goods come back by the button, once
        $this->deliveryStatus = 'cancelled';
        $this->post(route('commerce.shipment.check', $sf))->assertSessionHasNoErrors();
        $this->post(route('commerce.shipment.take_back', $sf))->assertSessionHasNoErrors();
        $this->assertSame(OnlineOrderStatus::READY, $order->fresh()?->status);
        $this->post(route('commerce.shipment.take_back', $sf))->assertSessionHasErrors();
    }

    public function test_the_check_button_and_the_place_list_ask_the_courier(): void
    {
        $page = route('commerce.courier.index');
        $this->from($page)->followingRedirects()->post(route('commerce.courier.check', 'steadfast'))->assertOk()
            ->assertSee('data-connection="ok"', false)->assertSee('1,250.00');
        $this->keysWork = false;
        $this->from($page)->followingRedirects()->post(route('commerce.courier.check', 'steadfast'))->assertOk()
            ->assertSee('data-connection="no"', false)->assertSee('HTTP 401');

        $pathao = $this->pathao();
        $this->from($page)->followingRedirects()->post(route('commerce.courier.check', 'pathao'))->assertOk()->assertSee('data-connection="ok"', false);
        $pathao->update(['credentials' => ['store_id' => '99'] + $pathao->credentials]);
        $this->from($page)->followingRedirects()->post(route('commerce.courier.check', 'pathao'))->assertOk()->assertSee(__('commerce::shipment.store_unknown'));

        $this->getJson(route('commerce.courier.places', ['pathao', 'level' => 'city']))->assertOk()
            ->assertExactJson(['places' => [['id' => 1, 'name' => 'Dhaka'], ['id' => 2, 'name' => 'Mymensingh']]]);
        $this->getJson(route('commerce.courier.places', ['steadfast', 'level' => 'city']))->assertOk()->assertExactJson(['places' => []]);
        $this->getJson(route('commerce.courier.places', ['pathao', 'level' => 'street']))->assertUnprocessable();
    }

    public function test_many_orders_go_by_courier_at_once_and_their_labels_print_without_the_cancelled(): void
    {
        $a = $this->readyCodOrder();
        $b = $this->readyCodOrder();
        $this->get(route('commerce.order.delivery'))->assertOk()->assertSee('data-bulk-ship', false);
        $this->post(route('commerce.order.bulk'), ['action' => 'ship', 'ids' => [$a->public_id, $b->public_id]])->assertSessionHasErrors('courier_id');
        $this->post(route('commerce.order.bulk'), ['action' => 'ship', 'ids' => [$a->public_id, $b->public_id], 'courier_id' => $this->steadfast->id, 'weight_grams' => 500])
            ->assertSessionHasNoErrors()->assertSessionHas('bulk_failed', []);
        $parcels = Shipment::query()->orderBy('id')->get();
        $this->assertCount(2, $parcels);

        $this->get(route('commerce.shipment.index'))->assertOk()->assertSee('id="shipment-labels"', false);
        $this->get(route('commerce.shipment.labels.print', ['ids' => $parcels->pluck('public_id')->all()]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $html = view('commerce::shipment.labels', ['rows' => $parcels->load(['order.salesOrder', 'order.storefront'])])->render();
        $this->assertStringContainsString('01711', $html);
        $this->assertStringContainsString($parcels[0]->tracking_code, $html);
        $this->assertStringContainsString(__('commerce::shipment.label_cod', ['amount' => Money::format($parcels[0]->cod_amount, 2)]), $html);

        $parcels[0]->update(['status' => ShipmentStatus::CANCELLED]);
        $this->get(route('commerce.shipment.labels.print', ['ids' => [$parcels[0]->public_id]]))->assertNotFound();
    }

    public function test_a_server_error_with_words_is_not_a_no(): void
    {
        foreach (['steadfast' => $this->steadfast, 'pathao' => $this->pathao()] as $name => $account) {
            $order = $this->readyCodOrder();
            $this->create = fn () => Http::response(['status' => 500, 'message' => 'Server Error'], 500);
            $this->pathaoAnswer = fn () => Http::response(['code' => 500, 'message' => 'Server Error'], 500);
            $this->ship($order, ['courier_id' => $account->id])->assertSessionHasErrors(['courier' => __('commerce::shipment.refuse.unsure')]);
            $this->assertNotNull($order->fresh()?->ship_unsure_at, $name.': the parcel may be booked');
        }
    }

    public function test_the_mark_is_there_before_the_courier_is_asked_and_goes_with_the_answer(): void
    {
        $order = $this->readyCodOrder();
        $during = null;
        $this->create = function () use ($order, &$during) {
            $during = $order->fresh()?->ship_unsure_invoice;

            return Http::response(['status' => 200, 'consignment' => ['consignment_id' => 7001, 'tracking_code' => 'SFTRK1', 'status' => 'in_review']]);
        };
        $this->ship($order)->assertSessionHasNoErrors();
        $this->assertNotNull($during, 'a server that dies here must still leave the mark');
        $this->assertNull($order->fresh()?->ship_unsure_at);
    }

    public function test_a_parcel_we_could_not_write_down_tells_its_number(): void
    {
        $order = $this->readyCodOrder();
        $this->create = function () use ($order) {
            // another person cancels the order while the courier is answering
            app(OnlineOrders::class)->cancel($order->fresh() ?? $order, 'buyer called');

            return Http::response(['status' => 200, 'consignment' => ['consignment_id' => 7777, 'tracking_code' => 'SFTRK7', 'status' => 'in_review']]);
        };
        $said = $this->ship($order)->assertSessionHasErrors('courier')->getSession()?->get('errors')->first('courier');
        $this->assertStringContainsString('7777', (string) $said);
        $this->assertSame(0, Shipment::query()->count());
        $this->assertNotNull($order->fresh()?->ship_unsure_at);
    }

    private function pathao(): CourierAccount
    {
        return CourierAccount::query()->create(['courier' => 'pathao', 'payment_method_id' => $this->method->id, 'sandbox' => true, 'is_active' => true,
            'hook_token' => str_repeat('b', 40), 'credentials' => ['client_id' => 'c', 'client_secret' => 's', 'username' => 'u', 'password' => 'p', 'store_id' => '55', 'webhook_secret' => 'w']]);
    }

    /** @param array<string, mixed> $more */
    private function ship(OnlineOrder $order, array $more = []): TestResponse
    {
        return $this->post(route('commerce.shipment.book', $order), $more + ['courier_id' => $this->steadfast->id, 'weight_grams' => 500]);
    }

    private function sentBookings(): int
    {
        return Http::recorded(fn ($r) => str_contains($r->url(), 'create_order'))->count();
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
}
