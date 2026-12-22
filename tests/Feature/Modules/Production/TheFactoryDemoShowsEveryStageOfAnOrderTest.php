<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\QualityInspection;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Production\Demo\FactoryDemoStep;
use App\Modules\Production\Models\ProductionJobWork;
use App\Modules\Production\Models\ProductionOrder;
use Database\Seeders\DemoBusiness\BusinessFile;
use Database\Seeders\DemoBusiness\DemoRun;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ফ্যাক্টরির ডেমো (demo:business factory, ২২ ডিসেম্বর ২০২৬): ফাইলটা নিজের নিয়ম মানে, আর উৎপাদনের ধাপ এক চালানোয়
 *   প্রতিটা অবস্থার আদেশ বানায় — বন্ধ, তৈরি শেষ (পরিদর্শনের অপেক্ষায়), চলছে (মাল কারিগরের কাছে), ছাড়া, পরিকল্পিত, বাতিল;
 *   দ্বিতীয় চালানোয় কিছুই নয়।
 */
final class TheFactoryDemoShowsEveryStageOfAnOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_file_is_clean_and_one_run_makes_every_stage_and_a_second_adds_nothing(): void
    {
        $file = BusinessFile::load('factory');
        $this->assertSame([], $file->problems());

        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($owner);

        $warehouse = Warehouse::query()->where('is_default', true)->firstOrFail();
        $units = \App\Modules\MasterData\Models\Unit::query()->pluck('id', 'code')->all();
        $run = new DemoRun($file, $company, $owner);
        $run->warehouses['FACT'] = $warehouse;

        // ⓘ মাস্টার আর খোলার দিনের ধাপের কাজটুকু — ফাইলের পণ্য, খোলার মজুদ আর তার খরচের স্তর
        foreach ($file->products() as $row) {
            $product = Product::query()->create(['code' => $row['code'], 'name_en' => $row['name_en'], 'name_bn' => $row['name_bn'] ?? null,
                'unit_id' => $units[$row['unit'] ?? 'PCS'], 'purchase_price' => $row['purchase_price'], 'sale_price' => $row['sale_price'],
                'is_active' => true, 'track_batch' => false]);
            $qty = (string) ($row['opening']['FACT'] ?? '0');
            if (bccomp($qty, '0', 4) > 0) {
                app(StockService::class)->move(product: $product, warehouse: $warehouse, sourceType: 'opening', sourceId: 1, floor: $qty);
                app(CostLayerService::class)->receive(product: $product, qty: $qty, unitCost: (string) $row['purchase_price'], sourceType: 'opening', sourceId: 1);
            }
            $run->products[$row['code']] = $product;
        }

        app(FactoryDemoStep::class)->run($run);

        $this->assertSame([], $run->notes(), 'no order was left out');
        $this->assertSame(7, $run->counts()['production orders'] ?? 0);
        $this->assertSame(3, $run->counts()['production BOMs'] ?? 0);

        $by = ProductionOrder::query()->pluck('status')->countBy()->all();
        $this->assertSame(2, $by[ProductionOrder::CLOSED] ?? 0, 'dough and biscuit closed');
        $this->assertSame(1, $by[ProductionOrder::DONE] ?? 0, 'cake made');
        $this->assertSame(1, $by[ProductionOrder::IN_PROGRESS] ?? 0, 'biscuit running');
        $this->assertSame(1, $by[ProductionOrder::RELEASED] ?? 0);
        $this->assertSame(1, $by[ProductionOrder::PLANNED] ?? 0);
        $this->assertSame(1, $by[ProductionOrder::CANCELLED] ?? 0);
        $this->assertSame(1, ProductionJobWork::query()->where('status', ProductionJobWork::SENT)->count(), 'goods with the job worker');
        $this->assertSame(1, QualityInspection::query()->where('source_type', ProductionOrder::STOCK_SOURCE)->where('status', QualityInspection::PENDING)->count(),
            'the cake waits for its inspection');

        $again = new DemoRun($file, $company, $owner);
        app(FactoryDemoStep::class)->run($again);
        $this->assertSame([], $again->counts(), 'a second run adds nothing');
        $this->assertSame(7, ProductionOrder::query()->count());
    }
}
