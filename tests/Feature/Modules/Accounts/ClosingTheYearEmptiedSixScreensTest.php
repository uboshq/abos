<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Engines\Posting\PostingEngine;
use App\Core\Engines\Report\ReportEngine;
use App\Core\Services\LedgerBalances;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\FinancialYear;
use App\Models\User;
use App\Modules\Accounts\Dashboard\AccountsBoard;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Services\AccountsFacts;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\GroupLedgerService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\YearEndService;
use App\Modules\Finance\Services\BudgetService;
use App\Modules\Finance\Services\FinanceCharts;
use App\Modules\Finance\Services\LoanBox;
use App\Modules\Hr\Services\WppfService;
use App\Modules\Sales\Dashboard\SalesBoard;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * বছর বন্ধ করলে ছয়টা পর্দার আয়-খরচ শূন্য হয়ে যেত — চেকলিস্ট (অডিট ২৭ সেপ্টেম্বর) §২, ২ অক্টোবর ২০২৬।
 *
 * ── ⛔ কী ছিল ─────────────────────────────────────────────────────────
 * বছর বন্ধের দাখিলা ([[YearEndService::close()]]) বছরের শেষ দিনে প্রতিটা আয় আর খরচের খাত শূন্য করে
 * সঞ্চিত মুনাফায় সরায়। লাভ-ক্ষতি আর স্থিতিপত্র ঐ দাখিলা চেনে ([[YearEndService::closingSources()]]), কিন্তু
 * আরও ছয় জায়গা চিনত না: খাতওয়ারি খরচ, খাতওয়ারি আয়, খরচের কেন্দ্র, ড্যাশবোর্ডের মাসের আয়-খরচ (আর তার ওপর
 * বিনিয়োগের ফেরত), দল-রিপোর্টের লাভ, আর বাজেটের প্রকৃত খরচ। বছরের শেষ দিনটা পরিসরে পড়লেই ওরা বলত
 * "এই বছরে খরচ শূন্য"।
 *
 * ── ⭐ দাবি ───────────────────────────────────────────────────────────
 * বছর বন্ধ করা কেবল লাভটা মূলধনে সরায় — বছরের আয়-খরচ বদলায় না। তাই ছয়টা সংখ্যাই বন্ধের আগে আর পরে
 * হুবহু এক। ⓘ ডেমোর নিজের সারিও থাকে, তাই পরম অঙ্ক নয়, আগে-পরের সমতা।
 */
final class ClosingTheYearEmptiedSixScreensTest extends TestCase
{
    use RefreshDatabase;

    private FinancialYear $year;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->owner = User::query()->where('email', 'owner@abos.test')->firstOrFail();
        $this->actingAs($this->owner);

        app(StandardChart::class)->install();

        $this->year = FinancialYear::query()->where('is_current', true)->firstOrFail();
    }

    public function test_closing_the_year_changes_no_income_or_expense_screen(): void
    {
        $this->trade(income: '50000', expense: '30000');
        $this->budgetTheLastMonth();

        $before = $this->readAll();

        $this->assertNotSame('0.00', $before['expense_by_head'], 'প্রস্তুতিটাই ভুল — বছরে কোনো খরচ নেই, দাবিটা কিছু মাপত না।');

        app(YearEndService::class)->close($this->year);

        $after = $this->readAll();

        foreach ($before as $screen => $value) {
            $this->assertSame(0, bccomp((string) $after[$screen], (string) $value, 2),
                "⛔ বছর বন্ধের পরে '{$screen}' বদলে গেছে: আগে {$value}, পরে {$after[$screen]} — বন্ধের দাখিলা গোনা হচ্ছে।");
        }
    }

    /**
     * ⭐ তিন ড্যাশবোর্ড আর শ্রমিকের মুনাফা তহবিল — ৩০ ডিসেম্বর ২০২৬ ([[Account::activityBetween()]])।
     *
     * ⛔ হিসাব, ফিন্যান্স আর বিক্রয়ের ড্যাশবোর্ড দুই জেরের ফারাক গুনত, তাই বছরের শেষ মাসে বন্ধের দাখিলাও "আয় কমল, খরচ কমল" হয়ে ঢুকত।
     */
    public function test_closing_the_year_changes_no_dashboard_of_its_last_month(): void
    {
        $this->travelTo(Carbon::parse($this->year->ends_on)->setTime(12, 0));
        $this->trade(income: '50000', expense: '30000', date: Carbon::parse($this->year->ends_on)->startOfMonth()->addDays(9)->toDateString());
        app(PostingEngine::class)->post(sourceType: 'test_wppf', sourceId: 1, trxDate: Carbon::today()->toDateString(), lines: [
            ['account_id' => StandardChart::find(StandardChart::WPPF_EXPENSE)->id, 'debit' => '1000'],
            ['account_id' => app(CashTillService::class)->ensurePrimaryTill()->account->id, 'credit' => '1000'],
        ]);
        app(PostingEngine::class)->post(sourceType: 'test_interest', sourceId: 1, trxDate: Carbon::today()->toDateString(), lines: [
            ['account_id' => StandardChart::find(StandardChart::INTEREST_EXPENSE)->id, 'debit' => '500'],
            ['account_id' => app(CashTillService::class)->ensurePrimaryTill()->account->id, 'credit' => '500'],
        ]);

        $before = $this->readTheDashboards();
        $this->assertSame(0, bccomp($before['accounts']['net'], '18500', 2), 'প্রস্তুতিটাই ভুল — শেষ মাসের লাভ ১৮,৫০০ নয়: '.$before['accounts']['net']);
        $this->assertSame(0, bccomp($before['wppf'], '1000', 2));
        $this->assertSame(0, bccomp($before['interest'], '500', 2), 'প্রস্তুতিটাই ভুল — ঋণের কার্ডে সুদ নেই।');

        app(YearEndService::class)->close($this->year);

        $this->assertSame($before, $this->readTheDashboards(), '⛔ বছর বন্ধের পরে শেষ মাসের ড্যাশবোর্ড বদলে গেছে — বন্ধের দাখিলা গোনা হচ্ছে।');

        // ⓘ পরের মাসে "গত মাসের লাভ" — বন্ধের দাখিলা ঠিক সেখানেই পড়ে
        $this->travelTo(Carbon::parse($this->year->ends_on)->addDays(3)->setTime(12, 0));
        app(LedgerBalances::class)->forget();
        $this->assertSame(0, bccomp(app(AccountsBoard::class)->pnl()['last_net'], '18500', 2));

        // ⛔ আর উল্টো দিক: সঞ্চিত মুনাফায় লাভটা সত্যিই গেছে — সেখানে দাখিলাটা বাদ পড়ে না
        $end = Carbon::parse($this->year->ends_on);
        $this->assertNotSame(0, bccomp(StandardChart::find(StandardChart::RETAINED_EARNINGS)->activityBetween($end, $end), '0', 2));
    }

    /** @return array{accounts: array<string, string>, bars: mixed, finance: mixed, sales: array<string, string>, wppf: string, interest: string} */
    private function readTheDashboards(): array
    {
        app(LedgerBalances::class)->forget();
        $board = app(AccountsBoard::class);
        $months = app(FinanceCharts::class)->performance()['months'];

        return [
            'accounts' => $board->pnl(),
            'bars' => $board->incomeVsExpense(),
            'finance' => end($months),
            'sales' => app(SalesBoard::class)->profitLadder(),
            'wppf' => app(WppfService::class)->figuresFor($this->year)['charged'],
            'interest' => app(LoanBox::class)->on()['interest_month'],
        ];
    }

    /** @return array<string, string> */
    private function readAll(): array
    {
        $from = $this->year->starts_on->toDateString();
        $to = $this->year->ends_on->toDateString();
        $range = ['from' => $from, 'to' => $to];
        $reports = app(ReportEngine::class);
        $facts = app(AccountsFacts::class);
        $group = app(GroupLedgerService::class)->build($this->owner, $from, $to);
        $end = Carbon::parse($to);
        $budget = app(BudgetService::class)->vsActual((int) $end->year, (int) $end->month, (int) $end->month);

        return [
            'expense_by_head' => (string) ($reports->run('accounts.expense_by_head', $range, perPage: 500)->totals['spent'] ?? '0'),
            'income_by_head' => (string) ($reports->run('accounts.income_by_head', $range, perPage: 500)->totals['earned'] ?? '0'),
            'by_cost_centre' => (string) ($reports->run('accounts.by_cost_centre', $range, perPage: 500)->totals['net'] ?? '0'),
            'dashboard_income' => $facts->netOfType(Account::INCOME, Carbon::parse($from), Carbon::parse($to)),
            'dashboard_expense' => $facts->netOfType(Account::EXPENSE, Carbon::parse($from), Carbon::parse($to)),
            'group_profit' => (string) ($group['total']['profit'] ?? '0'),
            'budget_actual' => (string) ($budget->first()['actual'] ?? 'no budget row'),
        ];
    }

    /** খরচের খাতে শেষ মাসের একটা বাজেট — বন্ধের দাখিলা ঠিক ঐ মাসে বসে। */
    private function budgetTheLastMonth(): void
    {
        $end = Carbon::parse($this->year->ends_on);

        app(BudgetService::class)->saveYear((int) $end->year, StandardChart::find(StandardChart::DISCOUNT_GIVEN)->id, null, [(int) $end->month => '1000']);
    }

    /** আয় আর খরচ ([[TheClosingEntryWasCountedFourDifferentWaysTest]]-এর ছাঁচ)। */
    private function trade(string $income, string $expense, ?string $date = null): void
    {
        $cash = app(CashTillService::class)->ensurePrimaryTill()->account;
        // ⓘ বছরের শুরুর দিকে — ভবিষ্যতের তারিখে খাতা লেখে না; বাজেটের শেষ মাসে প্রকৃত তখন শূন্য, আর বন্ধের দাখিলা না চিনলে ঋণাত্মক
        $date ??= $this->year->starts_on->copy()->addMonths(3)->toDateString();

        app(PostingEngine::class)->post(sourceType: 'test_sale', sourceId: 1, trxDate: $date, lines: [
            ['account_id' => $cash->id, 'debit' => $income],
            ['account_id' => StandardChart::find(StandardChart::SALES)->id, 'credit' => $income],
        ]);

        app(PostingEngine::class)->post(sourceType: 'test_spend', sourceId: 1, trxDate: $date, lines: [
            ['account_id' => StandardChart::find(StandardChart::DISCOUNT_GIVEN)->id, 'debit' => $expense],
            ['account_id' => $cash->id, 'credit' => $expense],
        ]);
    }
}
