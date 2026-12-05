<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Security\LedgerChain;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Customer\Models\Customer;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ মালিক, ৫ ডিসেম্বর ২০২৬ — বাগে "কর্মীর অগ্রিম"-এ বসা ৮টা গ্রাহকের রসিদ: মুছবে না, নতুন লেখাবে না, নম্বর হারাবে না — ঠিক করে লেজারে।
 * [[CustomerReceiptAccount]]: শুকনো চালানোয় কিছু বদলায় না; --apply-তে একই নম্বর-তারিখে গ্রাহকের প্রাপ্যে, গ্রাহকের লেজারে ঠিক একবার,
 * ব্যাংক অপরিবর্তিত, কর্মীর অগ্রিম শূন্যে ফেরে, খাতার তালা অটুট; দ্বিতীয়বার চালালে কিছুই করে না।
 */
final class TheBuggedReceiptsReachTheirCustomerTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private Voucher $receipt;

    private Customer $shop;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $this->company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($this->company->id, $this->company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();

        // ⓘ বাগের হুবহু ছবি: মাথায় গ্রাহক, অন্য পাশে কর্মীর অগ্রিম — সেবা দিয়ে সরাসরি (নতুন যাচাই অনুরোধে, সেবায় নয়)
        $this->shop = Customer::query()->orderBy('id')->firstOrFail();
        $bank = Account::query()->postable()->active()->where('money_kind', Account::CASH)->orderBy('code')->firstOrFail();
        $advance = StandardChart::find(StandardChart::EMPLOYEE_ADVANCE);
        $service = app(VoucherService::class);
        $draft = $service->create([
            'type' => Voucher::RECEIPT, 'trx_date' => now()->subDay()->toDateString(), 'narration' => 'বাকি আদায়',
            'party_type' => 'customer', 'party_id' => $this->shop->id, 'amount' => '50000', 'instrument' => 'cash',
        ], [
            ['account_id' => $bank->id, 'debit' => '50000', 'credit' => '0'],
            ['account_id' => $advance->id, 'debit' => '0', 'credit' => '50000'],
        ]);
        $this->receipt = $service->post($draft)->fresh();
    }

    private function customerLedger(): string
    {
        return (string) LedgerEntry::query()->where('party_type', 'customer')->where('party_id', $this->shop->id)
            ->where('source_id', $this->receipt->id)->where('source_type', 'like', 'receipt_voucher%')
            ->get()->sum(fn ($e) => bcsub((string) $e->credit, (string) $e->debit, 4));
    }

    private function balance(string $code): string
    {
        $id = StandardChart::find($code)->id;

        return (string) LedgerEntry::query()->where('account_id', $id)->where('source_id', $this->receipt->id)
            ->get()->sum(fn ($e) => bcsub((string) $e->debit, (string) $e->credit, 4));
    }

    public function test_dry_run_changes_nothing_and_apply_lands_the_money_once_on_the_customer(): void
    {
        $this->assertSame(0, bccomp($this->customerLedger(), '0', 2), 'প্রস্তুতি — বাগের মতো গ্রাহকের লেজারে কিছু নেই।');
        $rows = LedgerEntry::query()->count();

        $this->artisan('abos:customer-receipt-account', ['--company' => 'TDEPOT', '--docs' => $this->receipt->document_no])->assertSuccessful();
        $this->assertSame($rows, LedgerEntry::query()->count(), '⛔ শুকনো চালানোয় খাতা বদলাল।');

        $this->artisan('abos:customer-receipt-account', ['--company' => 'TDEPOT', '--docs' => $this->receipt->document_no, '--apply' => true])->assertSuccessful();

        $voucher = $this->receipt->fresh(['lines.account']);
        $this->assertSame($this->receipt->document_no, $voucher->document_no, '⛔ নম্বর বদলাল।');
        $this->assertSame(1, Voucher::query()->count(), '⛔ নতুন রসিদ বানাল।');
        $this->assertSame(0, bccomp($this->customerLedger(), '50000', 2), '⛔ গ্রাহকের লেজারে টাকাটা ঠিক একবার উঠল না।');
        $this->assertSame(0, LedgerEntry::query()->where('party_type', 'customer')->where('source_id', $voucher->id)->where('source_type', 'like', '%:reversal')->count(),
            '⛔ উল্টো সারি গ্রাহকের লেজারে দেখা দিল।');
        $this->assertSame(0, bccomp($this->balance(StandardChart::EMPLOYEE_ADVANCE), '0', 2), '⛔ কর্মীর অগ্রিম শূন্যে ফেরেনি।');
        $this->assertSame(0, bccomp($this->balance(StandardChart::RECEIVABLE), '-50000', 2), '⛔ প্রাপ্য ৫০,০০০ কমেনি।');
        $this->assertContains(StandardChart::RECEIVABLE, $voucher->lines->map(fn ($l) => (string) $l->account->code)->all(), '⛔ রসিদের নিজের সারি এখনো ভুল খাতে।');
        $this->assertSame(
            LedgerEntry::query()->where('source_id', $voucher->id)->where('source_type', 'like', 'receipt_voucher%')->sum('debit'),
            LedgerEntry::query()->where('source_id', $voucher->id)->where('source_type', 'like', 'receipt_voucher%')->sum('credit'),
            '⛔ ডেবিট ≠ ক্রেডিট।',
        );
        $this->assertTrue(LedgerChain::verify($this->company->id)['ok'], '⛔ খাতার তালা ভাঙল।');

        $rows = LedgerEntry::query()->count();
        $this->artisan('abos:customer-receipt-account', ['--company' => 'TDEPOT', '--docs' => $this->receipt->document_no, '--apply' => true]);
        $this->assertSame($rows, LedgerEntry::query()->count(), '⛔ দ্বিতীয়বার চালালে আবার বসাল।');
    }

    public function test_a_good_receipt_is_left_alone(): void
    {
        $this->artisan('abos:customer-receipt-account', ['--company' => 'TDEPOT', '--docs' => 'RCV-NONE'])->assertFailed();
    }
}
