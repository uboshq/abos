<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomLine;
use App\Modules\Production\Models\BomStep;
use App\Modules\Production\Models\InProcessCheck;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\QcSpec;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Services\BomChanges;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ প্রক্রিয়ার মাঝে পরিদর্শন আর মাপকাঠির ছক — প্রোডাকশন স্যুট, ২৩ ডিসেম্বর ২০২৬ ([[InProcessChecks]])।
 *
 * গঠন: বিস্কুটের ছক — আর্দ্রতা ১২–১৪ %, রং ঠিক আছে (হ্যাঁ/না); BOM-এর "মেশানো" ধাপে বসানো।
 *
 * ভাঙার উপায় (প্রতিটা নিচের কোনো একটা পরীক্ষা লাল করে):
 * - না মেপে বা ফেলের পরেও তৈরি মাল নেওয়া গেলে — আটকানোর দাবি লাল।
 * - সীমার বাইরের মাপ পাস হলে, বা রায় হাতে বসানো যায় — নিজে-ফেলের দাবি লাল।
 * - ছক বদলালে পুরনো পরিদর্শনের সীমাও বদলালে — ছাপের দাবি লাল।
 * - সীমাহীন সংখ্যার সারি বা উল্টো সীমা নিলে — ছকের পাহারা লাল।
 * - নতুন BOM সংস্করণে বিন্দু হারালে — সংস্করণের দাবি লাল।
 */
final class AFailedInProcessInspectionHoldsTheFinishedGoodsTest extends TestCase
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
        $unit = (int) Unit::query()->where('code', 'PCS')->value('id');
        [$this->flour, $this->biscuit] = array_map(
            fn (string $code): Product => Product::query()->create(['code' => $code, 'name_en' => $code, 'name_bn' => $code, 'unit_id' => $unit, 'is_active' => true, 'track_batch' => false]),
            ['IPQ-FLOUR', 'IPQ-BISCUIT'],
        );
        app(StockService::class)->move(product: $this->flour, warehouse: $this->warehouse, sourceType: 'opening', sourceId: 1, floor: '100');
        app(CostLayerService::class)->receive(product: $this->flour, qty: '100', unitCost: '50', sourceType: 'opening', sourceId: 1);
    }

    private function spec(): QcSpec
    {
        $this->post(route('production.qcspec.store'), ['code' => 'BIS-QC', 'name' => 'Biscuit dough', 'product_id' => $this->biscuit->id, 'is_active' => '1',
            'lines' => [['name' => 'Moisture', 'kind' => 'number', 'unit' => '%', 'min_value' => '12', 'max_value' => '14'],
                ['name' => 'Colour', 'kind' => 'check'], ['name' => '', 'kind' => 'number']]])
            ->assertRedirect(route('production.qcspec.index'))->assertSessionHasNoErrors();

        return QcSpec::query()->where('code', 'BIS-QC')->sole()->load('lines');
    }

    private function bom(QcSpec $spec): Bom
    {
        $center = WorkCenter::query()->create(['company_id' => CompanyContext::id(), 'code' => 'IPQ-MIX', 'name_en' => 'Mixer', 'kind' => 'machine', 'labour_rate' => '0', 'machine_rate' => '0',
            'is_active' => true, 'shifts' => 1, 'shift_hours' => '8', 'units' => 1, 'efficiency' => '100', 'off_days' => '5']);
        $this->post(route('production.bom.store'), ['code' => 'IPQ-BIS', 'product_id' => $this->biscuit->id, 'yield_qty' => '10', 'is_active' => '1',
            'lines' => [['product_id' => $this->flour->id, 'kind' => BomLine::INPUT, 'qty' => '20', 'scrap_percent' => '0']],
            'steps' => [['work_center_id' => $center->id, 'name' => 'Mix', 'minutes' => '10', 'setup_minutes' => '0', 'qc_spec_id' => $spec->id]]])
            ->assertSessionHasNoErrors();

        return Bom::query()->where('code', 'IPQ-BIS')->sole();
    }

    private function running(Bom $bom): ProductionOrder
    {
        $orders = app(ProductionOrders::class);

        return $orders->issue($orders->release($orders->plan(['bom_id' => $bom->id, 'warehouse_id' => $this->warehouse->id, 'planned_qty' => '10'])), [$this->flour->id => '20']);
    }

    public function test_goods_wait_for_a_passing_inspection_and_a_reading_out_of_limits_fails_by_itself(): void
    {
        $spec = $this->spec();
        $this->assertCount(2, $spec->lines, '⛔ নামহীন সারি ছকে ঢুকল');
        [$moisture, $colour] = [$spec->lines[0], $spec->lines[1]];
        $bom = $this->bom($spec);
        $step = BomStep::query()->where('bom_id', $bom->id)->sole();
        $this->assertSame((int) $spec->id, (int) $step->qc_spec_id);
        $order = $this->running($bom);
        $orders = app(ProductionOrders::class);

        // ⛔ না মেপে তৈরি মাল নয়
        try {
            $orders->receive($order->fresh(), '10');
            $this->fail('⛔ পরিদর্শন ছাড়াই তৈরি মাল মজুদে উঠল');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('qty', $e->errors());
        }

        // সীমার বাইরে (১৫%) — নিজে থেকে ফেল, পাঠানো "result" কিছুই করে না
        $this->post(route('production.order.check', $order), ['step_id' => $step->id, 'values' => [$moisture->id => '15', $colour->id => '1'], 'result' => 'pass'])
            ->assertRedirect(route('production.order.show', $order));
        $this->assertSame(InProcessCheck::FAIL, InProcessCheck::query()->latest('id')->value('result'), '⛔ সীমার বাইরের মাপ পাস হলো');
        $this->get(route('production.order.show', $order))->assertOk()->assertSee('data-qc-last="fail"', false);
        $this->expectHeld($orders, $order);

        // রং "না" — আর্দ্রতা ঠিক হলেও ফেল
        $this->post(route('production.order.check', $order), ['step_id' => $step->id, 'values' => [$moisture->id => '13', $colour->id => '0']]);
        $this->assertSame(InProcessCheck::FAIL, InProcessCheck::query()->latest('id')->value('result'));
        $this->expectHeld($orders, $order);

        // ঠিক করে আবার — পাস, এখন নেওয়া যায়
        $this->post(route('production.order.check', $order), ['step_id' => $step->id, 'values' => [$moisture->id => '13.5', $colour->id => '1']])->assertSessionHasNoErrors();
        $this->assertSame(InProcessCheck::PASS, InProcessCheck::query()->latest('id')->value('result'));
        $this->assertSame(0, bccomp('10', (string) $orders->receive($order->fresh(), '10')->made_qty, 4), '⛔ পাসের পরেও মাল আটকে রইল');
        $this->assertSame(3, InProcessCheck::query()->where('order_id', $order->id)->count());
    }

    public function test_an_old_inspection_keeps_its_limits_when_the_spec_changes_and_a_new_version_keeps_the_point(): void
    {
        $spec = $this->spec();
        $bom = $this->bom($spec);
        $step = BomStep::query()->where('bom_id', $bom->id)->sole();
        $order = $this->running($bom);
        $this->post(route('production.order.check', $order), ['step_id' => $step->id, 'values' => [$spec->lines[0]->id => '13', $spec->lines[1]->id => '1']]);

        $this->put(route('production.qcspec.update', $spec), ['code' => 'BIS-QC', 'name' => 'Biscuit dough', 'product_id' => $this->biscuit->id, 'is_active' => '1',
            'lines' => [['name' => 'Moisture', 'kind' => 'number', 'unit' => '%', 'min_value' => '10', 'max_value' => '11']]])->assertSessionHasNoErrors();
        $value = InProcessCheck::query()->sole()->values()->where('name', 'Moisture')->sole();
        $this->assertSame(0, bccomp('12', (string) $value->min_value, 4), '⛔ ছক বদলাতে পুরনো পরিদর্শনের সীমাও বদলাল');
        $this->assertSame(InProcessCheck::PASS, InProcessCheck::query()->sole()->result);

        $changes = app(BomChanges::class);
        $change = $changes->propose($bom->fresh(['lines', 'steps']));
        $this->assertSame((int) $spec->id, (int) BomStep::query()->where('bom_id', $change->bom_id)->value('qc_spec_id'), '⛔ নতুন সংস্করণে পরিদর্শন-বিন্দু হারাল');
        $this->get(route('production.bom.show', $bom))->assertOk()->assertSee('data-qc-point', false);
        $this->get(route('production.qcspec.index'))->assertOk()->assertSee('BIS-QC');
    }

    public function test_a_number_line_needs_a_limit_and_the_lower_cannot_pass_the_upper(): void
    {
        $base = ['code' => 'BAD-QC', 'name' => 'Bad', 'product_id' => $this->biscuit->id, 'is_active' => '1'];
        $this->post(route('production.qcspec.store'), [...$base, 'lines' => [['name' => 'Weight', 'kind' => 'number', 'unit' => 'g']]])->assertSessionHasErrors('lines');
        $this->post(route('production.qcspec.store'), [...$base, 'lines' => [['name' => 'Weight', 'kind' => 'number', 'min_value' => '9', 'max_value' => '5']]])->assertSessionHasErrors('lines');
        $this->post(route('production.qcspec.store'), [...$base, 'lines' => [['name' => '', 'kind' => 'check']]])->assertSessionHasErrors('lines');
        $this->assertSame(0, QcSpec::query()->count());
    }

    private function expectHeld(ProductionOrders $orders, ProductionOrder $order): void
    {
        try {
            $orders->receive($order->fresh(), '10');
            $this->fail('⛔ ফেলের পরেও তৈরি মাল মজুদে উঠল');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('qty', $e->errors());
        }
    }
}
