<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Engines\Posting\PostingEngine;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Services\AccountsFacts;
use App\Modules\Accounts\Services\StandardChart;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ হিসাবের ড্যাশবোর্ড (মালিক, ২০ ডিসেম্বর ২০২৬):
 *  - চার সংখ্যার কার্ডের নাম (হাতে আছে · ব্যাংক বই · বকেয়া আদায় · পরিশোধযোগ্য) পাতায় থাকে — `data-figures`, নইলে ABOS রূপের মাথার
 *    স্ক্রিপ্ট ধূসর নামগুলো লুকিয়ে ⓘ-তে পাঠাত;
 *  - লাভ-লোকসানে মজুদের ঘাটতি/উদ্বৃত্ত (৫১৬০) আলাদা লাইনে — উদ্বৃত্ত "খরচ"-কে ঋণাত্মক দেখাত না; নিট যেমন ছিল, খাতায় হাত নেই।
 */
final class TheDashboardNamesItsCardsAndKeepsStockGainsApartTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, null);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
    }

    /** @param list<array{0: string|int, 1: string, 2: string}> $lines [কোড বা খাতের id, ডেবিট, ক্রেডিট] */
    private function postLines(array $lines): void
    {
        app(PostingEngine::class)->post(sourceType: 'test:dash-stock', sourceId: random_int(1, 999999), trxDate: now(), branchId: null,
            lines: array_map(fn (array $l): array => array_filter(['account_id' => is_int($l[0]) ? $l[0] : StandardChart::find($l[0])->id,
                'debit' => $l[1] === '0' ? null : $l[1], 'credit' => $l[2] === '0' ? null : $l[2]]), $lines));
    }

    public function test_the_four_cards_carry_their_names(): void
    {
        $page = (string) $this->get(route('accounts.dashboard'))->assertOk()->getContent();

        $this->assertMatchesRegularExpression('/data-figures/', $page);
        foreach (['accounts::field.in_hand', 'accounts::menu.bank_book', 'core.accounting.receivable', 'core.accounting.payable'] as $key) {
            $this->assertStringContainsString(e(__($key)), $page, $key);
        }
    }

    public function test_a_stock_surplus_stands_on_its_own_line_and_the_net_is_unchanged(): void
    {
        $facts = app(AccountsFacts::class);
        $expenseBefore = $facts->expenseThisMonth();
        $diffBefore = $facts->stockDifferenceThisMonth();

        // খরচ ১,০০০ (নগদে) আর মজুদ উদ্বৃত্ত ৩,০০০ (গণনায় বেশি পাওয়া — ৫১৬০ ক্রেডিট); নগদের একটা পাতা-খাত (দল-খাতে দাখিলা হয় না)
        $cash = (int) \App\Modules\Accounts\Models\Account::query()->where('money_kind', \App\Modules\Accounts\Models\Account::CASH)
            ->where('is_group', false)->orderBy('id')->value('id');
        $this->postLines([[StandardChart::COST_OF_GOODS_SOLD, '1000', '0'], [$cash, '0', '1000']]);
        $this->postLines([[$cash, '3000', '0'], [StandardChart::INVENTORY_SHORTAGE_SURPLUS, '0', '3000']]);

        $this->assertSame(0, bccomp(bcsub($facts->stockDifferenceThisMonth(), $diffBefore, 4), '-3000', 4), 'উদ্বৃত্ত ঋণাত্মক — খরচ কমায়');
        $this->assertSame(0, bccomp(bcsub($facts->expenseThisMonth(), $expenseBefore, 4), '-2000', 4), 'মোট খরচ খাতার মতোই (১,০০০ − ৩,০০০)');

        $response = $this->get(route('accounts.dashboard'))->assertOk();
        $page = (string) $response->getContent();
        $this->assertStringContainsString(e(__('accounts::field.stock_surplus')), $page);
        $this->assertStringContainsString('data-pnl-stock', $page);
        // ⓘ নিট আগের হিসাবেই: আয় − মোট খরচ (খাতা যা বলে)
        $net = bcsub((string) $response->viewData('incomeThisMonth'), (string) $response->viewData('expenseThisMonth'), 4);
        $this->assertStringContainsString(\App\Core\Support\Money::format($net), $page);
    }
}
