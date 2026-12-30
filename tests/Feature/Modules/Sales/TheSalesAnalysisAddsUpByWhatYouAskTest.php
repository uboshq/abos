<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Support\CompanyContext;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\ReasonCode;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Reports\SalesAnalysisReport;
use App\Modules\Sales\Services\SalesInvoiceService;
use App\Modules\Sales\Services\SalesReturnService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Sales analysis (report centre, step 3): the same lines, arranged by whatever is asked.
 *
 * Claims:
 *  - for one customer and product: 10 at 10,000 sold and 1 returned is 1,00,000 sold, 10,000 returned, 90,000 net, quantity 9;
 *  - every grouping adds up to the same net, cost and quantity as the profit-by-product report, rows with nothing set included;
 *  - a period splits the same total into its buckets, oldest first;
 *  - another branch's sales are not in it, and the cost columns stay behind their own key;
 *  - the page opens with every grouping, and a customer's figure opens that customer.
 */
final class TheSalesAnalysisAddsUpByWhatYouAskTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private Customer $customer;

    private Product $product;

    /** @var array<string, string> */
    private array $range;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $warehouse = Warehouse::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('is_default', true)->firstOrFail();
        CompanyContext::set($this->company->id, (int) $warehouse->branch_id);

        $this->customer = Customer::acrossDealers()->where('name_en', 'Rahim Traders')->firstOrFail();
        $this->customer->forceFill(['credit_limit' => '100000000', 'credit_days' => 60])->save();
        $this->product = Product::query()->where('name_en', 'Miniket Rice 50kg')->firstOrFail();
        $this->range = ['from' => now()->subDays(1)->toDateString(), 'to' => now()->toDateString()];

        $bills = app(SalesInvoiceService::class);
        $bill = $bills->confirm($bills->create(
            ['customer_id' => $this->customer->id, 'warehouse_id' => $warehouse->id, 'trx_date' => $this->range['from']],
            [['product_id' => $this->product->id, 'qty' => '10', 'rate' => '10000']],
        ))->fresh('lines');

        $returns = app(SalesReturnService::class);
        $returns->confirm($returns->create(
            ['customer_id' => $bill->customer_id, 'warehouse_id' => $bill->warehouse_id, 'sales_invoice_id' => $bill->id, 'trx_date' => $this->range['to'],
                'reason_code_id' => ReasonCode::query()->inContext(ReasonCode::SALES_RETURN)->value('id')],
            [['product_id' => $this->product->id, 'sales_invoice_line_id' => $bill->lines->first()->id, 'qty' => '1']],
        ));
    }

    public function test_one_customer_and_product_reads_as_counted_by_hand(): void
    {
        $asked = ['customer_id' => $this->customer->id, 'product_id' => $this->product->id];
        $before = $this->demoRows($asked);
        $row = collect($this->rows($asked))->sole();

        $this->assertSame((string) $this->customer->id, (string) $row['dim_key']);
        foreach (['qty' => 9, 'sales' => 100000, 'returned' => 10000, 'net_sales' => 90000] as $key => $want) {
            $this->assertEqualsWithDelta($want + $before[$key], (float) $row[$key], 0.01, $key);
        }
        $this->assertEqualsWithDelta((float) $row['net_sales'] - (float) $row['cost'], (float) $row['gross_profit'], 0.01);
    }

    public function test_every_grouping_adds_up_to_the_profit_report(): void
    {
        $sum = fn (array $rows, string $key): float => round(array_sum(array_map(fn (array $r): float => (float) $r[$key], $rows)), 2);
        $wide = ['from' => now()->subYear()->toDateString(), 'to' => now()->toDateString()];
        $truth = app(ReportEngine::class)->run('sales.by_product', $wide, perPage: 5000)->rows;
        $this->assertGreaterThan(0.0, $sum($truth, 'revenue'), 'the profit report is empty: nothing is compared');

        foreach (SalesAnalysisReport::DIMENSIONS as $dimension) {
            foreach ([null, ...SalesAnalysisReport::PERIODS] as $period) {
                $rows = $this->rows([...$wide, 'group_by' => $dimension, ...($period === null ? [] : ['period' => $period])]);
                $name = $dimension.' × '.($period ?? 'whole');

                $this->assertCount(count($rows), array_unique(array_column($rows, 'dim_key')), $name.': the same row twice');
                foreach (['net_sales' => 'revenue', 'cost' => 'cost', 'qty' => 'qty', 'discount' => 'discount'] as $mine => $theirs) {
                    $this->assertEqualsWithDelta($sum($truth, $theirs), $sum($rows, $mine), 0.05, $name.': '.$mine);
                }
            }
        }
    }

    public function test_a_period_splits_the_total_oldest_first(): void
    {
        $rows = $this->rows(['customer_id' => $this->customer->id, 'product_id' => $this->product->id, 'period' => 'day']);

        $this->assertSame([$this->customer->id.'|'.$this->range['from'], $this->customer->id.'|'.$this->range['to']], array_column($rows, 'dim_key'));
        $this->assertEqualsWithDelta(10000, (float) $rows[1]['returned'], 0.01, 'the return belongs to its own day');
    }

    public function test_another_branch_is_not_in_it(): void
    {
        $here = (int) CompanyContext::branchId();
        $other = Branch::query()->withoutGlobalScopes()->where('company_id', $this->company->id)->where('id', '<>', $here)->firstOrFail();
        $asked = ['customer_id' => $this->customer->id, 'product_id' => $this->product->id];

        $this->assertNotSame([], $this->rows([...$asked, 'branch_id' => $here]));
        SalesInvoice::query()->withoutGlobalScopes()->toBase()->update(['branch_id' => $other->id]);
        $left = $this->rows([...$asked, 'branch_id' => $here]);
        $this->assertSame(0.0, (float) array_sum(array_column($left, 'sales')), 'another branch\'s bill is in this branch\'s analysis');
    }

    public function test_the_page_opens_by_everything_and_hides_the_cost(): void
    {
        foreach (SalesAnalysisReport::DIMENSIONS as $dimension) {
            $this->get(route('sales.report.show', ['slug' => 'analysis', 'group_by' => $dimension, ...$this->range]))
                ->assertOk()->assertSee(__('sales::analysis.title'))->assertDontSee('sales::analysis.');
        }

        $this->get(route('sales.report.show', ['slug' => 'analysis', ...$this->range]))->assertOk()
            ->assertSee(__('sales::field.gross_profit'))
            ->assertSee(route('customer.show', $this->customer), false);

        $seller = User::factory()->create(['current_company_id' => $this->company->id]);
        $seller->companies()->attach($this->company->id, ['is_active' => true]);
        $seller->givePermissionTo('sales.report');
        $this->actingAs($seller->fresh())->get(route('sales.report.show', ['slug' => 'analysis', ...$this->range]))->assertOk()
            ->assertSee(__('sales::field.net_sales'))
            ->assertDontSee(__('sales::field.gross_profit'))
            ->assertDontSee(__('sales::field.margin_percent'));
    }

    /**
     * What the demo already had for these filters in these two days, read from the profit report less this test's own papers.
     *
     * @param  array<string, int>  $asked
     * @return array<string, float>
     */
    private function demoRows(array $asked): array
    {
        $rows = app(ReportEngine::class)->run('sales.by_product', [...$this->range, 'customer_id' => $asked['customer_id']], perPage: 1000)->rows;
        $row = collect($rows)->firstWhere('product_id', $asked['product_id']);
        $this->assertNotNull($row);
        $returned = (float) $row['returned'] - 10000;
        $net = (float) $row['revenue'] - 90000;

        return ['qty' => (float) $row['qty'] - 9, 'sales' => $net + $returned, 'returned' => $returned, 'net_sales' => $net];
    }

    /**
     * @param  array<string, mixed>  $asked
     * @return list<array<string, mixed>>
     */
    private function rows(array $asked): array
    {
        return array_values(app(ReportEngine::class)->run(SalesAnalysisReport::KEY, [...$this->range, ...$asked], perPage: 5000)->rows);
    }
}
