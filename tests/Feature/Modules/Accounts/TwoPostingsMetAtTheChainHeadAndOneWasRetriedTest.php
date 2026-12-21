<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Engines\Posting\PostingEngine;
use App\Core\Security\LedgerChain;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use Database\Seeders\DemoSeeder;
use Illuminate\Database\QueryException;
use Tests\Concerns\MigratesFreshForRealCommits;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * দুই পোস্ট একসাথে খাতার শিকলের মাথায় — একটা deadlock পেয়ে পুরোটা আবার চালায়, আর খাতায় একবারই (CO, ২০ ডিসেম্বর ২০২৬)।
 *
 * ── ⛔ কী ছিল ─────────────────────────────────────────────────────────
 * [[LedgerChain::next()]] প্রতিটা দাখিলায় কোম্পানির মাথার সারিতে তালা দেয়। abos-64 ডেমোতে রসিদ পোস্ট করতে গিয়ে
 * `ledger_chain_heads`-এ deadlock (1213) পেয়েছিলেন — MySQL একটা লেনদেন মেরে ফেলে, আর মানুষ দেখেন একটা ভুল।
 *
 * ── ⭐ এখন ─────────────────────────────────────────────────────────────
 * ভাউচারের পোস্ট আর বাতিল, আর পোস্টিং ইঞ্জিন — সবচেয়ে বাইরের লেনদেনে deadlock বা lock-wait এলে পুরো লেনদেন আবার
 * ([[PostingEngine::DEADLOCK_ATTEMPTS]])। MySQL আগের চেষ্টাটা পুরো ফিরিয়ে দেয়, তাই সারি একবারই, শিকলও অটুট।
 *
 * ── ⓘ কেন DatabaseMigrations ──────────────────────────────────────────
 * RefreshDatabase প্রতিটা টেস্ট একটা লেনদেনে মোড়ে, তখন ভাউচারের লেনদেন ভেতরের স্তর — আর Laravel ভেতরের স্তরে আবার চালায়
 * না (ঠিকই করে: আসল deadlock-এ পুরোটা মরে)। এখানে ভাউচারের লেনদেনই সবচেয়ে বাইরের, যেমন একটা আসল অনুরোধে।
 * প্রথম চেষ্টার deadlock সাজানো: খাতার সারি বসার মুহূর্তে একবার MySQL-এর নিজের বার্তায় QueryException।
 */
final class TwoPostingsMetAtTheChainHeadAndOneWasRetriedTest extends TestCase
{
    use MigratesFreshForRealCommits;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        $this->companyId = (int) $company->id;
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());

        app(StandardChart::class)->install();
    }

    /** ⚠️ কমিট হওয়া সারি তুলে নেওয়া — [[TwoTransfersEmptiedOneTillTest::tearDown()]]-এর একই কারণ। */
    protected function tearDown(): void
    {
        while (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=0');

        foreach (DB::select('SHOW TABLES') as $row) {
            $table = array_values((array) $row)[0];

            if ($table !== 'migrations') {
                DB::table($table)->truncate();
            }
        }

        DB::statement('SET FOREIGN_KEY_CHECKS=1');

        parent::tearDown();
    }

    public function test_a_receipt_that_hits_a_deadlock_is_posted_on_the_second_try_and_the_books_hold_it_once(): void
    {
        $vouchers = app(VoucherService::class);
        $voucher = $this->receipt('500');
        $head = $this->headEntries();
        $tries = $this->failFirstLedgerRow('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction');

        $posted = $vouchers->post($voucher);

        $this->assertSame(DocumentStatus::CONFIRMED, $posted->status, '⛔ খাতায় সারি, অথচ কাগজ খসড়া — আবার চেষ্টায় মডেল পুরনো ছিল।');
        $this->assertSame(DocumentStatus::CONFIRMED, Voucher::query()->whereKey($voucher->id)->value('status'));
        $this->assertSame(2, $this->rowsOf($voucher), '⛔ খাতায় দুবার — আগের চেষ্টার সারি থেকে গেল।');
        $this->assertSame($head + 2, $this->headEntries(), 'the chain head counts each row once');
        $this->assertTrue(LedgerChain::verify($this->companyId)['ok'], 'the chain still holds');
        $this->assertSame(3, $tries(), 'one refused row, then the two rows of the second try');
    }

    public function test_a_cancel_that_waits_too_long_for_the_lock_reverses_once_on_the_second_try(): void
    {
        $vouchers = app(VoucherService::class);
        $voucher = $vouchers->post($this->receipt('300'));
        $head = $this->headEntries();
        $this->failFirstLedgerRow('SQLSTATE[HY000]: General error: 1205 Lock wait timeout exceeded; try restarting transaction');

        $cancelled = $vouchers->cancel($voucher, 'wrong till');

        $this->assertSame(DocumentStatus::CANCELLED, $cancelled->status);
        $this->assertSame(DocumentStatus::CANCELLED, Voucher::query()->whereKey($voucher->id)->value('status'));
        $this->assertSame(4, $this->rowsOf($voucher), 'two rows posted, two reversed — not four reversed');
        $this->assertSame($head + 2, $this->headEntries());
        $this->assertTrue(LedgerChain::verify($this->companyId)['ok']);
    }

    public function test_a_mistake_that_is_not_a_lock_is_not_tried_again(): void
    {
        $voucher = $this->receipt('200');
        $tries = $this->failFirstLedgerRow('SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry');

        try {
            app(VoucherService::class)->post($voucher);
            $this->fail('⛔ তালার বাইরের ভুল চাপা পড়ল।');
        } catch (QueryException) {
        }

        $this->assertSame(1, $tries(), 'only a deadlock or a lock wait is tried again');
        $this->assertSame(0, $this->rowsOf($voucher));
        $this->assertSame(DocumentStatus::DRAFT, Voucher::query()->whereKey($voucher->id)->value('status'));
    }

    private function receipt(string $amount): Voucher
    {
        $vouchers = app(VoucherService::class);

        return $vouchers->create(['type' => Voucher::RECEIPT, 'trx_date' => now()->toDateString(), 'branch_id' => CompanyContext::branchId(), 'narration' => 'Chain retry'],
            $vouchers->twoLineEntry(type: Voucher::RECEIPT, fromAccountId: (int) StandardChart::accountFor(StandardChart::OWNER_CAPITAL)->id,
                toAccountId: (int) $vouchers->moneyAccounts()->first()->id, amount: $amount));
    }

    /**
     * খাতার প্রথম সারিটা MySQL-এর বার্তায় ফেরে, বাকিরা বসে।
     *
     * @return \Closure(): int কতবার সারি বসানোর চেষ্টা হল
     */
    private function failFirstLedgerRow(string $message): \Closure
    {
        $count = 0;
        LedgerEntry::creating(function () use (&$count, $message): void {
            if ($count++ === 0) {
                throw new QueryException((string) DB::getDefaultConnection(), 'insert into `ledger_entries`', [], new \PDOException($message));
            }
        });

        return function () use (&$count): int {
            return $count;
        };
    }

    private function rowsOf(Voucher $voucher): int
    {
        return LedgerEntry::query()->withoutGlobalScopes()->where('source_type', Voucher::SOURCE_TYPES[$voucher->type])->where('source_id', $voucher->id)->count()
            + LedgerEntry::query()->withoutGlobalScopes()->where('source_id', $voucher->id)->where('source_type', 'like', '%reversal%')->count();
    }

    private function headEntries(): int
    {
        return (int) DB::table('ledger_chain_heads')->where('company_id', $this->companyId)->value('entries');
    }
}
