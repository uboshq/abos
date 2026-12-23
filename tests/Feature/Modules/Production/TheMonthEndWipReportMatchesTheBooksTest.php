<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Services\StandardChart;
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
 * ⭐ মাসশেষের চলতি কাজ (WIP) রিপোর্ট — প্রোডাকশন স্যুট দ্বিতীয় ভাগ, ২৩ ডিসেম্বর ২০২৬ ([[ProductionReports::wipMonthEnd()]])।
 *
 * গঠন: ময়দা ৫০ টাকা; BOM ১০ বিস্কুটে ২০ কেজি; চুলা ঘণ্টায় ৬০০।
 *   খোলা আদেশ: ২০ কেজি (১০০০) + চুলা ৬০ মিনিট (৬০০) − ৫ বিস্কুট গ্রহণ (আদর্শ ১০০ × ৫ = ৫০০) = চলতি কাজে ১১০০।
 *   বন্ধ আদেশ: সব খালি — রিপোর্টে নেই।
 *
 * ভাঙার উপায়: গ্রহণ না কাটলে, শ্রম-মেশিন না ধরলে, বন্ধ আদেশ গুনলে, বা বাছা দিনের পরের চলাচল ধরলে — রিপোর্টের মোট খাতার
 *   চলতি কাজের ঘর থেকে সরে যায়, আর এই পরীক্ষা লাল।
 */
final class TheMonthEndWipReportMatchesTheBooksTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_open_orders_wip_at_the_day_end_equals_the_books(): void
    {
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $unit = (int) Unit::query()->where('code', 'PCS')->value('id');
        [$flour, $biscuit] = array_map(
            fn (string $code): Product => Product::query()->create(['code' => $code, 'name_en' => $code, 'name_bn' => $code, 'unit_id' => $unit, 'is_active' => true, 'track_batch' => false]),
            ['WIP-FLOUR', 'WIP-BISCUIT'],
        );
        app(StockService::class)->move(product: $flour, warehouse: $warehouse, sourceType: 'opening', sourceId: 1, floor: '100');
        app(CostLayerService::class)->receive(product: $flour, qty: '100', unitCost: '50', sourceType: 'opening', sourceId: 1);
        $oven = WorkCenter::query()->create(['company_id' => $company->id, 'code' => 'WIP-OVEN', 'name_en' => 'Oven', 'kind' => 'machine',
            'labour_rate' => '300', 'machine_rate' => '300', 'is_active' => true, 'shifts' => 1, 'shift_hours' => '8', 'units' => 1, 'efficiency' => '100', 'off_days' => '5']);
        $bom = Bom::query()->create(['product_id' => $biscuit->id, 'code' => 'WIP-BIS', 'version' => 1, 'yield_qty' => '10', 'is_active' => true]);
        BomLine::query()->create(['bom_id' => $bom->id, 'product_id' => $flour->id, 'kind' => BomLine::INPUT, 'qty' => '20', 'scrap_percent' => '0']);

        $orders = app(ProductionOrders::class);
        $open = $orders->release($orders->plan(['bom_id' => $bom->id, 'warehouse_id' => $warehouse->id, 'planned_qty' => '10']));
        $open = $orders->issue($open, [$flour->id => '20']);
        $open = $orders->logTime($open, (int) $oven->id, '60');
        $open = $orders->receive($open, '5');

        $closed = $orders->release($orders->plan(['bom_id' => $bom->id, 'warehouse_id' => $warehouse->id, 'planned_qty' => '10']));
        $closed = $orders->close($orders->receive($orders->issue($closed, [$flour->id => '22']), '10'));

        $today = now()->toDateString();
        $rows = collect(app(ReportEngine::class)->run(ProductionReports::WIP_MONTH_END, ['from' => $today, 'to' => $today])->rows);

        $this->assertSame([(string) $open->document_no], $rows->pluck('document_no')->map(fn ($n) => (string) $n)->all(), '⛔ বন্ধ আদেশও মাসশেষের চলতি কাজে গোনা হলো');
        $row = $rows->first();
        $this->assertSame(0, bccomp('1000', (string) $row['material_in'], 2));
        $this->assertSame(0, bccomp('600', (string) $row['conversion'], 2), '⛔ লেখা শ্রম-মেশিন চলতি কাজে ধরা হয়নি');
        $this->assertSame(0, bccomp('500', (string) $row['received'], 2));
        $this->assertSame(0, bccomp('1100', (string) $row['wip'], 2));

        // ⭐ মাস বন্ধের মিলানো — রিপোর্টের মোট = খাতায় চলতি কাজের ঘর
        $wip = StandardChart::accountFor(StandardChart::WORK_IN_PROGRESS)->id;
        $books = bcsub((string) LedgerEntry::query()->where('account_id', $wip)->sum('debit'), (string) LedgerEntry::query()->where('account_id', $wip)->sum('credit'), 2);
        $this->assertSame(0, bccomp($books, (string) $rows->sum(fn ($r) => (float) $r['wip']), 2), '⛔ মাসশেষের চলতি কাজ খাতার সাথে মেলে না');

        // ⓘ আগের দিনের শেষে — তখনো কিছু নড়েনি
        $yesterday = now()->subDay()->toDateString();
        $this->assertCount(0, collect(app(ReportEngine::class)->run(ProductionReports::WIP_MONTH_END, ['from' => $yesterday, 'to' => $yesterday])->rows));

        $this->get(route('production.report.show', ['slug' => 'wip-month-end', 'from' => $today, 'to' => $today]))->assertOk()
            ->assertSee($open->document_no)->assertDontSee($closed->document_no);
        $this->get(route('reports.center'))->assertOk()->assertSee(__('production::report.wip_month_end'));
    }
}
