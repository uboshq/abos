<?php

declare(strict_types=1);

namespace Tests\Feature\Modules\Pos;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Customer\Models\Customer;
use App\Modules\Pos\Models\GiftCardMove;
use App\Modules\Pos\Services\GiftCardService;
use App\Modules\Sales\Models\SalesInvoice;
use App\Core\Support\DocumentStatus;
use Database\Seeders\DemoSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ⭐ বিল ফেরত/বাতিলে ক্যাশব্যাক ফেরত (CO/মালিক, ১৮ ডিসেম্বর ২০২৬) — [[GiftCardService::clawback()]]।
 *
 * ⓘ যা ধরে: কার্ডে যত বাকি তত কাটে (খাতা ডেবিট ২১৫১ / ক্রেডিট ৫৩০০); আগেই খরচ হলে ঘাটতি ক্রেতার পাওনায়; একই ঘটনায় দুবার নয়;
 *   কয়েক ঘটনা মিলে দেওয়া অঙ্কের বেশি নয়; অন্য বিলের কার্ড ছোঁয় না।
 */
final class TheCashbackGoesBackWithTheBillTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private SalesInvoice $invoice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoSeeder::class);
        $company = Company::query()->where('code', 'TDEPOT')->firstOrFail();
        CompanyContext::set($company->id, $company->defaultBranch()?->id);
        $this->actingAs(User::query()->where('email', 'owner@abos.test')->firstOrFail());
        $this->customer = Customer::query()->firstOrFail();
        $this->invoice = $this->aBill($this->customer);
    }

    public function test_the_card_gives_back_what_it_still_holds_and_only_once(): void
    {
        $gift = app(GiftCardService::class);
        $card = $gift->cashback($this->customer, '200', $this->invoice);

        $out = $gift->clawback($this->invoice, 'return:1', '0.5');
        $this->assertSame(0, bccomp($out['taken'], '100', 2));
        $this->assertSame(0, bccomp((string) $card->fresh()->balance, '100', 2));

        $again = $gift->clawback($this->invoice, 'return:1', '0.5');
        $this->assertSame(0, bccomp($again['taken'], '0', 2), 'একই ফেরতে দুবার নয়।');

        $gift->clawback($this->invoice, 'cancel:'.$this->invoice->id, '1');
        $this->assertSame(0, bccomp((string) $card->fresh()->balance, '0', 2), 'মোট দেওয়া অঙ্কের বেশি কাটে না।');
        $this->assertSame(0, bccomp((string) GiftCardMove::query()->where('gift_card_id', $card->id)->where('kind', GiftCardMove::CLAWBACK)->sum('amount'), '200', 2));

        $move = GiftCardMove::query()->where('gift_card_id', $card->id)->where('kind', GiftCardMove::CLAWBACK)->firstOrFail();
        $voucher = Voucher::query()->with('lines.account')->findOrFail($move->voucher_id);
        $debit = $voucher->lines->first(fn ($l) => bccomp((string) $l->debit, '0', 2) > 0);
        $credit = $voucher->lines->first(fn ($l) => bccomp((string) $l->credit, '0', 2) > 0);
        $this->assertSame('2151', (string) $debit?->account?->code);
        $this->assertSame('5300', (string) $credit?->account?->code);
    }

    public function test_spent_cashback_is_charged_to_the_customer(): void
    {
        $gift = app(GiftCardService::class);
        $card = $gift->cashback($this->customer, '200', $this->invoice);
        $card->forceFill(['balance' => '50'])->saveQuietly();

        $out = $gift->clawback($this->invoice, 'cancel:'.$this->invoice->id, '1');

        $this->assertSame(0, bccomp($out['taken'], '50', 2));
        $this->assertSame(0, bccomp($out['short'], '150', 2));
        $this->assertSame(0, bccomp(GiftCardService::shortfallOf('cancel:'.$this->invoice->id), '150', 2), 'ক্রেতার নিজের কার্ড — নগদ ফেরত থেকে কমবে।');

        $short = GiftCardMove::query()->where('gift_card_id', $card->id)->where('ref', 'cancel:'.$this->invoice->id.':short')->firstOrFail();
        $voucher = Voucher::query()->with('lines.account')->findOrFail($short->voucher_id);
        $this->assertSame('customer', $voucher->party_type);
        $this->assertSame((int) $this->customer->id, (int) $voucher->party_id);
        $this->assertSame('1110', (string) $voucher->lines->first(fn ($l) => bccomp((string) $l->debit, '0', 2) > 0)?->account?->code);
    }

    public function test_a_bill_without_cashback_changes_nothing(): void
    {
        $other = $this->aBill($this->customer);
        $out = app(GiftCardService::class)->clawback($other, 'cancel:'.$other->id, '1');

        $this->assertSame('0', $out['taken']);
        $this->assertSame(0, GiftCardMove::query()->where('kind', GiftCardMove::CLAWBACK)->count());
    }
    /** ⓘ নতুন ডাটাবেসে বিল নেই — টেস্টের নিজের একটা পাকা বিল (Mac rt18b) */
    private function aBill(Customer $customer): SalesInvoice
    {
        return SalesInvoice::query()->create(['document_no' => 'CB-'.uniqid(), 'customer_id' => $customer->id,
            'branch_id' => CompanyContext::branchId(), 'trx_date' => now()->toDateString(), 'due_on' => now()->toDateString(),
            'subtotal' => '1000', 'discount' => '0', 'tax' => '0', 'total' => '1000', 'status' => DocumentStatus::CONFIRMED]);
    }
}
