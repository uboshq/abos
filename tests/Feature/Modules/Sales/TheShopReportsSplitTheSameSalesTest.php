<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Sales;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Engines\Report\ReportResult;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Reports\CustomerInsightReports;
use App\Modules\Sales\Reports\ShopSalesReports;
use App\Modules\Sales\Services\DirectSaleService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * ⭐ দোকানের রিপোর্ট ([[ShopSalesReports]]) — মালিক, ৩১ ডিসেম্বর ২০২৬।
 *
 * দাবি: যে ভাগেই সাজাও (ক্যাটাগরি, ঘণ্টা, বার × ঘণ্টা, বিল, ক্যাশিয়ার) মোট পণ্য ধরে রিপোর্টের মোটের সমান; ঘণ্টা, বার আর ক্যাশিয়ারের
 * ছাঁকনি ঠিক ঐ বিলগুলোই রাখে; দাম বদলের আগে-পরের গড় হাতে গোনা অঙ্কের সমান।
 */
final class TheShopReportsSplitTheSameSalesTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    private int $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);
        $this->product = (int) Product::query()->where('name_en', 'Cosmos Biscuit 40gm')->value('id');
    }

    private function sell(string $qty, ?string $writtenAt = null, ?int $by = null): SalesInvoice
    {
        $before = (int) SalesInvoice::query()->max('id');
        app(DirectSaleService::class)->complete(
            ['customer_id' => (int) Customer::query()->where('name_en', 'Rahim Traders')->value('id'),
                'warehouse_id' => Warehouse::query()->where('is_default', true)->value('id'), 'own_transport' => '1'],
            [['product_id' => $this->product, 'qty' => $qty, 'rate' => '10', 'free_qty' => '0']],
        );
        $bill = SalesInvoice::query()->where('id', '>', $before)->latest('id')->firstOrFail();
        $written = array_filter(['created_at' => $writtenAt, 'created_by' => $by]);
        if ($written !== []) {
            DB::table('sal_invoices')->where('id', $bill->id)->update($written);
        }

        return $bill->refresh();
    }

    /** @param array<string, mixed> $f */
    private function run_(string $key, array $f = []): ReportResult
    {
        return app(ReportEngine::class)->run($key, ['from' => now()->subDays(40)->toDateString(), 'to' => now()->toDateString(), ...$f]);
    }

    public function test_every_split_adds_up_to_the_product_report(): void
    {
        $this->sell('6', '2026-12-05 09:15:00');
        $this->sell('4', '2026-12-05 18:40:00');

        $whole = $this->run_('sales.by_product')->totals;
        $this->assertGreaterThan(0, (float) $whole['revenue']);

        foreach ([ShopSalesReports::CATEGORY, ShopSalesReports::HOUR, ShopSalesReports::WEEKDAY_HOUR, ShopSalesReports::BILL_PROFIT, ShopSalesReports::CASHIER_PROFIT] as $key) {
            $totals = $this->run_($key)->totals;
            $this->assertEqualsWithDelta((float) $whole['revenue'], (float) $totals['net_sales'], 0.01, "⛔ {$key}: নিট বিক্রি পণ্য ধরে রিপোর্টের সমান নয়");
            if (isset($totals['gross_profit'])) {
                $this->assertEqualsWithDelta((float) $whole['gross_profit'], (float) $totals['gross_profit'], 0.01, "⛔ {$key}: লাভ পণ্য ধরে রিপোর্টের সমান নয়");
            }
        }
    }

    public function test_the_hour_the_weekday_and_the_cashier_keep_only_their_own_bills(): void
    {
        $cashier = User::factory()->create(['current_company_id' => $this->company->id, 'is_active' => true]);
        $cashier->companies()->attach($this->company->id, ['is_active' => true]);

        // ⓘ ৫ ডিসেম্বর ২০২৬ শনিবার (d7), ৬ ডিসেম্বর রবিবার (d1)
        $morning = $this->sell('6', '2026-12-05 09:15:00');
        $evening = $this->sell('4', '2026-12-06 18:40:00', $cashier->id);

        $numbers = fn (array $f): array => array_column($this->run_(ShopSalesReports::BILL_PROFIT, $f)->rows, 'document_no');

        $this->assertContains($morning->document_no, $numbers(['hour' => 'h09', 'weekday' => 'd7']));
        $this->assertNotContains($evening->document_no, $numbers(['hour' => 'h09']));
        $this->assertNotContains($evening->document_no, $numbers(['weekday' => 'd7']));
        $this->assertSame([$evening->document_no], $numbers(['biller_id' => $cashier->id]));

        $hours = collect($this->run_(ShopSalesReports::WEEKDAY_HOUR, ['biller_id' => $cashier->id])->rows);
        $this->assertCount(1, $hours);
        $this->assertSame('h18', $hours[0]['hour_key']);
        $this->assertSame(0, bccomp((string) $hours[0]['net_sales'], (string) $hours[0]['d1'], 4), '⛔ রবিবারের বিক্রি রবিবারের ঘরে নেই');
        $this->assertEqualsWithDelta(0.0, (float) $hours[0]['d7'], 0.001);
    }

    public function test_the_price_effect_is_the_daily_average_before_and_after(): void
    {
        $sold = $this->sell('6');
        DB::table('sal_invoices')->where('id', $sold->id)->update(['trx_date' => now()->subDays(12)->toDateString()]);
        $before = (float) DB::table('sal_invoice_lines as l')->join('sal_invoices as i', 'i.id', '=', 'l.sales_invoice_id')->whereNull('i.deleted_at')
            ->whereIn('i.status', DocumentStatus::POSTED)->where('i.company_id', $this->company->id)->where('l.product_id', $this->product)
            ->whereBetween('i.trx_date', [now()->subDays(39)->toDateString(), now()->subDays(10)->toDateString()])->sum('l.qty');

        $paper = DB::table('sal_price_changes')->insertGetId(['public_id' => (string) Str::ulid(), 'company_id' => $this->company->id, 'document_no' => 'PCH-T1',
            'reason' => 'test', 'status' => 'applied', 'lines_count' => 1, 'applied_at' => now()->subDays(9)->setTime(12, 0), 'created_at' => now(), 'updated_at' => now()]);
        DB::table('sal_price_change_lines')->insert(['public_id' => (string) Str::ulid(), 'company_id' => $this->company->id, 'price_change_id' => $paper,
            'product_id' => $this->product, 'old_price' => '10', 'new_price' => '12', 'status' => 'applied', 'created_at' => now(), 'updated_at' => now()]);

        $rows = $this->run_(ShopSalesReports::PRICE_EFFECT)->rows;
        $this->assertCount(1, $rows);
        $this->assertSame('PCH-T1', $rows[0]['document_no']);
        $this->assertEqualsWithDelta(20.0, (float) $rows[0]['price_change'], 0.001);
        $this->assertSame(10, (int) $rows[0]['days_after'], '⛔ বদলের দিন থেকে আজ পর্যন্ত ১০ দিন');
        $this->assertEqualsWithDelta(round($before / 30, 2), (float) $rows[0]['qty_before'], 0.011);
    }

    public function test_rfm_puts_every_buyer_of_the_period_in_one_group(): void
    {
        $this->sell('6');
        $rows = $this->run_(CustomerInsightReports::RFM)->rows;

        $this->assertNotEmpty($rows);
        $this->assertSame(count($rows), count(array_unique(array_column($rows, 'source_id'))), '⛔ এক গ্রাহক দুই সারিতে');
        foreach ($rows as $row) {
            $this->assertMatchesRegularExpression('/^[1-5]-[1-5]-[1-5]$/', (string) $row['score']);
            $this->assertNotSame('', (string) $row['segment']);
        }
    }

    public function test_the_cost_and_the_profit_stay_behind_their_key(): void
    {
        foreach ([ShopSalesReports::CATEGORY, ShopSalesReports::HOUR, ShopSalesReports::BILL_PROFIT, ShopSalesReports::CASHIER_PROFIT, ShopSalesReports::PRICE_EFFECT] as $key) {
            foreach (app(ReportEngine::class)->get($key)->columns as $column) {
                if (preg_match('/cost|profit|margin/', $column->key) === 1) {
                    $this->assertSame('sales.cost.view', $column->permission, "⛔ {$key}.{$column->key} খরচের চাবি ছাড়া দেখা যায়");
                }
            }
        }
    }

    public function test_the_cashiers_page_shows_the_time_worked(): void
    {
        DB::table('sal_counter_shifts')->insert(['public_id' => (string) Str::uuid(), 'company_id' => $this->company->id, 'branch_id' => $this->company->defaultBranch()?->id,
            'cash_till_id' => (int) DB::table('cash_tills')->where('company_id', $this->company->id)->value('id'), 'user_id' => $this->owner->id,
            'opened_at' => now()->subDays(1)->setTime(9, 0), 'closed_at' => now()->subDays(1)->setTime(17, 30), 'status' => 'closed', 'created_at' => now(), 'updated_at' => now()]);

        $this->get(route('pos.cashiers'))->assertOk()->assertSee(__('pos::books.col.hours'))->assertSee('8:30');
    }
}
