<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Dashboard\AccountsBoard;
use App\Modules\Accounts\Services\AccountsFacts;
use App\Modules\Accounts\Services\StandardChart;
use Database\Seeders\DemoSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * ⭐ হিসাবের ড্যাশবোর্ড, ABOS-এর নিজের রূপে — প্রথম পর্দায় বারোটা চার্ট (মালিক, ৭ ডিসেম্বর ২০২৬; নমুনা dashboards-8-charts-7-dec "ঠিক আছে")।
 *
 * দাবি:
 *  ১ বোর্ডের প্রথম ভাগে বারোটা কার্ড; "আয় ও ব্যয় — 12 মাস" একটা রেখা — আগের "6 মাস" আর নিচের "আগের 6 মাস" দুইটাই আর নেই।
 *  ২ নিচের চারটা চার্ট (সেতু, ট্রিম্যাপ, প্রবাহ, এ মাস বনাম গত মাস) উপরে — নিচে আর আঁকা হয় না; বাকি সারি, তালিকা আর সমস্যা কেন্দ্র নিচে থাকে।
 *  ৩ হাতে মেলানো: বারো মাসের শেষ ছয় মাস = আগের ছয় মাসের রেখার হুবহু; ট্রিম্যাপের অঙ্ক = খরচের খাতের মোট।
 */
final class TheAccountsBoardOpensOnTwelveChartsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-20 12:00:00'));
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(tap(User::query()->where('email', 'owner@abos.test')->firstOrFail(), fn (User $u) => $u->forceFill(['ui' => 'rose'])->save()));
        app(StandardChart::class)->install();
        config(['abos.dashboards_v2' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        CompanyContext::clear();
        parent::tearDown();
    }

    public function test_the_first_screen_holds_twelve_charts_and_one_twelve_month_line(): void
    {
        [$html, $x] = $this->page();

        $this->assertSame(12, $x->query('//*[@data-viz-first]/section[contains(@class, "viz-card")]')->length, '⛔ প্রথম পর্দায় বারোটা কার্ড নেই।');
        $this->assertSame(1, substr_count($html, '>'.e(__('accounts::dashboard.viz_ie_12')).'<'), '⛔ "আয় ও ব্যয় — 12 মাস" একবার নয়।');
        $this->assertStringNotContainsString('>'.e(__('accounts::dashboard.viz_ie')).'<', $html, '⛔ আগের "6 মাস" রেখা রয়ে গেছে।');
        $this->assertStringNotContainsString(e(__('accounts::board.r5.ie')), $html, '⛔ নিচের "আগের 6 মাস" রয়ে গেছে — একই মাস দুই চার্টে।');

        foreach (['st.pnl', 'g.tree', 'r5.flow'] as $key) {
            $this->assertSame(1, substr_count($html, '>'.e(__('accounts::board.'.$key)).'<'), '⛔ "'.__('accounts::board.'.$key).'" একবার নয়।');
        }
        foreach (['data-acc-pnl', 'data-acc-tree', 'data-acc-flow', 'data-acc-bullets', 'data-acc-income-expense', 'data-acc-board-trends'] as $gone) {
            $this->assertStringNotContainsString($gone, $html, '⛔ '.$gone.' নিচে আবার আঁকা — চার্টটা উপরে উঠেছে।');
        }
        // ⓘ বাকি নিচের সারি আর তালিকা হারায় না
        foreach (['data-acc-balance-sheet', 'data-acc-trial', 'data-acc-glance', 'data-acc-timeline', 'data-acc-funnel', 'data-acc-problems'] as $kept) {
            $this->assertStringContainsString($kept, $html, '⛔ '.$kept.' হারিয়েছে।');
        }
        foreach (['top_due', 'top_owed', 'needs_finishing', 'transfers_waiting'] as $key) {
            $this->assertStringContainsString(e(__('accounts::dashboard.'.$key)), $html, '⛔ "'.__('accounts::dashboard.'.$key).'" তালিকা হারিয়েছে।');
        }
        foreach ($x->query('//*[@data-viz-board]//*[@role="img"]') as $plot) {
            $this->assertInstanceOf(\DOMElement::class, $plot);
            $this->assertNotSame('', trim((string) $plot->getAttribute('aria-label')), '⛔ চার্টের নাম নেই।');
        }
    }

    public function test_the_charts_add_up_by_hand(): void
    {
        $facts = app(AccountsFacts::class);
        $twelve = $facts->incomeExpenseByMonth(12);
        $this->assertCount(12, $twelve, '⛔ রেখায় বারো মাস নয়।');
        $this->assertSame($facts->incomeExpenseByMonth(6), array_slice($twelve, 6), '⛔ বারো মাসের শেষ ছয় মাস আগের ছয় মাসের রেখা নয়।');

        $tree = app(AccountsBoard::class)->expenseTree();
        $sum = array_reduce($tree['boxes'], fn (string $c, array $b) => bcadd($c, $b['value'], 4), '0');
        $this->assertSame(0, bccomp($sum, $tree['total'], 2), '⛔ ট্রিম্যাপের ঘরের যোগ মোট নয়।');

        [$html] = $this->page();
        if ($tree['boxes'] !== []) {
            $this->assertStringContainsString(e(AccountsBoard::short($tree['total'])), $html, '⛔ ট্রিম্যাপের মাথার অঙ্ক খরচের মোট নয়।');
        }
    }

    /** @return array{0: string, 1: DOMXPath} */
    private function page(): array
    {
        $html = (string) $this->get(route('module.dashboard', ['module' => 'accounts']))->assertOk()->getContent();
        $dom = new DOMDocument;
        @$dom->loadHTML('<?xml encoding="utf-8"?>'.$html);

        return [$html, new DOMXPath($dom)];
    }
}
