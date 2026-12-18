<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Models\SalesReturn;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * ⭐ D5ক (21 Dec 2026): অনলাইন ফেরত — হাতে না পৌঁছালে বা দিনের সীমা পেরোলে চাওয়া যায় না; অর্ডারের পরিমাণের বেশি নয়
 *    (আগের অনুরোধসহ, ফেরানোটা বাদ); মানা/ফেরানো একবারই; অন্য অর্ডারের বিলে মাল নেওয়া যায় না, কিছুই লেখা হয় না।
 */
final class AnOnlineReturnStaysInsideItsOrderAndItsDaysTest extends TestCase
{
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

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

        $warehouse = Warehouse::query()->where('code', 'WH-MMS')->firstOrFail();
        $this->tea = Product::query()->where('name_en', 'Premium Tea 250gm')->firstOrFail();
        $list = PriceList::query()->create(['code' => 'TWEBR', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBRT', 'name_en' => 'Web Return', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'bn', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_an_order_not_yet_handed_over_cannot_be_returned(): void
    {
        $order = $this->order(handOver: false);

        $this->askAsBuyer($order, '1')->assertSessionHasErrors('lines');
        $this->assertSame(0, OnlineReturn::query()->count());
    }

    public function test_the_buyer_cannot_ask_for_more_than_was_ordered_even_in_two_goes(): void
    {
        $order = $this->order();

        $this->askAsBuyer($order, '4')->assertSessionHasErrors('lines');
        $this->askAsBuyer($order, '2')->assertSessionHasNoErrors();
        $this->askAsBuyer($order, '2')->assertSessionHasErrors('lines');
        $this->askAsBuyer($order, '1')->assertSessionHasNoErrors();

        $this->assertSame(2, OnlineReturn::query()->where('asked_by', 'buyer')->count());
        $this->get(route('commerce.pay.show', $order->pay_token))->assertOk()->assertSee('RMA-');
    }

    public function test_a_rejected_request_frees_its_quantity_and_is_decided_once(): void
    {
        $order = $this->order();
        $this->askAsBuyer($order, '3')->assertSessionHasNoErrors();
        $row = OnlineReturn::query()->firstOrFail();

        $this->post(route('commerce.return.decide', $row), ['decision' => 'reject'])->assertSessionHasErrors('answer');
        $this->post(route('commerce.return.decide', $row), ['decision' => 'reject', 'answer' => 'seal broken by buyer'])->assertSessionHasNoErrors();
        $this->post(route('commerce.return.decide', $row), ['decision' => 'approve'])->assertSessionHasErrors('status');
        $this->assertSame(OnlineReturn::REJECTED, $row->fresh()?->status);

        // ⓘ ফেরানো অনুরোধের পরিমাণ আবার চাওয়া যায়
        $this->askAsBuyer($order, '3')->assertSessionHasNoErrors();
    }

    public function test_past_the_day_limit_nothing_can_be_asked(): void
    {
        $order = $this->order();
        $order->forceFill(['handed_over_at' => now()->subDays(8)])->save();

        $this->askAsBuyer($order, '1')->assertSessionHasErrors('lines');

        app(SettingsService::class)->set('commerce.return_days', 30);
        $this->askAsBuyer($order, '1')->assertSessionHasNoErrors();
    }

    /** Gap 81: the account list's batched check says the same as the one-order rule, in one go */
    public function test_the_batched_returnable_check_matches_the_one_order_rule(): void
    {
        $fresh = $this->order();
        $old = $this->order();
        $old->forceFill(['handed_over_at' => now()->subDays(8)])->save();
        $open = $this->order(handOver: false);

        $returns = app(\App\Modules\Commerce\Services\OnlineReturns::class);
        $orders = OnlineOrder::query()->whereKey([$fresh->id, $old->id, $open->id])->get();

        $this->assertSame([(int) $fresh->id], $returns->returnableIds($orders));
        foreach ($orders as $o) {
            $this->assertSame($returns->returnable($o), in_array((int) $o->id, $returns->returnableIds($orders), true));
        }

        app(SettingsService::class)->set('commerce.return_days', 0);
        $this->assertSame([], $returns->returnableIds($orders->fresh()));
    }

    public function test_goods_cannot_be_received_against_a_bill_of_another_order(): void
    {
        $order = $this->order();
        $this->askAsBuyer($order, '1')->assertSessionHasNoErrors();
        $row = OnlineReturn::query()->firstOrFail();
        $this->post(route('commerce.return.decide', $row), ['decision' => 'approve'])->assertSessionHasNoErrors();

        $this->post(route('commerce.return.receive', $row), ['sales_invoice_id' => 999999, 'reason_code_id' => 1])->assertSessionHasErrors('sales_invoice_id');
        $this->assertSame(OnlineReturn::APPROVED, $row->fresh()?->status);
        $this->assertSame(0, SalesReturn::query()->count());
        $this->get(route('commerce.return.index'))->assertOk()->assertSee('RMA-'.$row->id);
    }

    private function order(bool $handOver = true): OnlineOrder
    {
        $orders = app(OnlineOrders::class);
        $order = $orders->place($this->shop, [
            'customer_id' => (int) Customer::query()->orderBy('id')->value('id'), 'fulfilment' => 'pickup', 'pay_mode' => 'cod',
            'pickup_branch_id' => (int) $this->shop->branch_id,
        ], [['product_id' => $this->tea->id, 'qty' => '3']]);

        if ($handOver) {
            $orders->handOver($orders->markReady($order));
        }

        return $order->fresh();
    }

    private function askAsBuyer(OnlineOrder $order, string $qty): \Illuminate\Testing\TestResponse
    {
        return $this->from(route('commerce.pay.show', $order->pay_token))
            ->post(route('commerce.return.request', $order->pay_token), ['qty' => [$this->tea->id => $qty], 'reason' => 'wrong flavour']);
    }
}
