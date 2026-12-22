<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Engines\Report\ReportEngine;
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
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Reports\ProductionReports;
use App\Modules\Production\Services\ProductionOrders;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ উৎপাদনের পাঁচ রিপোর্ট রিপোর্ট সেন্টারে (২২ ডিসেম্বর ২০২৬): খরচের পার্থক্য, কাঁচামালের অপচয়, কাজের জায়গার ঘণ্টা,
 *   আদেশের সময়, বাইরে থাকা মাল — প্রতিটা খোলে আর আসল সংখ্যা বলে; মেনুতে কেবল "সব রিপোর্ট"।
 */
final class TheFactoryReportsSitInTheReportCentreTest extends TestCase
{
    use RefreshDatabase;

    public function test_five_reports_open_and_tell_the_numbers_of_a_closed_order(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $unit = (int) Unit::query()->where('code', 'PCS')->value('id');
        [$flour, $biscuit] = array_map(
            fn (string $code): Product => Product::query()->create(['code' => $code, 'name_en' => $code, 'name_bn' => $code, 'unit_id' => $unit, 'is_active' => true, 'track_batch' => false]),
            ['PRD-R-FLOUR', 'PRD-R-BISCUIT'],
        );
        app(StockService::class)->move(product: $flour, warehouse: $warehouse, sourceType: 'opening', sourceId: 1, floor: '100');
        app(CostLayerService::class)->receive(product: $flour, qty: '100', unitCost: '50', sourceType: 'opening', sourceId: 1);

        $this->post(route('production.workcenter.store'), ['code' => 'OVEN-R', 'name_en' => 'Oven R', 'kind' => 'machine',
            'labour_rate' => '300', 'machine_rate' => '300', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->post(route('production.workcenter.store'), ['code' => 'JW-R', 'name_en' => 'Karim Job Works', 'kind' => WorkCenter::OUTSIDE,
            'labour_rate' => '0', 'machine_rate' => '0', 'is_active' => '1'])->assertSessionHasNoErrors();
        $this->post(route('production.bom.store'), ['code' => 'BIS-R', 'product_id' => $biscuit->id, 'yield_qty' => '10', 'is_active' => '1',
            'lines' => [['product_id' => $flour->id, 'kind' => BomLine::INPUT, 'qty' => '20', 'scrap_percent' => '0']]])->assertSessionHasNoErrors();

        $orders = app(ProductionOrders::class);
        $bom = (int) Bom::query()->where('code', 'BIS-R')->value('id');

        // ১ · বন্ধ আদেশ: ২২ কেজি দেওয়া (BOM ২০), চুলা ৯০ মিনিট
        $closed = $orders->release($orders->plan(['bom_id' => $bom, 'warehouse_id' => $warehouse->id, 'planned_qty' => '10']));
        $closed = $orders->issue($closed, [$flour->id => '22']);
        $closed = $orders->logTime($closed, (int) WorkCenter::query()->where('code', 'OVEN-R')->value('id'), '90');
        $closed = $orders->close($orders->receive($closed, '10'));

        // ২ · চলমান আদেশ, মাল কারিগরের কাছে
        $out = $orders->release($orders->plan(['bom_id' => $bom, 'warehouse_id' => $warehouse->id, 'planned_qty' => '5']));
        $orders->sendOut($out, (int) WorkCenter::query()->where('code', 'JW-R')->value('id'), 'dough for wrapping');

        $range = ['from' => now()->toDateString(), 'to' => now()->toDateString()];

        $this->get(route('production.report.show', ['slug' => 'variance', ...$range]))->assertOk()->assertSee($closed->document_no);
        $this->get(route('production.report.show', ['slug' => 'material-use', ...$range]))->assertOk()->assertSee('PRD-R-FLOUR');
        $this->get(route('production.report.show', ['slug' => 'work-center-hours', ...$range]))->assertOk()->assertSee('OVEN-R');
        $this->get(route('production.report.show', ['slug' => 'lead-time', ...$range]))->assertOk()->assertSee($closed->document_no);
        $this->get(route('production.report.show', ['slug' => 'goods-out', ...$range]))->assertOk()->assertSee($out->document_no)->assertSee('Karim Job Works');
        // ⭐ ঘণ্টার টাকায় চাপলে সেই কাজের জায়গার সময়ের খাতা — প্রতিটা সারি তার আদেশ খোলে
        $this->get(route('production.report.show', ['slug' => 'work-center-log', ...$range,
            'work_center_id' => WorkCenter::query()->where('code', 'OVEN-R')->value('id')]))->assertOk()->assertSee($closed->document_no);
        $this->get(route('production.report.show', ['slug' => 'nothing']))->assertNotFound();

        // সংখ্যা: অপচয় ২ কেজি (১০%), চুলা ১.৫ ঘণ্টা
        $engine = app(ReportEngine::class);
        $use = collect($engine->run(ProductionReports::MATERIAL_USE, $range)->rows)->firstWhere('material_id', $flour->id);
        $this->assertNotNull($use);
        $this->assertSame(0, bccomp('2', (string) $use['excess_qty'], 4));
        $this->assertSame(0, bccomp('10', (string) $use['excess_pct'], 2));
        $hours = collect($engine->run(ProductionReports::WORK_CENTER_HOURS, $range)->rows)->first();
        $this->assertSame(0, bccomp('1.5', (string) $hours['hours'], 2));

        // মেনুতে কেবল "সব রিপোর্ট"; পাঁচটা সেন্টারে
        $this->get(route('reports.center'))->assertOk()->assertSee(__('production::report.goods_out'));
    }
}
