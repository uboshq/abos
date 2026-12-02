<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\LedgerBalances;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Reports\MonthlyProfitLossReport;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ মাস ধরে লাভ-ক্ষতি — বাকি রিপোর্টের তালিকা ১.৩ (মালিক, ২ ডিসেম্বর ২০২৬; [[MonthlyProfitLossReport]])।
 *
 * হাতে মেলানো উদাহরণ (ডেমোর আগের অঙ্কের উপরে যা যোগ হলো):
 *   আগের মাস   বিক্রয় 1000, মালের ব্যয় 600, অন্য আয় 50, ভাড়া 100 → মোট মুনাফা 400 (40%), নিট 350 (35%)
 *   এই মাস    বিক্রয় 500, ভাড়া 200                                → মোট মুনাফা 500, নিট 300
 * ⭐ মাসগুলোর নিট লাভের যোগ = একই সময়ের লাভ-ক্ষতির নিট — দুই পাতা এক কথা বলে।
 */
final class TheMonthlyProfitAndLossAddsUpToTheYearTest extends TestCase
{
    use RefreshDatabase;

    private Carbon $lastMonth;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
        $this->lastMonth = now()->subMonthNoOverflow()->startOfMonth()->addDays(9);
    }

    public function test_each_month_splits_like_the_profit_and_loss_and_the_months_add_up_to_it(): void
    {
        $before = $this->byMonth();

        $this->journal($this->lastMonth, [
            [StandardChart::CASH_IN_HAND, '950', null],
            [StandardChart::COST_OF_GOODS_SOLD, '600', null],
            [StandardChart::RENT, '100', null],
            [StandardChart::SALES, null, '1000'],
            [StandardChart::FREIGHT_INCOME, null, '50'],
            [StandardChart::INVENTORY, null, '600'],
        ]);
        $this->journal(now(), [
            [StandardChart::CASH_IN_HAND, '300', null],
            [StandardChart::RENT, '200', null],
            [StandardChart::SALES, null, '500'],
        ]);

        $after = $this->byMonth();

        $last = $this->lastMonth->format('Y-m-01');
        $this->assertSame(
            ['revenue' => '1000', 'cost_of_sales' => '600', 'gross_profit' => '400', 'other_income' => '50', 'expenses' => '100', 'net_profit' => '350'],
            $this->delta($before[$last] ?? [], $after[$last]),
            '⛔ আগের মাসের ভাগ ভুল।',
        );

        $this_ = now()->format('Y-m-01');
        $this->assertSame(
            ['revenue' => '500', 'cost_of_sales' => '0', 'gross_profit' => '500', 'other_income' => '0', 'expenses' => '200', 'net_profit' => '300'],
            $this->delta($before[$this_] ?? [], $after[$this_]),
            '⛔ এই মাসের ভাগ ভুল।',
        );

        // ⓘ হার — কেবল ডেমোর আগের অঙ্ক শূন্য হলে হাতে মেলানো যায়; না হলে সূত্রটাই মেলানো
        $row = $after[$last];
        $gross = bcdiv(bcmul(bcsub($row['revenue'], $row['cost_of_sales'], 4), '100', 4), $row['revenue'], 2);
        $this->assertSame(0, bccomp((string) $row['gross_margin'], $gross, 2), '⛔ মোট মুনাফার হার (বিক্রয় − ব্যয়) ÷ বিক্রয় নয়।');

        // ⭐ মাসগুলোর যোগ = লাভ-ক্ষতি
        $pl = app(ReportEngine::class)->run('accounts.profit_loss', $this->period(), perPage: 5000)->totals;
        $plNet = bcsub((string) ($pl['credit'] ?? '0') ?: '0', (string) ($pl['debit'] ?? '0') ?: '0', 4);
        $months = array_reduce($after, fn (string $c, array $r) => bcadd($c, (string) $r['net_profit'], 4), '0');
        $this->assertSame(0, bccomp($months, $plNet, 4), "⛔ মাসগুলোর নিট {$months}, লাভ-ক্ষতির নিট {$plNet}।");

        $html = (string) $this->get(route('accounts.report.show', ['slug' => 'monthly-profit-loss'] + $this->period()))->assertOk()->getContent();
        $this->assertStringContainsString(__('accounts::menu.monthly_profit_loss'), $html, '⛔ পর্দায় রিপোর্টের নাম নেই।');
    }

    /** @return array<string, string> */
    private function period(): array
    {
        return ['from' => $this->lastMonth->copy()->startOfMonth()->toDateString(), 'to' => now()->toDateString()];
    }

    /** @return array<string, array<string, string>> মাস => সারি */
    private function byMonth(): array
    {
        $rows = app(ReportEngine::class)->run(MonthlyProfitLossReport::KEY, $this->period(), perPage: 5000)->rows;
        $out = [];

        foreach ($rows as $r) {
            $r = (array) $r;
            $out[(string) $r['month']] = array_map(fn ($v) => $v === null ? null : (string) $v, $r);
        }

        return $out;
    }

    /** @return array<string, string> */
    private function delta(array $before, array $after): array
    {
        $out = [];

        foreach (['revenue', 'cost_of_sales', 'gross_profit', 'other_income', 'expenses', 'net_profit'] as $k) {
            $d = bcsub((string) ($after[$k] ?? '0'), (string) ($before[$k] ?? '0'), 4);
            $out[$k] = rtrim(rtrim($d, '0'), '.') ?: '0';
        }

        return $out;
    }

    /** @param list<array{0: string, 1: ?string, 2: ?string}> $lines ছকের কোড, ডেবিট, ক্রেডিট */
    private function journal(Carbon $on, array $lines): void
    {
        $voucher = app(VoucherService::class)->create(
            ['type' => Voucher::JOURNAL, 'trx_date' => $on->toDateString(), 'narration' => 'মাস ধরে লাভ-ক্ষতির দাবি'],
            array_map(fn (array $l) => array_filter([
                'account_id' => (int) StandardChart::find($l[0])->id, 'debit' => $l[1], 'credit' => $l[2],
            ], fn ($v) => $v !== null), $lines),
        );
        app(VoucherService::class)->post($voucher);
        app(LedgerBalances::class)->forget();
    }
}
