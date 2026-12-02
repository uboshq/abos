<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Dashboard\AccountsBoard;
use App\Modules\Accounts\Dashboard\AccountsWidgets;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\AccountsFacts;
use App\Modules\Accounts\Services\CashTillService;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * হাতে নগদ সব জায়গায় একই অঙ্ক — ঋণাত্মক টিলসহ (২৫ নভেম্বরের অডিট ৩: হোমে −310, হিসাবের বোর্ডে 90; বাগ-সারাংশ, ২ ডিসেম্বর ২০২৬;
 * [[AccountsBoard::pipeline()]])।
 *
 * ⛔ আগে বোর্ডের টিলের গোল দাগ কেবল ধনাত্মক টিল যোগ করত: একটা টিল −400 আর আরেকটা +90 হলে হোম বলত −310, বোর্ড বলত 90।
 */
final class TheCashInHandIsOneFigureEverywhereTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();
    }

    public function test_a_till_below_zero_is_counted_on_the_board_as_on_home(): void
    {
        $till = (int) app(CashTillService::class)->ensurePrimaryTill()->account_id;
        $facts = app(AccountsFacts::class);

        // ⓘ টিলটা শূন্যের 400 নিচে — খরচ লেখা হয়েছে হাতে যা ছিল তার চেয়ে বেশি
        $owed = bcadd($facts->sumOf([$till]), '400', 4);
        $this->journal([[StandardChart::find(StandardChart::RENT)->id, $owed, null], [$till, null, $owed]]);

        $this->assertSame('-400.0000', $facts->sumOf([$till]), 'প্রস্তুতিটাই ভুল — টিল −400 নয়।');

        $home = AccountsWidgets::cashInHand();
        $board = app(AccountsBoard::class)->pipeline();

        $this->assertSame($home, $facts->cashInHand(), '⛔ হোম আর হিসাবের পাতা দুই অঙ্ক বলে।');
        $this->assertSame($home, $board['tills_total'], '⛔ বোর্ডের হাতে নগদ '.$board['tills_total'].', হোমে '.$home.' — ঋণাত্মক টিল বাদ পড়েছে।');
        $this->assertContains('-400.0000', array_column($board['tills'], 'value'), '⛔ ঋণাত্মক টিলটা বোর্ডের তালিকায় নেই।');

        $html = (string) $this->get(route('module.dashboard', ['module' => 'accounts']))->assertOk()->getContent();
        $this->assertStringContainsString('data-acc-till-total', $html, '⛔ বোর্ডে হাতে নগদের মোট আঁকা হয়নি।');
    }

    /** @param list<array{0: int, 1: ?string, 2: ?string}> $lines */
    private function journal(array $lines): void
    {
        $voucher = app(VoucherService::class)->create(
            ['type' => Voucher::JOURNAL, 'trx_date' => now()->toDateString(), 'narration' => 'হাতে নগদের দাবি'],
            array_map(fn (array $l) => array_filter(['account_id' => $l[0], 'debit' => $l[1], 'credit' => $l[2]], fn ($v) => $v !== null), $lines),
        );
        app(VoucherService::class)->post($voucher);
        app(\App\Core\Services\LedgerBalances::class)->forget();
    }
}
