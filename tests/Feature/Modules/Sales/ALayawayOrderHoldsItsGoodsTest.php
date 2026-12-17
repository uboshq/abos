<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\SalesOrderService;
use App\Modules\Sales\Support\SalesOrderStatus;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ লেঅ্যাওয়ে — Retail মেনু থেকে খোলা আদেশ, মাল ধরে রাখে (মালিক, ১৮ ডিসেম্বর ২০২৬)।
 * ⓘ ধরা-ছাড়ার খুঁটিনাটি [[AChallanReleasesOnlyWhatItsOrderHeldTest]]-এ; এখানে ফর্মের পথ, `source` আর সুইচ বন্ধেও ধরা।
 *
 * ভাঙার উপায়:
 * - [[form.blade.php]]-এ লুকানো `source` সরালে — ফর্মের পরীক্ষা লাল।
 * - [[SalesOrderRequest::documentData()]] `source` না নিলে বা অচেনা মান নিলে — জমার পরীক্ষা লাল।
 * - [[SalesOrderService::reservesOnOrder()]] থেকে লেঅ্যাওয়ে সরালে — ধরার পরীক্ষা লাল।
 * - [[RetailBooksController::layaway()]] অন্য source দেখালে — পাতার পরীক্ষা লাল।
 */
final class ALayawayOrderHoldsItsGoodsTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private Warehouse $warehouse;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        app(SettingsService::class)->set('sales.screen_orders', true);
        // ⓘ সাধারণ আদেশে ধরা বন্ধ — লেঅ্যাওয়ে নিজের জোরে ধরে কি না, সেটাই মাপা
        app(SettingsService::class)->set('sales.reserve_on_order', false);

        $this->customer = Customer::query()->where('name_en', 'Rahim Traders')->firstOrFail();
        Customer::query()->whereKey($this->customer->id)->update(['credit_limit' => '100000000']);
        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->product = Product::query()->where('track_batch', false)->where('is_active', true)
            ->where('sale_price', '>', 0)->orderBy('id')->firstOrFail();

        app(StockService::class)->move(
            product: $this->product, warehouse: $this->warehouse,
            sourceType: StockService::ADJUSTMENT, sourceId: $this->product->id, floor: '50',
        );
    }

    /** @return array<string, mixed> */
    private function form(?string $source, string $qty = '3'): array
    {
        return array_filter([
            'source' => $source,
            'customer_id' => $this->customer->id,
            'warehouse_id' => $this->warehouse->id,
            'trx_date' => now()->toDateString(),
            'lines' => [['product_id' => $this->product->id, 'ordered_qty' => $qty, 'rate' => (string) $this->product->sale_price]],
        ], fn ($v) => $v !== null);
    }

    private function reserved(): string
    {
        return (string) app(StockService::class)->statesFor($this->product, $this->warehouse)['reserved'];
    }

    private function confirm(SalesOrder $order): SalesOrder
    {
        return app(SalesOrderService::class)->confirm($order->fresh(['lines']))->fresh(['lines']);
    }

    public function test_the_order_form_opened_from_the_layaway_menu_carries_its_source(): void
    {
        $this->get(route('sales.order.create', ['source' => SalesOrderStatus::SOURCE_LAYAWAY]))->assertOk()
            ->assertSee('name="source" value="layaway"', false);

        $this->get(route('sales.order.create', ['source' => 'hack']))->assertOk()
            ->assertDontSee('name="source" value="hack"', false);
    }

    public function test_a_layaway_order_is_saved_as_layaway(): void
    {
        $this->post(route('sales.order.store'), $this->form(SalesOrderStatus::SOURCE_LAYAWAY))->assertSessionHasNoErrors();

        $this->assertSame(SalesOrderStatus::SOURCE_LAYAWAY, SalesOrder::query()->latest('id')->firstOrFail()->source, '⛔ লেঅ্যাওয়ের আদেশে source=layaway বসেনি।');
    }

    public function test_an_unknown_source_from_the_form_is_not_kept(): void
    {
        $this->post(route('sales.order.store'), $this->form('hack'))->assertSessionHasNoErrors();

        $this->assertNotSame('hack', SalesOrder::query()->latest('id')->firstOrFail()->source, '⛔ ফর্মের অচেনা source আদেশে বসে গেল।');
    }

    public function test_a_layaway_order_holds_its_goods_even_with_the_switch_off(): void
    {
        $this->post(route('sales.order.store'), $this->form(SalesOrderStatus::SOURCE_LAYAWAY, '3'))->assertSessionHasNoErrors();
        $order = SalesOrder::query()->latest('id')->firstOrFail();

        $this->assertTrue(app(SalesOrderService::class)->reservesOnOrder($order), '⛔ লেঅ্যাওয়ে মাল ধরে না বলে ধরা হলো।');

        $before = $this->reserved();
        $this->confirm($order);
        $this->assertSame(0, bccomp(bcadd($before, '3', 4), $this->reserved(), 4), '⛔ লেঅ্যাওয়ের আদেশ নিশ্চিত হলো, ৩টা মাল ধরা হয়নি।');
    }

    public function test_an_ordinary_order_holds_nothing_with_the_switch_off(): void
    {
        $this->post(route('sales.order.store'), $this->form(null, '3'))->assertSessionHasNoErrors();
        $order = SalesOrder::query()->latest('id')->firstOrFail();

        $this->assertFalse(app(SalesOrderService::class)->reservesOnOrder($order), 'প্রস্তুতিটাই ভুল — সাধারণ আদেশও মাল ধরছে।');

        $before = $this->reserved();
        $this->confirm($order);
        $this->assertSame(0, bccomp($before, $this->reserved(), 4), '⛔ সুইচ বন্ধ, তবু সাধারণ আদেশ মাল ধরল।');
    }

    public function test_the_layaway_page_shows_layaway_orders_only(): void
    {
        $this->post(route('sales.order.store'), $this->form(SalesOrderStatus::SOURCE_LAYAWAY))->assertSessionHasNoErrors();
        $layaway = SalesOrder::query()->latest('id')->firstOrFail();
        $this->post(route('sales.order.store'), $this->form(null))->assertSessionHasNoErrors();
        $plain = SalesOrder::query()->latest('id')->firstOrFail();

        $rows = collect($this->get(route('pos.layaway'))->assertOk()->viewData('rows'))->map(fn (array $row) => $row[0]['text']);

        $this->assertContains($layaway->document_no, $rows->all(), '⛔ লেঅ্যাওয়ের আদেশ পাতায় নেই।');
        $this->assertNotContains($plain->document_no, $rows->all(), '⛔ সাধারণ আদেশ লেঅ্যাওয়ের পাতায় এল।');
    }
}
