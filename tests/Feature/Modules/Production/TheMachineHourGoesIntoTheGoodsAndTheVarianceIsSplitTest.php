<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\BomStep;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ প্রোডাকশন স্যুট ধাপ ৪ (২২ ডিসেম্বর ২০২৬): কাজের জায়গার ঘণ্টার হারে শ্রম-মেশিনের খরচ চলতি কাজে (Dr ১১২২ / Cr ৫১৫৬);
 *   তৈরি মাল আদর্শ খরচে মজুদে; বন্ধে বাকিটা তিন ঘরে — দাম (৫১৫৫), কাঁচামালের পরিমাণ (৫১৫৭), শ্রম-মেশিন (৫১৫৮)।
 */
final class TheMachineHourGoesIntoTheGoodsAndTheVarianceIsSplitTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Product $flour;

    private Product $biscuit;

    private WorkCenter $oven;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $unit = (int) \App\Modules\MasterData\Models\Unit::query()->where('code', 'PCS')->value('id');
        [$this->flour, $this->biscuit] = array_map(
            fn (string $code): Product => Product::query()->create(['code' => $code, 'name_en' => $code, 'name_bn' => $code, 'unit_id' => $unit, 'is_active' => true, 'track_batch' => false]),
            ['PRD-C-FLOUR', 'PRD-C-BISCUIT'],
        );

        // ময়দা ১০০ কেজি ৫০ টাকায় আর ৫০ কেজি ৬০ টাকায় — FIFO-তে প্রথম ১০০ কেজি ৫০
        app(StockService::class)->move(product: $this->flour, warehouse: $this->warehouse, sourceType: 'opening', sourceId: 1, floor: '150');
        app(CostLayerService::class)->receive(product: $this->flour, qty: '100', unitCost: '50', sourceType: 'opening', sourceId: 1);

        // চুলা: ঘণ্টায় শ্রম ৩০০, মেশিন ৩০০
        $this->post(route('production.workcenter.store'), ['code' => 'OVEN-1', 'name_en' => 'Oven 1', 'kind' => 'machine',
            'labour_rate' => '300', 'machine_rate' => '300', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->oven = WorkCenter::query()->where('code', 'OVEN-1')->firstOrFail();
    }

    private function balance(string $code): string
    {
        $id = StandardChart::accountFor($code)->id;

        return bcsub((string) LedgerEntry::query()->where('account_id', $id)->sum('debit'), (string) LedgerEntry::query()->where('account_id', $id)->sum('credit'), 4);
    }

    private function bom(): Bom
    {
        // ১০ কার্টনে ময়দা ২০ কেজি; চুলায় ৬০ মিনিট, প্রস্তুতি ০
        $form = ['code' => 'BIS-C', 'product_id' => $this->biscuit->id, 'yield_qty' => '10', 'is_active' => '1',
            'lines' => [['product_id' => $this->flour->id, 'kind' => BomLine::INPUT, 'qty' => '20', 'scrap_percent' => '0']],
            'steps' => [['work_center_id' => $this->oven->id, 'name' => 'Bake', 'minutes' => '60', 'setup_minutes' => '0']]];
        $this->post(route('production.bom.store'), $form)->assertSessionHasNoErrors();

        return Bom::query()->where('code', 'BIS-C')->with('steps')->firstOrFail();
    }

    public function test_a_bom_keeps_its_steps_and_a_new_version_copies_them(): void
    {
        $bom = $this->bom();
        $this->assertCount(1, $bom->steps);
        $this->assertInstanceOf(BomStep::class, $bom->steps->first());
        $this->get(route('production.bom.show', $bom))->assertOk()->assertSee('Bake')->assertSee('OVEN-1');
        $this->get(route('production.workcenter.index'))->assertOk()->assertSee('OVEN-1');

        $this->post(route('production.bom.version', $bom));
        $this->assertCount(1, Bom::query()->where('code', 'BIS-C')->where('version', 2)->firstOrFail()->steps);
    }

    public function test_the_standard_is_fixed_at_release_and_time_goes_into_work_in_progress(): void
    {
        $orders = app(ProductionOrders::class);
        $order = $orders->release($orders->plan(['bom_id' => $this->bom()->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10']));

        // আদর্শ: ময়দা ২০ × ৫০ = ১০০০, চুলা ১ ঘণ্টা × ৬০০ = ৬০০ → একক ১৬০
        $this->assertSame(0, bccomp('1000', (string) $order->standard['material'], 4));
        $this->assertSame(0, bccomp('600', (string) $order->standard['conversion'], 4));
        $this->assertSame(0, bccomp('160', (string) $order->standard['unit_cost'], 4));

        $this->post(route('production.order.issue', $order), ['lines' => []])->assertSessionHasNoErrors();
        $this->post(route('production.order.time', $order), ['work_center_id' => $this->oven->id, 'minutes' => '90', 'step' => 'Bake'])->assertSessionHasNoErrors();

        $order->refresh();
        // ৯০ মিনিট × ঘণ্টায় ৬০০ = ৯০০ চলতি কাজে, ৫১৫৬-এ উল্টো দিকে
        $this->assertSame(0, bccomp('900', (string) $order->conversion_cost, 4));
        $this->assertSame(0, bccomp('1900', $this->balance(StandardChart::WORK_IN_PROGRESS), 4), '⛔ শ্রম-মেশিনের খরচ চলতি কাজে যায়নি');
        $this->assertSame(0, bccomp('-900', $this->balance(StandardChart::ABSORBED_CONVERSION), 4), '⛔ শোষিত উপরিখরচের ঘরে উল্টো পাশ নেই');
        $this->get(route('production.order.show', $order))->assertOk()->assertSee('Bake');
    }

    public function test_goods_come_in_at_standard_and_the_rest_splits_into_price_quantity_and_labour(): void
    {
        $orders = app(ProductionOrders::class);
        $order = $orders->release($orders->plan(['bom_id' => $this->bom()->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10']));

        // আদর্শ ময়দার দর ৫০ আটকে গেল; তারপর প্রথম স্তরের ৯০ কেজি অন্য কাজে বেরিয়ে গেল — বাকি ১০ কেজি ৫০-এ, এরপর ৬০ টাকার স্তর
        app(CostLayerService::class)->receive(product: $this->flour, qty: '50', unitCost: '60', sourceType: 'opening', sourceId: 2);
        app(CostLayerService::class)->issue(product: $this->flour, qty: '90', sourceType: 'test', sourceId: 1, documentNo: 'T', date: now());

        // ২২ কেজি দেওয়া (আদর্শ ২০): ১০ × ৫০ + ১২ × ৬০ = ১২২০
        $order = $orders->issue($order->fresh(), [$this->flour->id => '22']);
        $this->assertSame(0, bccomp('1220', (string) $order->material_cost, 4));
        // চুলা ৯০ মিনিট (আদর্শ ৬০) = ৯০০
        $order = $orders->logTime($order, $this->oven->id, '90');

        // ১০ কার্টন আদর্শ ১৬০ দরে = ১৬০০ মজুদে
        $order = $orders->receive($order, '10');
        $this->assertSame(0, bccomp('520', $order->wip(), 4), '⛔ তৈরি মাল আদর্শ দরে ঢোকেনি');

        $order = $orders->close($order);
        // পরিমাণ: (২২ − ২০) × ৫০ = ১০০; দাম: ১২২০ − ২২ × ৫০ = ১২০; শ্রম-মেশিন: ৯০০ − ৬০০ = ৩০০ → মোট ৫২০
        $this->assertSame(0, bccomp('100', (string) $order->variance_qty, 4));
        $this->assertSame(0, bccomp('120', (string) $order->variance_price, 4));
        $this->assertSame(0, bccomp('300', (string) $order->variance_conversion, 4));
        $this->assertSame(0, bccomp('100', $this->balance(StandardChart::MATERIAL_USAGE_VARIANCE), 4));
        $this->assertSame(0, bccomp('120', $this->balance(StandardChart::PRODUCTION_VARIANCE), 4));
        $this->assertSame(0, bccomp('300', $this->balance(StandardChart::CONVERSION_VARIANCE), 4));
        $this->assertSame(0, bccomp('0', $this->balance(StandardChart::WORK_IN_PROGRESS), 4), '⛔ বন্ধের পরও চলতি কাজে টাকা');
        $this->assertSame(ProductionOrder::CLOSED, $order->status);
    }

    public function test_time_is_not_logged_on_a_planned_order(): void
    {
        $orders = app(ProductionOrders::class);
        $order = $orders->plan(['bom_id' => $this->bom()->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10']);

        $this->post(route('production.order.time', $order), ['work_center_id' => $this->oven->id, 'minutes' => '30'])->assertSessionHasErrors('status');
        $this->assertSame(0, bccomp('0', (string) $order->fresh()->conversion_cost, 4));
    }
}
