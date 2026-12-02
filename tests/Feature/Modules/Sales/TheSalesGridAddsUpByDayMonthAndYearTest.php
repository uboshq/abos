<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\Unit;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use App\Modules\Sales\Reports\MonthlySalesReport;
use App\Modules\Sales\Reports\SalesPeriodReports;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * ⭐ বিক্রয়ের ছক আর সারাংশ — দিন/মাস/বছর ধরে (মালিক, ২ ডিসেম্বর ২০২৬; [[SalesPeriodReports]], [[MonthlySalesReport::periodSummary()]])।
 *
 * হাতে মেলানো উদাহরণ (ফেব্রুয়ারি–মার্চ ২০২০ — ডেমোর কোনো বিক্রি নেই):
 *   বিল ১  03-02-2020  C1   P1 5 × 10 = 50, P2 2 × 20 = 40            → 90
 *   বিল ২  03-02-2020  C2   P1 1 × 10 = 10                            → 10
 *   বিল ৩  10-03-2020  C1   P2 3 × 20 = 60, বিলের ছাড় 6 (সারিতে ভাগ)  → 54
 *   পণ্য × দিন:   P1 — 03-02: 60;            P2 — 03-02: 40, 10-03: 54;   মোট P1 60, P2 94, সর্বমোট 154
 *   পণ্য × মাস:   P1 — ফেব্রু 60;            P2 — ফেব্রু 40, মার্চ 54
 *   গ্রাহক × বছর: C1 — 2020: 144;            C2 — 2020: 10
 *   পরিমাণ × মাস: P1 — ফেব্রু 6;             P2 — ফেব্রু 2, মার্চ 3 (নিচের মোট নেই — পিস আর অন্য একক যোগ হয় না)
 *   সারাংশ × দিন: 03-02 — 2 বিল, নিট 100, গড় 50;  10-03 — 1 বিল, নিট 54;   × বছর: 2020 — 3 বিল, নিট 154
 * ⭐ ছকের সর্বমোট = সারাংশের নিট = 154; মাসওয়ারি (sales.monthly) আগের মতোই: ফেব্রু 100, মার্চ 54।
 */
final class TheSalesGridAddsUpByDayMonthAndYearTest extends TestCase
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

        $this->ids['C1'] = Customer::query()->create(['code' => 'PG-C1', 'name_en' => 'Grid one', 'is_active' => true])->id;
        $this->ids['C2'] = Customer::query()->create(['code' => 'PG-C2', 'name_en' => 'Grid two', 'is_active' => true])->id;
        $this->ids['P1'] = $this->product('PG-P1')->id;
        $this->ids['P2'] = $this->product('PG-P2')->id;

        $this->bill('PG-1', 'C1', '2020-02-03', '0', [['P1', '5', '10'], ['P2', '2', '20']]);
        $this->bill('PG-2', 'C2', '2020-02-03', '0', [['P1', '1', '10']]);
        $this->bill('PG-3', 'C1', '2020-03-10', '6', [['P2', '3', '20']]);
    }

    public function test_the_product_grid_splits_by_day_and_by_month_and_adds_up(): void
    {
        $day = $this->grid(['group_by' => 'product', 'period' => 'day']);
        $this->assertSame(['60', '0', '60'], $this->cells($day['P1'], ['p_2020_02_03', 'p_2020_03_10', 'row_total']), '⛔ P1 দিন ধরে ভুল।');
        $this->assertSame(['40', '54', '94'], $this->cells($day['P2'], ['p_2020_02_03', 'p_2020_03_10', 'row_total']), '⛔ P2 দিন ধরে ভুল (বিলের ছাড়ের ভাগ?)।');
        $this->assertSame('154', $this->plain($day['__totals']['row_total'] ?? null), '⛔ সর্বমোট ভুল।');
        $this->assertSame('100', $this->plain($day['__totals']['p_2020_02_03'] ?? null), '⛔ দিনের কলামের মোট ভুল।');

        $month = $this->grid(['group_by' => 'product', 'period' => 'month']);
        $this->assertSame(['60', '0'], $this->cells($month['P1'], ['p_2020_02', 'p_2020_03']), '⛔ P1 মাস ধরে ভুল।');
        $this->assertSame(['40', '54'], $this->cells($month['P2'], ['p_2020_02', 'p_2020_03']), '⛔ P2 মাস ধরে ভুল।');
    }

    public function test_the_customer_grid_by_year_and_the_quantity_grid(): void
    {
        $year = $this->grid(['group_by' => 'customer', 'period' => 'year']);
        $this->assertSame(['144'], $this->cells($year['C1'], ['p_2020']), '⛔ C1 বছর ধরে ভুল।');
        $this->assertSame(['10'], $this->cells($year['C2'], ['p_2020']), '⛔ C2 বছর ধরে ভুল।');
        $this->assertSame('154', $this->plain($year['__totals']['row_total'] ?? null), '⛔ গ্রাহক ধরে সর্বমোট পণ্য ধরে সর্বমোটের সমান নয়।');

        $qty = $this->grid(['group_by' => 'product', 'period' => 'month', 'measure' => 'qty']);
        $this->assertSame(['6', '0'], $this->cells($qty['P1'], ['p_2020_02', 'p_2020_03']));
        $this->assertSame(['2', '3', '5'], $this->cells($qty['P2'], ['p_2020_02', 'p_2020_03', 'row_total']));
        $this->assertArrayNotHasKey('p_2020_02', $qty['__totals'], '⛔ আলাদা পণ্যের পরিমাণ যোগ হয়েছে।');

        $one = $this->grid(['group_by' => 'product', 'period' => 'month', 'measure' => 'qty', 'product_id' => $this->ids['P2']]);
        $this->assertSame('5', $this->plain($one['__totals']['row_total'] ?? null), '⛔ একটা পণ্য বাছলেও পরিমাণের মোট নেই।');
    }

    public function test_the_summary_by_day_and_year_agrees_with_the_grid_and_the_monthly_report_is_unchanged(): void
    {
        $day = $this->summary(MonthlySalesReport::PERIOD_SUMMARY, ['period' => 'day']);
        $this->assertSame(['2020-02-03', '2020-03-10'], array_keys($day));
        $this->assertSame([2, '100', '50'], [(int) $day['2020-02-03']['bills'], $this->plain($day['2020-02-03']['net_sales']), $this->plain($day['2020-02-03']['average_bill'])]);
        $this->assertSame([1, '54'], [(int) $day['2020-03-10']['bills'], $this->plain($day['2020-03-10']['net_sales'])]);

        $year = $this->summary(MonthlySalesReport::PERIOD_SUMMARY, ['period' => 'year']);
        $this->assertSame([3, '154'], [(int) $year['2020']['bills'], $this->plain($year['2020']['net_sales'])], '⛔ বছরের সারাংশ ছকের সর্বমোটের সমান নয়।');

        $monthly = $this->summary('sales.monthly', []);
        $this->assertSame(['100', '54'], [$this->plain($monthly['2020-02']['net_sales']), $this->plain($monthly['2020-03']['net_sales'])], '⛔ মাসওয়ারি বদলে গেছে।');
    }

    public function test_too_many_columns_ask_for_a_bigger_split_and_the_pages_draw_their_choices(): void
    {
        try {
            app(ReportEngine::class)->run(SalesPeriodReports::PIVOT, ['from' => '2020-01-01', 'to' => '2020-12-31', 'period' => 'day']);
            $this->fail('⛔ এক বছরের দিন ধরে ছক থামেনি।');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('period', $e->errors());
        }

        $html = (string) $this->get(route('sales.report.show', ['slug' => 'period-pivot', 'group_by' => 'customer', 'period' => 'month'] + self::RANGE))
            ->assertOk()->getContent();
        $this->assertStringContainsString('name="group_by"', $html, '⛔ "কী ধরে" বাছাই পর্দায় নেই।');
        $this->assertStringContainsString('name="period"', $html, '⛔ "সময়ের ভাগ" বাছাই পর্দায় নেই।');
        $this->assertStringContainsString('Grid one', $html);

        $this->get(route('sales.report.show', ['slug' => 'period-summary', 'period' => 'week'] + self::RANGE))->assertOk();
    }

    /** @return array<string, array<string, mixed>> P1/P2/C1/C2 → সারি, আর `__totals` */
    private function grid(array $extra): array
    {
        $result = app(ReportEngine::class)->run(SalesPeriodReports::PIVOT, self::RANGE + $extra, perPage: 5000);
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

    /** @return array<string, array<string, mixed>> ভাগের চাবি → সারি */
    private function summary(string $key, array $extra): array
    {
        return collect(app(ReportEngine::class)->run($key, self::RANGE + $extra, perPage: 5000)->rows)
            ->map(fn ($r) => (array) $r)->keyBy('month')->all();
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

    /** @param  list<array{0: string, 1: string, 2: string}>  $lines  [পণ্য, পরিমাণ, দর] */
    private function bill(string $no, string $customer, string $date, string $billDiscount, array $lines): void
    {
        $subtotal = array_reduce($lines, fn ($s, $l) => bcadd($s, bcmul($l[1], $l[2], 4), 4), '0');
        $invoice = SalesInvoice::query()->create(['document_no' => $no, 'customer_id' => $this->ids[$customer],
            'branch_id' => CompanyContext::branchId(), 'trx_date' => $date, 'due_on' => $date,
            'subtotal' => $subtotal, 'discount' => '0', 'bill_discount' => $billDiscount, 'tax' => '0',
            'total' => bcsub($subtotal, $billDiscount, 4), 'status' => DocumentStatus::CONFIRMED]);

        foreach ($lines as $n => [$product, $qty, $rate]) {
            SalesInvoiceLine::query()->create(['sales_invoice_id' => $invoice->id, 'product_id' => $this->ids[$product],
                'line_no' => $n + 1, 'qty' => $qty, 'rate' => $rate, 'discount' => '0', 'tax' => '0',
                'amount' => bcmul($qty, $rate, 4), 'unit_cost' => '0']);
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
