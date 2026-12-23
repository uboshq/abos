<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\QualityInspection;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\ProductionJobWork;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ প্রোডাকশন স্যুট ধাপ ৫ (২২ ডিসেম্বর ২০২৬):
 *   ১. "পরিদর্শন লাগে" পণ্যের তৈরি মাল তাকে উঠেই আটকায় — পরিদর্শনের কাগজ, উৎস এই আদেশ; রায়ের আগে বিক্রয়যোগ্য নয়।
 *   ২. বাইরে কাজ করানো — মাল কারিগরের কাছে গেলে আদেশ বন্ধ বা বাতিল হয় না; ফিরলে মজুরি চলতি কাজে (Dr ১১২২ / Cr ২১১৮)।
 */
final class GoodsMadeWaitForInspectionAndJobWorkIsChargedTest extends TestCase
{
    use RefreshDatabase;

    private Warehouse $warehouse;

    private Product $flour;

    private Product $biscuit;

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
            ['PRD-Q-FLOUR', 'PRD-Q-BISCUIT'],
        );

        app(StockService::class)->move(product: $this->flour, warehouse: $this->warehouse, sourceType: 'opening', sourceId: 1, floor: '100');
        app(CostLayerService::class)->receive(product: $this->flour, qty: '100', unitCost: '50', sourceType: 'opening', sourceId: 1);
    }

    private function balance(string $code): string
    {
        $id = StandardChart::accountFor($code)->id;

        return bcsub((string) LedgerEntry::query()->where('account_id', $id)->sum('debit'), (string) LedgerEntry::query()->where('account_id', $id)->sum('credit'), 4);
    }

    /** ১০ কার্টনে ময়দা ২০ কেজি — ছাড়া আর কাঁচামাল দেওয়া আদেশ */
    private function runningOrder(): ProductionOrder
    {
        $this->post(route('production.bom.store'), ['code' => 'BIS-Q', 'product_id' => $this->biscuit->id, 'yield_qty' => '10', 'is_active' => '1',
            'lines' => [['product_id' => $this->flour->id, 'kind' => BomLine::INPUT, 'qty' => '20', 'scrap_percent' => '0']]])->assertSessionHasNoErrors();

        $orders = app(ProductionOrders::class);
        $order = $orders->release($orders->plan(['bom_id' => Bom::query()->where('code', 'BIS-Q')->value('id'),
            'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10']));

        return $orders->issue($order, [$this->flour->id => '20']);
    }

    private function jobWorker(): WorkCenter
    {
        $this->post(route('production.workcenter.store'), ['code' => 'JW-PACK', 'name_en' => 'Rahim Packers', 'kind' => WorkCenter::OUTSIDE,
            'labour_rate' => '0', 'machine_rate' => '0', 'is_active' => '1'])->assertSessionHasNoErrors();

        return WorkCenter::query()->where('code', 'JW-PACK')->firstOrFail();
    }

    public function test_goods_of_a_product_that_needs_inspection_are_held_until_the_verdict(): void
    {
        $this->biscuit->forceFill(['qc_required' => true])->save();
        $order = $this->runningOrder();

        $this->post(route('production.order.receive', $order), ['qty' => '10'])->assertSessionHasNoErrors();

        $inspection = QualityInspection::query()->where('source_type', ProductionOrder::STOCK_SOURCE)->where('source_id', $order->id)->first();
        $this->assertNotNull($inspection, '⛔ পরিদর্শনের কাগজ খোলেনি');
        $this->assertSame(QualityInspection::PENDING, $inspection->status);
        $this->assertSame(0, bccomp('10', (string) $inspection->inspected_qty, 4));
        $this->assertSame(0, bccomp('0', (string) app(StockService::class)->availableQty($this->biscuit, $this->warehouse), 4),
            '⛔ রায়ের আগেই তৈরি মাল বিক্রয়যোগ্য');

        $this->get(route('production.order.show', $order))->assertOk()->assertSee($inspection->document_no);

        // ⭐ মেনুর "মান যাচাই" তালিকা — আদেশের নম্বরসহ, রায়ের অবস্থায় ছাঁকা
        $this->get(route('production.qc.index'))->assertOk()->assertSee($inspection->document_no)->assertSee($order->document_no);
        $this->get(route('production.qc.index', ['status' => QualityInspection::APPROVED]))->assertOk()->assertDontSee($inspection->document_no);
    }

    public function test_goods_that_need_no_inspection_go_straight_to_the_shelf(): void
    {
        $order = $this->runningOrder();
        app(ProductionOrders::class)->receive($order, '10');

        $this->assertFalse(QualityInspection::query()->where('source_type', ProductionOrder::STOCK_SOURCE)->where('source_id', $order->id)->exists());
        $this->assertSame(0, bccomp('10', (string) app(StockService::class)->availableQty($this->biscuit, $this->warehouse), 4));
    }

    public function test_goods_with_a_job_worker_keep_the_order_open_and_the_charge_goes_into_work_in_progress(): void
    {
        $order = $this->runningOrder();
        $worker = $this->jobWorker();

        $this->post(route('production.order.jobout', $order), ['work_center_id' => $worker->id, 'note' => '20 kg dough'])->assertSessionHasNoErrors();
        $job = ProductionJobWork::query()->where('order_id', $order->id)->firstOrFail();
        $this->assertTrue($job->isOut());
        $this->get(route('production.order.show', $order))->assertOk()->assertSee('Rahim Packers')->assertSee('20 kg dough');
        // ⭐ মেনুর "বাইরে কাজ করানো" তালিকা — ডিফল্টে কেবল যা এখনো বাইরে
        $this->get(route('production.jobwork.index'))->assertOk()->assertSee($order->document_no)->assertSee('20 kg dough');

        // ⛔ মাল বাইরে — বন্ধ নয়
        $orders = app(ProductionOrders::class);
        $orders->receive($order->fresh(), '10');
        try {
            $orders->close($order->fresh());
            $this->fail('⛔ মাল কারিগরের কাছে থাকতে আদেশ বন্ধ হয়ে গেল');
        } catch (ValidationException) {
        }

        $this->post(route('production.order.jobback', [$order, $job]), ['charge' => '250', 'bill_no' => 'RP-17'])->assertSessionHasNoErrors();
        $job->refresh();
        $this->assertFalse($job->isOut());
        $this->assertSame('RP-17', $job->bill_no);
        $this->get(route('production.jobwork.index'))->assertOk()->assertDontSee('20 kg dough');
        $this->get(route('production.jobwork.index', ['state' => 'back']))->assertOk()->assertSee('RP-17');

        $order->refresh();
        $this->assertSame(0, bccomp('250', (string) $order->conversion_cost, 4), '⛔ মজুরি আদেশের খরচে যোগ হয়নি');
        $this->assertSame(0, bccomp('-250', $this->balance(StandardChart::VENDOR_PAYABLE), 4), '⛔ কারিগরের পাওনা খাতায় নেই');

        // দ্বিতীয়বার ফেরত নয়
        $this->post(route('production.order.jobback', [$order, $job]), ['charge' => '250'])->assertSessionHasErrors('job');

        // এখন বন্ধ হয় — চলতি কাজ শূন্য
        $order = $orders->close($order->fresh());
        $this->assertSame(ProductionOrder::CLOSED, $order->status);
        $this->assertSame(0, bccomp('0', $this->balance(StandardChart::WORK_IN_PROGRESS), 4));
    }

    public function test_a_job_worker_is_not_timed_and_an_inside_centre_gets_no_goods(): void
    {
        $order = $this->runningOrder();
        $worker = $this->jobWorker();

        $this->post(route('production.order.time', $order), ['work_center_id' => $worker->id, 'minutes' => '30'])->assertSessionHasErrors('work_center_id');

        $this->post(route('production.workcenter.store'), ['code' => 'OVEN-Q', 'name_en' => 'Oven', 'kind' => 'machine',
            'labour_rate' => '100', 'machine_rate' => '100', 'is_active' => '1'])->assertSessionHasNoErrors();
        $oven = WorkCenter::query()->where('code', 'OVEN-Q')->firstOrFail();
        $this->post(route('production.order.jobout', $order), ['work_center_id' => $oven->id])->assertSessionHasErrors('work_center_id');

        // ⛔ অন্য আদেশের কাগজ এই আদেশের ঠিকানায় নয়
        $this->post(route('production.order.jobout', $order), ['work_center_id' => $worker->id])->assertSessionHasNoErrors();
        $job = ProductionJobWork::query()->firstOrFail();
        $other = app(ProductionOrders::class)->plan(['bom_id' => $order->bom_id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '5']);
        $this->post(route('production.order.jobback', [$other, $job]), ['charge' => '10'])->assertNotFound();
        $this->assertTrue($job->fresh()->isOut());
    }
}
