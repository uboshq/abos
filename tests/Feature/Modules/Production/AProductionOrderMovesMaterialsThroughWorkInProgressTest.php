<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Models\LedgerEntry;
use App\Modules\Accounts\Services\StandardChart;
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
 * ⭐ প্রোডাকশন স্যুট ধাপ ১ (মালিক, ২২ ডিসেম্বর ২০২৬): কাঁচামাল মজুদ থেকে চলতি কাজে (১১২২), তৈরি মাল চলতি কাজ থেকে মজুদে,
 *   বন্ধে বাকিটা উৎপাদন খরচের পার্থক্যে (৫১৫৫) — প্রতিটা ধাপে দুই পাশ সমান, মজুদ আর খাতা একসাথে।
 */
final class AProductionOrderMovesMaterialsThroughWorkInProgressTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Product $flour;

    private Product $sugar;

    private Product $biscuit;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        // ⓘ নিজের তিনটা নতুন পণ্য — ডেমোর পণ্যে আগের খরচের স্তর থাকে, তাতে FIFO-র দর অঙ্কে মিলত না
        $unit = (int) \App\Modules\MasterData\Models\Unit::query()->where('code', 'PCS')->value('id');
        [$this->flour, $this->sugar, $this->biscuit] = array_map(
            fn (string $code): Product => Product::query()->create(['code' => $code, 'name_en' => $code, 'name_bn' => $code, 'unit_id' => $unit, 'is_active' => true, 'track_batch' => false]),
            ['PRD-T-FLOUR', 'PRD-T-SUGAR', 'PRD-T-BISCUIT'],
        );

        // ময়দা ১০০ কেজি ৫০ টাকায়, চিনি ৫০ কেজি ১০০ টাকায়
        foreach ([[$this->flour, '100', '50'], [$this->sugar, '50', '100']] as [$product, $qty, $rate]) {
            app(StockService::class)->move(product: $product, warehouse: $this->warehouse, sourceType: 'opening', sourceId: 1, floor: $qty);
            app(CostLayerService::class)->receive(product: $product, qty: $qty, unitCost: $rate, sourceType: 'opening', sourceId: 1);
        }
    }

    private function bom(): Bom
    {
        $bom = Bom::query()->create(['product_id' => $this->biscuit->id, 'code' => 'BIS-1', 'yield_qty' => '10', 'is_active' => true]);
        // ১০ কার্টন বিস্কুটে: ময়দা ২০ কেজি (+৫% অপচয়), চিনি ৫ কেজি
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $this->flour->id, 'kind' => BomLine::INPUT, 'qty' => '20', 'scrap_percent' => '5']);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $this->sugar->id, 'kind' => BomLine::INPUT, 'qty' => '5', 'scrap_percent' => '0', 'sort' => 1]);

        return $bom;
    }

    private function balance(string $code): string
    {
        $id = StandardChart::accountFor($code)->id;

        return bcsub((string) LedgerEntry::query()->where('account_id', $id)->sum('debit'), (string) LedgerEntry::query()->where('account_id', $id)->sum('credit'), 4);
    }

    public function test_materials_go_to_work_in_progress_and_finished_goods_come_out_of_it(): void
    {
        $orders = app(ProductionOrders::class);
        $order = $orders->plan(['bom_id' => $this->bom()->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10']);
        $this->assertSame(ProductionOrder::PLANNED, $order->status);

        $flourBefore = app(StockService::class)->availableQty($this->flour, $this->warehouse);
        $biscuitBefore = app(StockService::class)->availableQty($this->biscuit, $this->warehouse);
        $orders->release($order);
        $order = $orders->issue($order->fresh());

        // ময়দা ২১ × ৫০ = ১০৫০, চিনি ৫ × ১০০ = ৫০০ → ১৫৫০ চলতি কাজে
        $this->assertSame(0, bccomp('1550', (string) $order->material_cost, 4), '⛔ কাঁচামালের খরচ BOM আর অপচয় মেনে নয়');
        $this->assertSame(0, bccomp('1550', $this->balance(StandardChart::WORK_IN_PROGRESS), 4), '⛔ চলতি কাজের ঘরে কাঁচামালের খরচ নেই');
        $this->assertSame(0, bccomp(bcsub($flourBefore, '21', 4), app(StockService::class)->availableQty($this->flour, $this->warehouse), 4), '⛔ ময়দা মজুদ থেকে কমেনি');

        $order = $orders->receive($order, '6');
        $this->assertSame(ProductionOrder::IN_PROGRESS, $order->status);
        $order = $orders->receive($order, '4');
        $this->assertSame(ProductionOrder::DONE, $order->status);

        $this->assertSame(0, bccomp('0', $this->balance(StandardChart::WORK_IN_PROGRESS), 4), '⛔ সব তৈরি মাল নেওয়ার পরও চলতি কাজে টাকা রইল');
        $this->assertSame(0, bccomp(bcadd($biscuitBefore, '10', 4), app(StockService::class)->availableQty($this->biscuit, $this->warehouse), 4), '⛔ তৈরি মাল গুদামে ওঠেনি');

        $order = $orders->close($order);
        $this->assertSame(ProductionOrder::CLOSED, $order->status);
        $this->assertSame(0, bccomp('0', (string) $order->variance, 4));
    }

    public function test_a_short_run_leaves_its_rest_in_the_production_variance_when_closed(): void
    {
        $orders = app(ProductionOrders::class);
        $order = $orders->release($orders->plan(['bom_id' => $this->bom()->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10']));
        $order = $orders->issue($order);
        // ৮ কার্টনই হলো — ৮ × ১৫৫ = ১২৪০ মজুদে, ৩১০ চলতি কাজে থেকে গেল
        $order = $orders->receive($order, '8');
        $this->assertSame(0, bccomp('310', $this->balance(StandardChart::WORK_IN_PROGRESS), 4));

        $order = $orders->close($order);
        $this->assertSame(0, bccomp('0', $this->balance(StandardChart::WORK_IN_PROGRESS), 4), '⛔ বন্ধের পরও চলতি কাজে টাকা');
        // ⭐ ধাপ ৪ (২২ ডিসেম্বর ২০২৬): বাকিটা এখন ভাগ হয় — ৮ কার্টনে আদর্শ ময়দা ১৬.৮, চিনি ৪; দেওয়া হলো ২১ আর ৫ →
        //   পরিমাণের পার্থক্য (৪.২ × ৫০ + ১ × ১০০ = ৩১০), দাম একই ছিল তাই দামের পার্থক্য ০
        $this->assertSame(0, bccomp('310', $this->balance(StandardChart::MATERIAL_USAGE_VARIANCE), 4), '⛔ বাকিটা কাঁচামালের পরিমাণের পার্থক্যে যায়নি');
        $this->assertSame(0, bccomp('0', $this->balance(StandardChart::PRODUCTION_VARIANCE), 4), '⛔ দাম না বদলেও দামের পার্থক্য এল');
        $this->assertSame(0, bccomp('310', (string) $order->variance_qty, 4));
    }

    public function test_not_enough_material_moves_nothing(): void
    {
        $orders = app(ProductionOrders::class);
        $order = $orders->release($orders->plan(['bom_id' => $this->bom()->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '100000']));
        $flourBefore = app(StockService::class)->availableQty($this->flour, $this->warehouse);

        try {
            $orders->issue($order);
            $this->fail('⛔ মজুদের বেশি কাঁচামাল দেওয়া গেল');
        } catch (ValidationException) {
        }

        $this->assertSame(0, bccomp($flourBefore, app(StockService::class)->availableQty($this->flour, $this->warehouse), 4), '⛔ আংশিক কাঁচামাল বেরিয়ে গেল');
        $this->assertSame(ProductionOrder::RELEASED, $order->fresh()->status);
    }

    public function test_a_planned_order_cannot_take_materials(): void
    {
        $orders = app(ProductionOrders::class);
        $order = $orders->plan(['bom_id' => $this->bom()->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10']);

        $this->expectException(ValidationException::class);
        $orders->issue($order);
    }
}
