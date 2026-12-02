<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Accounts;

use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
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
use Tests\Concerns\ReadsTheRefusal;
use Tests\TestCase;

/**
 * ⛔ গ্রাহককে টাকা দেওয়া যেত না — মালিক, ২ ডিসেম্বর ২০২৬: *"কাস্টমারকে পেমেন্ট দিতে চাইলে হচ্ছে না"*।
 *
 * ⓘ কারণ: পরিশোধের পর্দায় পক্ষ উপরে বসে, তাই "কাকে দেওয়া" খাতের সারি লুকানো আর নিষ্ক্রিয় — খাতটা সার্ভার পক্ষ থেকে বসায়
 *   ([[VoucherRequest::fillAccountFromParty()]])। ⛔ কিন্তু পরিশোধে সেটা কেবল সরবরাহকারীর জন্য লেখা ছিল (২১১১), গ্রাহকের জন্য কিছুই
 *   না — তাই খাত খালি এসে "খাতটা বাছুন" বলে ফিরত, অথচ পর্দায় বাছার ঘরটাই নেই।
 * ⭐ এখন গ্রাহকের পরিশোধ (অগ্রিম বা বেশি দেওয়া টাকা ফেরত, রিফান্ড) তাঁর প্রাপ্যের খাতে (১১১০) ডেবিট, তাঁর নামে — আদায়ের ঠিক উল্টো পথ,
 *   আন্তর্জাতিক নিয়মে গ্রাহকের ক্রেডিট-জের মেটানো।
 */
final class APaymentToACustomerFindsItsAccountTest extends TestCase
{
    use ReadsTheRefusal;
    use RefreshDatabase;

    private Account $till;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);

        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        app(StandardChart::class)->install();

        $this->till = Account::query()->where('money_kind', Account::CASH)->postable()->active()->orderBy('code')->firstOrFail();
        $fund = app(VoucherService::class)->create(
            ['type' => Voucher::JOURNAL, 'trx_date' => now()->subDays(3)->toDateString(), 'narration' => 'কাউন্টারে মূলধন'],
            [['account_id' => $this->till->id, 'debit' => '100000'], ['account_id' => StandardChart::find(StandardChart::OWNER_CAPITAL)->id, 'credit' => '100000']],
        );
        app(VoucherService::class)->post($fund);
    }

    public function test_a_customer_refund_posts_to_the_customers_receivable_in_their_name(): void
    {
        $customer = Customer::query()->orderBy('id')->firstOrFail();

        // ⓘ পর্দা যা পাঠায় তাই — "কাকে দেওয়া" খাত ছাড়া (সারিটা লুকানো)
        $this->from(route('accounts.voucher.create', ['type' => Voucher::PAYMENT]))
            ->post(route('accounts.voucher.store', ['type' => Voucher::PAYMENT]), [
                'type' => Voucher::PAYMENT,
                'trx_date' => now()->toDateString(),
                'narration' => 'অগ্রিমের টাকা ফেরত',
                'gross_amount' => '2500',
                'party_type' => 'customer',
                'party_id' => $customer->id,
                'from_account_id' => $this->till->id,
                'instrument' => 'cash',
            ]);

        $said = $this->refusalMessages();
        $this->assertSame([], $said, '⛔ গ্রাহকের পরিশোধ ফিরে এল: '.json_encode($said, JSON_UNESCAPED_UNICODE));

        $voucher = Voucher::query()->where('type', Voucher::PAYMENT)->latest('id')->firstOrFail();
        $this->assertSame(DocumentStatus::CONFIRMED, $voucher->status, 'পরিশোধ খাতায় বসেনি');

        $receivable = StandardChart::find(StandardChart::RECEIVABLE);
        $lines = LedgerEntry::query()->where('source_type', Voucher::SOURCE_TYPES[Voucher::PAYMENT])->where('source_id', $voucher->id)->get();
        $debit = $lines->first(fn ($l) => bccomp((string) $l->debit, '0', 4) > 0);
        $credit = $lines->first(fn ($l) => bccomp((string) $l->credit, '0', 4) > 0);

        $this->assertSame((int) $receivable->id, (int) $debit->account_id, '⛔ গ্রাহকের রিফান্ড প্রাপ্যের খাতে (১১১০) ডেবিট নয়');
        $this->assertSame(['customer', (int) $customer->id], [(string) $debit->party_type, (int) $debit->party_id], '⛔ ডেবিট গ্রাহকের নামে নয় — তাঁর খাতায় দেখা যাবে না');
        $this->assertSame(0, bccomp((string) $debit->debit, '2500', 4));
        $this->assertSame((int) $this->till->id, (int) $credit->account_id, '⛔ টাকা ক্যাশ থেকে বেরোয়নি');
        $this->assertSame(0, bccomp((string) $credit->credit, '2500', 4));
    }

    public function test_a_chosen_account_is_not_overwritten(): void
    {
        $customer = Customer::query()->orderBy('id')->firstOrFail();
        $other = Account::query()->postable()->active()->where('type', Account::EXPENSE)->orderBy('code')->firstOrFail();

        $this->from(route('accounts.voucher.create', ['type' => Voucher::PAYMENT]))
            ->post(route('accounts.voucher.store', ['type' => Voucher::PAYMENT]), [
                'type' => Voucher::PAYMENT, 'trx_date' => now()->toDateString(), 'narration' => 'বাছা খাত',
                'gross_amount' => '100', 'party_type' => 'customer', 'party_id' => $customer->id,
                'from_account_id' => $this->till->id, 'to_account_id' => $other->id, 'instrument' => 'cash',
            ]);

        $voucher = Voucher::query()->where('type', Voucher::PAYMENT)->latest('id')->first();
        if ($voucher !== null) {
            $this->assertNotSame((int) StandardChart::find(StandardChart::RECEIVABLE)->id, (int) $voucher->lines()->where('debit', '>', 0)->value('account_id'),
                '⛔ যিনি নিজে খাত বেছেছেন, তাঁর বাছাই মুছে প্রাপ্য বসল');
        }
    }
}
