<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Inventory;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Reports\InventoryPeriodReports;
use App\Modules\MasterData\Models\Unit;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * ⭐ মজুদের ছক আর সারাংশ — পণ্য ধরে দিন/মাস/বছর (মালিক, ২ ডিসেম্বর ২০২৬; [[InventoryPeriodReports]])।
 *
 * হাতে মেলানো উদাহরণ — একটা পণ্য G1, পরিসর ফেব্রুয়ারি–মার্চ ২০২০:
 *   20-01-2020 +100 (পরিসরের আগে → শুরুতে 100);  03-02 +50, 03-02 −30;  10-03 −40
 *   শেষে × মাস:  শুরুতে 100, ফেব্রু 120, মার্চ 80, সময়ের শেষে 80
 *   এল × মাস:   ফেব্রু 50, মার্চ 0, মোট 50;   গেল × মাস: ফেব্রু 30, মার্চ 40, মোট 70
 *   শেষে × দিন:  03-02 120, 10-03 80
 *   সারাংশ × মাস: ফেব্রু 100 / 50 / 30 / 120;  মার্চ 120 / 0 / 40 / 80   (শেষ = শুরু + এল − গেল)
 */
final class TheStockGridMovesFromOpeningToClosingByPeriodTest extends TestCase
{
    use RefreshDatabase;

    private const RANGE = ['from' => '2020-02-01', 'to' => '2020-03-31'];

    private Product $product;

    private Warehouse $warehouse;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->warehouse = Warehouse::query()->firstOrFail();
        $this->product = Product::query()->create([
            'code' => 'SG-G1', 'name_en' => 'Stock grid G1', 'name_bn' => 'মজুদ ছক G1',
            'unit_id' => Unit::query()->orderBy('id')->firstOrFail()->id, 'is_active' => true, 'track_batch' => false,
        ]);

        $this->move('100', '2020-01-20');
        $this->move('50', '2020-02-03');
        $this->move('-30', '2020-02-03');
        $this->move('-40', '2020-03-10');
    }

    public function test_the_grid_shows_on_hand_in_and_out_by_period(): void
    {
        $close = $this->row(['period' => 'month', 'measure' => 'close']);
        $this->assertSame(['100', '120', '80', '80'], $this->cells($close, ['opening', 'p_2020_02', 'p_2020_03', 'row_total']), '⛔ শেষে হাতে ভুল।');

        $in = $this->row(['period' => 'month', 'measure' => 'in']);
        $this->assertSame(['50', '0', '50'], $this->cells($in, ['p_2020_02', 'p_2020_03', 'row_total']), '⛔ এল ভুল।');

        $out = $this->row(['period' => 'month', 'measure' => 'out']);
        $this->assertSame(['30', '40', '70'], $this->cells($out, ['p_2020_02', 'p_2020_03', 'row_total']), '⛔ গেল ভুল।');

        $day = $this->row(['period' => 'day', 'measure' => 'close']);
        $this->assertSame(['120', '80'], $this->cells($day, ['p_2020_02_03', 'p_2020_03_10']), '⛔ দিন ধরে শেষে ভুল।');

        // ⛔ আলাদা পণ্যের পরিমাণ যোগ নয় — পণ্য না বাছলে নিচের মোট নেই
        $all = app(ReportEngine::class)->run(InventoryPeriodReports::PIVOT, self::RANGE + ['period' => 'month'], perPage: 5000);
        $this->assertArrayNotHasKey('p_2020_02', $all->totals);

        $this->get(route('inventory.report.show', ['slug' => 'period-pivot', 'period' => 'month'] + self::RANGE))
            ->assertOk()->assertSee('name="measure"', false)->assertSee('SG-G1');
    }

    public function test_the_summary_moves_from_opening_to_closing(): void
    {
        $rows = collect(app(ReportEngine::class)->run(InventoryPeriodReports::PERIOD_SUMMARY,
            self::RANGE + ['period' => 'month', 'product_id' => $this->product->id], perPage: 5000)->rows)
            ->map(fn ($r) => (array) $r)->keyBy('k');

        $this->assertSame(['100', '50', '30', '120'], $this->cells($rows['2020-02'], ['opening_qty', 'in_qty', 'out_qty', 'closing_qty']));
        $this->assertSame(['120', '0', '40', '80'], $this->cells($rows['2020-03'], ['opening_qty', 'in_qty', 'out_qty', 'closing_qty']));

        $this->get(route('inventory.report.show', ['slug' => 'period-summary', 'period' => 'week'] + self::RANGE))->assertOk();
    }

    private function row(array $extra): array
    {
        $rows = app(ReportEngine::class)->run(InventoryPeriodReports::PIVOT, self::RANGE + $extra, perPage: 5000)->rows;
        $row = collect($rows)->map(fn ($r) => (array) $r)->firstWhere('dim_id', $this->product->id);
        $this->assertNotNull($row, '⛔ পণ্যের সারি নেই।');

        return $row;
    }

    /** @return list<string> */
    private function cells(array $row, array $keys): array
    {
        return array_map(fn (string $k) => rtrim(rtrim(bcadd((string) ($row[$k] ?? '0'), '0', 4), '0'), '.') ?: '0', $keys);
    }

    private function move(string $qty, string $date): void
    {
        DB::table('inv_stock_movements')->insert([
            'company_id' => CompanyContext::id(), 'branch_id' => $this->warehouse->branch_id,
            'product_id' => $this->product->id, 'warehouse_id' => $this->warehouse->id,
            'trx_date' => $date, 'floor_change' => $qty,
            'source_type' => 'test.grid', 'source_id' => $this->product->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
