<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Production;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\QualityInspection;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Production\Demo\FactoryDemoStep;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\BomChange;
use App\Modules\Production\Models\ProductionFloorRun;
use App\Modules\Production\Models\ProductionJobWork;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\WorkCenter;
use App\Modules\Production\Models\WorkCenterClosure;
use App\Modules\Production\Services\LotGenealogy;
use App\Modules\Sales\Demo\FactoryGoodsSoldStep;
use App\Modules\Sales\Models\PricingRule;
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
        $units = Unit::query()->pluck('id', 'code')->all();
        $run = new DemoRun($file, $company, $owner);
        $run->warehouses['FACT'] = $warehouse;

        // ⓘ মাস্টার আর খোলার দিনের ধাপের কাজটুকু — ফাইলের পণ্য, খোলার মজুদ আর তার খরচের স্তর
        foreach ($file->products() as $row) {
            $product = Product::query()->create(['code' => $row['code'], 'name_en' => $row['name_en'], 'name_bn' => $row['name_bn'] ?? null,
                'unit_id' => $units[$row['unit'] ?? 'PCS'], 'purchase_price' => $row['purchase_price'], 'sale_price' => $row['sale_price'], 'wholesale_price' => $row['wholesale_price'] ?? null,
                'is_active' => true, 'track_batch' => (bool) ($row['batch'] ?? false)]);
            $qty = (string) ($row['opening']['FACT'] ?? '0');
            if (bccomp($qty, '0', 4) > 0) {
                app(StockService::class)->move(product: $product, warehouse: $warehouse, sourceType: 'opening', sourceId: 1, floor: $qty);
                app(CostLayerService::class)->receive(product: $product, qty: $qty, unitCost: (string) $row['purchase_price'], sourceType: 'opening', sourceId: 1);
            }
            $run->products[$row['code']] = $product;
        }
        // ⓘ গল্পের দুই কেনা — ময়দার দুই লট (৫ আর ৪০ কেজি), আগেরটার মেয়াদ আগে শেষ
        foreach ([['L-MAIDA-1', '5', 100], ['L-MAIDA-2', '40', 116]] as [$no, $qty, $days]) {
            $lot = Batch::query()->create(['product_id' => $run->products['RM-MAIDA']->id, 'batch_no' => $no, 'expiry_date' => now()->addDays($days)->toDateString()]);
            app(StockService::class)->move(product: $run->products['RM-MAIDA'], warehouse: $warehouse, sourceType: 'opening', sourceId: $lot->id, floor: $qty, batch: $lot);
            app(CostLayerService::class)->receive(product: $run->products['RM-MAIDA'], qty: $qty, unitCost: '68', sourceType: 'opening', sourceId: $lot->id, batch: $lot);
        }

        app(FactoryDemoStep::class)->run($run);
        // ⭐ mgo-র কোম্পানির মতো কড়া দামের নিয়ম — মান দাম থেকে নিচে ০%-ও নয়, আটকাও (prd-walk, ২৪ ডিসেম্বর ২০২৬): কুকির বিল পাইকারি
        //   দরে (৪২, খুচরা ৫০), তাই ভিত্তি-দর পাইকারি না হলে বিলটা ফেরত আসত আর ডেমোতে বিক্রিই থাকত না
        $settings = app(SettingsService::class);
        $settings->set(PricingRule::POLICY, PricingRule::BLOCK);
        $settings->set(PricingRule::BELOW, true);
        $settings->set(PricingRule::TOLERANCE, '0');
        $settings->flush();
        app(FactoryGoodsSoldStep::class)->run($run);

        $this->assertSame([], $run->notes(), 'no order was left out');
        $this->assertSame(10, $run->counts()['production orders'] ?? 0, 'seven of part one, then cookie, rework and unbuild');
        $this->assertSame(5, $run->counts()['production BOMs'] ?? 0);
        $this->assertSame(1, $run->counts()['production capacity settings'] ?? 0);
        $this->assertSame(1, $run->counts()['production change orders'] ?? 0);
        $this->assertSame(1, $run->counts()['factory goods sold'] ?? 0, 'the cookie sale is the Sales step after the factory');
        $this->assertSame(1, $run->counts()['production floor clocks'] ?? 0);

        // ⭐ দ্বিতীয় ভাগ — শিফট, বন্ধের দিন, ECO, backflush, মেঝের ঘড়ি, পুনর্কাজ, ভেঙে আলাদা, আর ময়দার লট থেকে কুকির বিল
        $oven = WorkCenter::query()->where('code', 'OVEN-1')->sole();
        $this->assertSame(2, $oven->shifts);
        $this->assertSame([5], $oven->offDays());
        $this->assertSame(1, WorkCenterClosure::query()->count());
        $this->assertSame(BomChange::APPLIED, BomChange::query()->sole()->status);
        $this->assertTrue((bool) Bom::query()->where('code', 'BOM-COOKIE')->value('backflush'));
        $kinds = ProductionOrder::query()->pluck('kind')->countBy()->all();
        $this->assertSame(1, $kinds[ProductionOrder::KIND_REWORK] ?? 0);
        $this->assertSame(1, $kinds[ProductionOrder::KIND_UNBUILD] ?? 0);
        $this->assertSame(3, ProductionFloorRun::query()->whereNotNull('stopped_at')->count(), 'oven and packing on the cookie, rewrap');
        $this->assertSame(1, ProductionFloorRun::query()->running()->count(), 'packing still running on the biscuit');
        $firstLot = Batch::query()->where('batch_no', 'L-MAIDA-1')->sole();
        $ahead = app(LotGenealogy::class)->forward($firstLot);
        $this->assertNotEmpty($ahead['used_in'], 'the first maida lot went into the cookie order');
        $cookieLot = $ahead['used_in'][0]['outputs'][0]['tree'];
        $this->assertNotEmpty($cookieLot['went_out'], 'and the cookie lot reached a bill');

        $by = ProductionOrder::query()->pluck('status')->countBy()->all();
        $this->assertSame(5, $by[ProductionOrder::CLOSED] ?? 0, 'dough, biscuit, cookie, rework and unbuild closed');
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
        $this->assertSame(10, ProductionOrder::query()->count());
    }
}
