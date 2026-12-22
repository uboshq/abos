<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\CostLayer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⛔ পর্যালোচনা, ২২ ডিসেম্বর ২০২৬ (প্রোডাকশন স্যুট ধাপ ১):
 *   ১. অবস্থা দেখা হতো হাতে থাকা পুরনো কপিতে, তালার আগে — এক পর্দায় "বন্ধ", অন্যটায় একই সময়ে "গ্রহণ" বা "কাঁচামাল দেওয়া"
 *      হলে পরেরটা বন্ধ (বা বাতিল) আদেশে চলত: মাল উঠত, চলতি কাজে টাকা ঝুলত, আর অবস্থা লিখে বন্ধ আদেশ আবার খুলত।
 *   ২. ছাড়ার সময় কাঁচামালের দর জানা না থাকলে আদর্শ একক খরচ ০ — তখন তৈরি মাল কখনো তোলা যেত না।
 *   ৩. গ্রহণের স্তর চার ঘরের দরে একটাই — ১০০ টাকা ÷ ৩ একক হলে স্তরে ৯৯.৯৯৯৯, খাতায় ১০০।
 *   ৪. আদর্শের দর — স্তরে যতটা নেই, ততটা ক্রয়মূল্যে (পরে কিনেই আসবে)।
 */
final class AClosedOrderStaysClosedAndAZeroStandardStillReceivesTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private int $unit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $this->unit = (int) \App\Modules\MasterData\Models\Unit::query()->where('code', 'PCS')->value('id');
    }

    private function product(string $code): Product
    {
        return Product::query()->create(['code' => $code, 'name_en' => $code, 'name_bn' => $code, 'unit_id' => $this->unit, 'is_active' => true, 'track_batch' => false]);
    }

    private function stockIn(Product $product, string $qty, string $rate): void
    {
        app(StockService::class)->move(product: $product, warehouse: $this->warehouse, sourceType: 'opening', sourceId: 1, floor: $qty);
        app(CostLayerService::class)->receive(product: $product, qty: $qty, unitCost: $rate, sourceType: 'opening', sourceId: 1);
    }

    private function bom(Product $made, Product $input, string $yield = '10', string $qty = '20'): Bom
    {
        $bom = Bom::query()->create(['product_id' => $made->id, 'code' => 'RV-'.$made->code, 'yield_qty' => $yield, 'is_active' => true]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $input->id, 'kind' => BomLine::INPUT, 'qty' => $qty, 'scrap_percent' => '0']);

        return $bom;
    }

    private function wip(): string
    {
        $id = StandardChart::accountFor(StandardChart::WORK_IN_PROGRESS)->id;

        return bcsub((string) LedgerEntry::query()->where('account_id', $id)->sum('debit'), (string) LedgerEntry::query()->where('account_id', $id)->sum('credit'), 4);
    }

    public function test_a_receipt_on_a_copy_read_before_the_close_does_not_reopen_the_closed_order(): void
    {
        $flour = $this->product('RV-FLOUR');
        $this->stockIn($flour, '100', '50');
        $orders = app(ProductionOrders::class);
        $order = $orders->release($orders->plan(['bom_id' => $this->bom($this->product('RV-BREAD'), $flour)->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10']));
        $order = $orders->issue($order);

        // ⓘ দ্বিতীয় পর্দা আদেশটা পড়েছে — চলমান অবস্থায়; তারপর প্রথম পর্দায় বন্ধ
        $seenOnTheOtherScreen = clone $order;
        $orders->close($order);

        try {
            $orders->receive($seenOnTheOtherScreen, '2');
            $this->fail('⛔ বন্ধ আদেশে তৈরি মাল উঠল');
        } catch (ValidationException) {
        }

        $this->assertSame(ProductionOrder::CLOSED, $order->fresh()->status, '⛔ বন্ধ আদেশ আবার খুলে গেল');
        $this->assertSame(0, bccomp('0', $this->wip(), 4), '⛔ বন্ধের পরে চলতি কাজে টাকা ঝুলল');

        try {
            $orders->issue($seenOnTheOtherScreen);
            $this->fail('⛔ বন্ধ আদেশে কাঁচামাল দেওয়া গেল');
        } catch (ValidationException) {
        }

        $this->assertSame(0, bccomp('0', $this->wip(), 4));
    }

    public function test_materials_are_not_issued_to_an_order_cancelled_on_another_screen(): void
    {
        $flour = $this->product('RV-FLOUR2');
        $this->stockIn($flour, '100', '50');
        $orders = app(ProductionOrders::class);
        $order = $orders->release($orders->plan(['bom_id' => $this->bom($this->product('RV-BUN'), $flour)->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10']));

        $seenOnTheOtherScreen = clone $order;
        $orders->cancel($order);

        try {
            $orders->issue($seenOnTheOtherScreen);
            $this->fail('⛔ বাতিল আদেশে কাঁচামাল দেওয়া গেল');
        } catch (ValidationException) {
        }

        $this->assertSame(ProductionOrder::CANCELLED, $order->fresh()->status);
        $this->assertSame(0, bccomp('100', app(StockService::class)->availableQty($flour, $this->warehouse), 4), '⛔ বাতিল আদেশে মজুদ কমল');
    }

    public function test_an_order_released_before_its_material_had_a_price_still_receives_its_goods(): void
    {
        // ⓘ ছাড়ার সময় চিনির স্তর নেই, ক্রয়মূল্যও নেই — আদর্শ ০; তারপর কেনা হলো ৮০ টাকায়
        $sugar = $this->product('RV-SUGAR');
        $orders = app(ProductionOrders::class);
        $order = $orders->release($orders->plan(['bom_id' => $this->bom($this->product('RV-JAM'), $sugar)->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10']));
        $this->assertSame(0, bccomp('0', (string) $order->standardUnitCost(), 6), 'ⓘ পরীক্ষার শর্ত: আদর্শ শূন্য');

        $this->stockIn($sugar, '50', '80');
        $order = $orders->issue($order);
        $this->assertSame(0, bccomp('1600', $this->wip(), 4));

        $order = $orders->receive($order, '10');
        $this->assertSame(ProductionOrder::DONE, $order->status);
        $this->assertSame(0, bccomp('1600', (string) $order->received_cost, 4), '⛔ তৈরি মাল আসল খরচে মজুদে ওঠেনি');
        $this->assertSame(0, bccomp('0', $this->wip(), 4));

        $order = $orders->close($order);
        $this->assertSame(0, bccomp('0', (string) $order->variance, 4));
        $this->assertSame(0, bccomp('0', (string) $order->variance_conversion, 4), '⛔ শূন্য আদর্শে উল্টো দুই পার্থক্য');
    }

    public function test_no_paisa_is_lost_when_one_hundred_taka_makes_three_units(): void
    {
        // ⓘ আদর্শ ০ (ছাড়ার সময় দর নেই) — গ্রহণ আসল দরে, শেষ গ্রহণে চলতি কাজের পুরোটা: ১০০ টাকা, ৩ একক
        $flour = $this->product('RV-FLOUR3');
        $cake = $this->product('RV-CAKE');
        $orders = app(ProductionOrders::class);
        $order = $orders->release($orders->plan(['bom_id' => $this->bom($cake, $flour, '3', '2')->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '3']));
        $this->stockIn($flour, '2', '50');
        $order = $orders->issue($order);
        $order = $orders->receive($order, '3');

        $layers = CostLayer::query()->where('product_id', $cake->id)->where('source_type', ProductionOrder::STOCK_SOURCE)->get();
        $inLayers = $layers->reduce(fn (string $sum, CostLayer $l): string => bcadd($sum, bcmul((string) $l->qty_in, (string) $l->unit_cost, 4), 4), '0');
        $id = StandardChart::accountFor(StandardChart::INVENTORY)->id;
        $toBooks = (string) LedgerEntry::query()->where('account_id', $id)->where('source_type', 'production_move')->sum('debit');

        $this->assertSame(0, bccomp('100', $toBooks, 4), 'ⓘ খাতায় ১০০');
        $this->assertSame(0, bccomp($toBooks, $inLayers, 4), '⛔ মজুদের স্তরে খাতার চেয়ে কম — ভাঙা পয়সা হারাল');
        $this->assertSame(0, bccomp('3', (string) $layers->sum('qty_in'), 4));
    }

    public function test_the_standard_prices_what_is_not_in_stock_at_the_purchase_price(): void
    {
        // ⓘ লাগবে ২০ কেজি; মজুদে ৫ কেজি ৪০ টাকায়, ক্রয়মূল্য ৬০ → আদর্শ = ৫ × ৪০ + ১৫ × ৬০ = ১১০০
        $sugar = $this->product('RV-SUGAR2');
        $sugar->forceFill(['purchase_price' => '60'])->save();
        $this->stockIn($sugar, '5', '40');
        $orders = app(ProductionOrders::class);
        $order = $orders->release($orders->plan(['bom_id' => $this->bom($this->product('RV-SYRUP'), $sugar)->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10']));

        $this->assertSame(0, bccomp('1100', (string) $order->standard['material'], 4), '⛔ মজুদে না থাকা অংশ ক্রয়মূল্যে ধরা হয়নি');
        $this->assertSame(0, bccomp('55', (string) $order->standard['materials'][$sugar->id]['rate'], 4));
    }
}
