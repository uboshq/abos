<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Purchase;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\FinancialYear;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseBillLine;
use App\Modules\Purchase\Reports\PurchaseAnalysisReports;
use App\Modules\Supplier\Models\Supplier;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ ক্রয়ের ছক আর সারাংশ — দিন/মাস/বছর ধরে (মালিক, ২ ডিসেম্বর ২০২৬: "ঠিক সেম রিপোর্টটা পারচেজে আসবে"; [[PurchaseAnalysisReports]])।
 *
 * হাতে মেলানো উদাহরণ (ফেব্রুয়ারি–মার্চ ২০২০):
 *   বিল ১  03-02-2020  S1   P1 5 × 10 = 50, P2 2 × 20 = 40   → 90
 *   বিল ২  03-02-2020  S2   P1 1 × 10 = 10                   → 10
 *   বিল ৩  10-03-2020  S1   P2 3 × 20 = 60                   → 60
 *   পণ্য × দিন:   P1 — 03-02: 60;  P2 — 03-02: 40, 10-03: 60;  সর্বমোট 160
 *   সরবরাহকারী × বছর: S1 — 2020: 150;  S2 — 2020: 10
 *   পরিমাণ × মাস: P2 — ফেব্রু 2, মার্চ 3 (নিচের মোট নেই)
 *   সারাংশ × দিন: 03-02 — 2 বিল, নিট 100, গড় 50;  10-03 — 1 বিল, নিট 60;  × বছর: 2020 — 3 বিল, নিট 160
 * ⭐ ক্রয় বিশ্লেষণ (সময়ের ভাগ ছাড়া) আগের মতোই: S1 150।
 */
final class ThePurchaseGridAddsUpByDayMonthAndYearTest extends TestCase
{
    use RefreshDatabase;

    private const RANGE = ['from' => '2020-02-01', 'to' => '2020-03-31'];

    /** @var array<string, int> */
    private array $ids = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        $this->ids['S1'] = Supplier::query()->create(['code' => 'PG-S1', 'name_en' => 'Grid supplier one', 'is_active' => true])->id;
        $this->ids['S2'] = Supplier::query()->create(['code' => 'PG-S2', 'name_en' => 'Grid supplier two', 'is_active' => true])->id;
        $this->ids['P1'] = $this->product('PGB-P1')->id;
        $this->ids['P2'] = $this->product('PGB-P2')->id;

        $this->bill('PGB-1', 'S1', '2020-02-03', [['P1', '5', '10'], ['P2', '2', '20']]);
        $this->bill('PGB-2', 'S2', '2020-02-03', [['P1', '1', '10']]);
        $this->bill('PGB-3', 'S1', '2020-03-10', [['P2', '3', '20']]);
    }

    public function test_the_grid_by_product_and_by_supplier_adds_up(): void
    {
        $day = $this->grid(['group_by' => 'product', 'period' => 'day']);
        $this->assertSame(['60', '0', '60'], $this->cells($day['P1'], ['p_2020_02_03', 'p_2020_03_10', 'row_total']));
        $this->assertSame(['40', '60', '100'], $this->cells($day['P2'], ['p_2020_02_03', 'p_2020_03_10', 'row_total']));
        $this->assertSame('160', $this->plain($day['__totals']['row_total'] ?? null), '⛔ সর্বমোট ভুল।');

        $year = $this->grid(['group_by' => 'supplier', 'period' => 'year']);
        $this->assertSame(['150'], $this->cells($year['S1'], ['p_2020']));
        $this->assertSame(['10'], $this->cells($year['S2'], ['p_2020']));

        $qty = $this->grid(['group_by' => 'product', 'period' => 'month', 'measure' => 'qty']);
        $this->assertSame(['2', '3'], $this->cells($qty['P2'], ['p_2020_02', 'p_2020_03']));
        $this->assertArrayNotHasKey('p_2020_02', $qty['__totals'], '⛔ আলাদা পণ্যের পরিমাণ যোগ হয়েছে।');

        // ⓘ বিশ্লেষণ (সময়ের ভাগ ছাড়া) আগের মতো
        $analysis = collect(app(ReportEngine::class)->run('purchase.analysis', self::RANGE + ['group_by' => 'supplier'], perPage: 5000)->rows)
            ->map(fn ($r) => (array) $r)->firstWhere('dim_key', (string) $this->ids['S1']);
        $this->assertSame('150', $this->plain($analysis['net_value'] ?? null), '⛔ ক্রয় বিশ্লেষণ বদলে গেছে।');
    }

    public function test_the_summary_by_day_and_year_agrees_with_the_grid(): void
    {
        $day = $this->summary(['period' => 'day']);
        $this->assertSame([2, '100', '50'], [(int) $day['2020-02-03']['bills'], $this->plain($day['2020-02-03']['net_value']), $this->plain($day['2020-02-03']['average_bill'])]);
        $this->assertSame([1, '60'], [(int) $day['2020-03-10']['bills'], $this->plain($day['2020-03-10']['net_value'])]);

        $year = $this->summary(['period' => 'year']);
        $this->assertSame([3, '160'], [(int) $year['2020']['bills'], $this->plain($year['2020']['net_value'])]);

        $this->get(route('purchase.report.show', ['slug' => 'period-pivot', 'group_by' => 'supplier', 'period' => 'month'] + self::RANGE))
            ->assertOk()->assertSee('name="group_by"', false)->assertSee('Grid supplier one');
        $this->get(route('purchase.report.show', ['slug' => 'period-summary', 'period' => 'week'] + self::RANGE))->assertOk();
    }

    /** @return array<string, array<string, mixed>> */
    private function grid(array $extra): array
    {
        $result = app(ReportEngine::class)->run(PurchaseAnalysisReports::PIVOT, self::RANGE + $extra, perPage: 5000);
        $out = ['__totals' => $result->totals];
        $names = array_flip($this->ids);

        foreach ($result->rows as $row) {
            $row = (array) $row;
            $name = $names[(int) $row['dim_id']] ?? null;

            if ($name !== null) {
                $out[$name] = $row;
            }
        }

        return $out;
    }

    /** @return array<string, array<string, mixed>> */
    private function summary(array $extra): array
    {
        return collect(app(ReportEngine::class)->run(PurchaseAnalysisReports::PERIOD_SUMMARY, self::RANGE + $extra, perPage: 5000)->rows)
            ->map(fn ($r) => (array) $r)->keyBy('bucket')->all();
    }

    /** @return list<string> */
    private function cells(array $row, array $keys): array
    {
        return array_map(fn (string $k) => $this->plain($row[$k] ?? null), $keys);
    }

    private function plain(mixed $v): string
    {
        return rtrim(rtrim(bcadd((string) ($v ?? '0'), '0', 4), '0'), '.') ?: '0';
    }

    /** @param  list<array{0: string, 1: string, 2: string}>  $lines */
    private function bill(string $no, string $supplier, string $date, array $lines): void
    {
        $total = array_reduce($lines, fn ($s, $l) => bcadd($s, bcmul($l[1], $l[2], 4), 4), '0');
        $bill = PurchaseBill::query()->create([
            'branch_id' => CompanyContext::branchId(),
            'financial_year_id' => FinancialYear::query()->firstOrFail()->id,
            'supplier_id' => $this->ids[$supplier],
            'warehouse_id' => Warehouse::query()->firstOrFail()->id,
            'document_no' => $no, 'trx_date' => $date,
            'subtotal' => $total, 'discount' => '0', 'tax' => '0', 'total' => $total, 'status' => DocumentStatus::CONFIRMED,
        ]);

        foreach ($lines as $n => [$product, $qty, $rate]) {
            PurchaseBillLine::query()->create(['purchase_bill_id' => $bill->id, 'product_id' => $this->ids[$product],
                'qty' => $qty, 'rate' => $rate, 'discount' => '0', 'tax' => '0', 'amount' => bcmul($qty, $rate, 4), 'line_no' => $n + 1]);
        }
    }

    private function product(string $code): Product
    {
        return Product::query()->create([
            'code' => $code, 'name_en' => 'Grid '.$code, 'name_bn' => 'ছক '.$code,
            'unit_id' => Unit::query()->orderBy('id')->firstOrFail()->id, 'is_active' => true, 'track_batch' => false,
        ]);
    }
}
