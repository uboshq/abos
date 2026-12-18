<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Commerce;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Models\User;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\OnlinePayments;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\PriceList;
use App\Modules\Sales\Models\PriceListItem;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\HasBranchCustomers;
use Tests\TestCase;

/**
 * ⭐ গ্যাপ ১২ — পাঠানোর আগে অর্ডার বদল: বিক্রয় আদেশের "আর দেওয়া হবে না" দিয়ে, কারণসহ; বাকি টাকা কমে; ক্রেতা SMS পান।
 * ⛔ বাকির বেশি নয়; সব লাইন শূন্য নয় (সেটা বাতিল); তৈরি হয়ে গেলে নয়; চাবি ছাড়া নয়।
 */
final class AnOnlineOrderIsReducedBeforeItShipsTest extends TestCase
{
    use HasBranchCustomers;
    use RefreshDatabase;

    private Storefront $shop;

    private Product $tea;

    private Customer $buyer;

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
        $list = PriceList::query()->create(['code' => 'TWEBE', 'name_en' => 'Web', 'is_active' => true]);
        PriceListItem::query()->create(['price_list_id' => $list->id, 'product_id' => $this->tea->id, 'price' => '170', 'valid_from' => now()->subDay()->toDateString()]);
        $this->shop = Storefront::query()->create(['code' => 'WEBE', 'name_en' => 'Web Edit', 'branch_id' => $branch->id, 'price_list_id' => $list->id,
            'status' => StorefrontStatus::LIVE, 'default_locale' => 'en', 'currency' => 'BDT']);
        $this->shop->warehouses()->create(['company_id' => $company->id, 'warehouse_id' => $warehouse->id]);
        StorefrontProduct::query()->create(['storefront_id' => $this->shop->id, 'product_id' => $this->tea->id, 'published' => true]);

        $this->buyer = $this->branchCustomers((int) $branch->id, 1)[0];
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    public function test_staff_reduce_a_line_and_the_due_and_the_buyer_follow(): void
    {
        $order = $this->order(3);
        $line = SalesOrderLine::query()->where('sales_order_id', $order->sales_order_id)->firstOrFail();
        $total = (string) SalesOrder::query()->whereKey($order->sales_order_id)->value('total');
        $dueBefore = app(OnlinePayments::class)->due($order);

        $this->get(route('commerce.order.edit_lines', $order))->assertOk()->assertSee(__('commerce::order_edit.title'));

        // ⛔ বাকির বেশি নয়, কারণ ছাড়া নয়
        $this->post(route('commerce.order.lines.cut', [$order, $line->id]), ['reject_qty' => '5', 'reject_reason' => 'Out of stock'])
            ->assertSessionHasErrors('reject_qty');
        $this->post(route('commerce.order.lines.cut', [$order, $line->id]), ['reject_qty' => '1'])
            ->assertSessionHasErrors('reject_reason');
        // ⛔ সব শূন্য = বাতিল, বদল নয়
        $this->post(route('commerce.order.lines.cut', [$order, $line->id]), ['reject_qty' => '3', 'reject_reason' => 'All'])
            ->assertSessionHasErrors('reject_qty');

        $this->post(route('commerce.order.lines.cut', [$order, $line->id]), ['reject_qty' => '1', 'reject_reason' => 'Damaged box'])
            ->assertSessionHasNoErrors();

        $line->refresh();
        $this->assertSame(0, bccomp((string) $line->rejected_qty, '1', 4));
        $this->assertSame(0, bccomp($line->pendingQty(), '2', 4));
        $this->assertStringContainsString('Damaged box', (string) $line->reject_reason);

        // ⓘ বাকি টাকা লাইনের এক-তৃতীয়াংশ কমেছে
        $expected = bcsub($dueBefore, bcdiv((string) $line->amount, '3', 4), 4);
        $this->assertSame(0, bccomp(app(OnlinePayments::class)->due($order->fresh()), $expected, 2), 'due '.$total);

        $this->assertTrue(SmsOutbox::query()->where('source', 'commerce_order_edited')->where('source_id', $order->id)->exists());

        // ⛔ তৈরি হয়ে গেলে আর বদল নয়
        app(OnlineOrders::class)->markReady($order->fresh());
        $this->post(route('commerce.order.lines.cut', [$order, $line->id]), ['reject_qty' => '1', 'reject_reason' => 'Late'])
            ->assertSessionHasErrors('status');
        $this->get(route('commerce.order.edit_lines', $order))->assertOk()->assertSee(__('commerce::order_edit.refuse.not_open'));
    }

    public function test_without_the_order_key_nobody_reduces_an_order(): void
    {
        $order = $this->order(2);
        $line = SalesOrderLine::query()->where('sales_order_id', $order->sales_order_id)->firstOrFail();

        $this->actingAs(User::factory()->create())
            ->post(route('commerce.order.lines.cut', [$order, $line->id]), ['reject_qty' => '1', 'reject_reason' => 'x'])->assertForbidden();
        $this->assertSame(0, bccomp((string) ($line->fresh()->rejected_qty ?? '0'), '0', 4));
    }

    private function order(int $qty): OnlineOrder
    {
        return app(OnlineOrders::class)->place($this->shop, [
            'customer_id' => (int) $this->buyer->id, 'fulfilment' => 'delivery', 'pay_mode' => 'cod',
            'ship_name' => 'Rahima', 'ship_phone' => '01719800099', 'ship_address' => 'House 1', 'ship_area' => 'Kachari',
        ], [['product_id' => $this->tea->id, 'qty' => (string) $qty]]);
    }
}
