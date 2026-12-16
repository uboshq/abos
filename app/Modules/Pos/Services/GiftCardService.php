<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Core\Support\CompanyContext;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Customer\Models\Customer;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Models\GiftCardMove;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গিফট কার্ড আর স্টোর ক্রেডিট (মালিক, ১৮ ডিসেম্বর ২০২৬: Retail মেনুর "শীঘ্রই" শেষ করো)।
 *
 * ── খাতা (IFRS 15 — আগে নেওয়া টাকা আয় নয়, দায়) ─────────────────────
 *   গিফট কার্ড বেচা:   ডেবিট টাকার খাত (নগদ/ব্যাংক)     / ক্রেডিট ২১৫১ দায়
 *   স্টোর ক্রেডিট দেওয়া: ডেবিট ক্রেতার পাওনা (তার অগ্রিম কমে) / ক্রেডিট ২১৫১ দায়
 *   কার্ডে কেনা (পরের ধাপ, কাউন্টারে): ডেবিট ২১৫১ / ক্রেডিট ক্রেতার পাওনা — তখনই বিক্রি।
 * ⛔ স্টোর ক্রেডিট কেবল ক্রেতার নিজের জমা থেকে (খাতায় তার অগ্রিম/ফেরতের পাওনা যতটুকু) — হাওয়া থেকে টাকা নয়।
 * ⛔ ব্যালান্স বদলায় কেবল এখানে, কার্ডের সারিতে তালা দিয়ে; প্রতিবার একটা নড়াচড়ার সারি।
 */
final class GiftCardService
{
    public function __construct(private readonly VoucherService $vouchers) {}

    /** গিফট কার্ড বেচা — ক্রেতা টাকা দিলেন, কার্ড পেলেন */
    public function sell(string $amount, int $moneyAccountId, ?Customer $customer, ?string $expiresOn, ?string $note): GiftCard
    {
        $amount = $this->amount($amount);
        $liability = StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY);

        return DB::transaction(function () use ($amount, $moneyAccountId, $customer, $expiresOn, $note, $liability): GiftCard {
            $card = $this->open(GiftCard::GIFT, $amount, $customer, $expiresOn, $note);

            $voucher = $this->vouchers->post($this->vouchers->create([
                'type' => Voucher::RECEIPT,
                'trx_date' => now()->toDateString(),
                'branch_id' => $card->branch_id,
                'instrument' => 'cash',
                'narration' => __('pos::gift.narration_sell', ['code' => $card->code]),
                'origin' => Voucher::ORIGIN_COUNTER,
            ], $this->vouchers->twoLineEntry(
                type: Voucher::RECEIPT,
                fromAccountId: (int) $liability->id,
                toAccountId: $moneyAccountId,
                amount: $amount,
            )));

            $this->move($card, GiftCardMove::ISSUE, $amount, (int) $voucher->id, null, $note);
            $card->auditAction('gift_card_sold', __('pos::gift.audit', ['code' => $card->code, 'amount' => $amount]));

            return $card;
        });
    }

    /** স্টোর ক্রেডিট — নামের ক্রেতার নিজের জমা (অগ্রিম/ফেরতের পাওনা) কার্ডে তুলে দেওয়া */
    public function credit(Customer $customer, string $amount, ?string $expiresOn, string $note): GiftCard
    {
        $amount = $this->amount($amount);
        $liability = StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY);
        $receivable = StandardChart::accountFor(StandardChart::RECEIVABLE);

        return DB::transaction(function () use ($customer, $amount, $expiresOn, $note, $liability, $receivable): GiftCard {
            // ⛔ ক্রেতার জমা (খাতায় ঋণাত্মক পাওনা) যতটুকু, তার বেশি নয় — একই লেনদেনে আবার পড়ে
            $owed = bcsub('0', Customer::query()->whereKey($customer->id)->lockForUpdate()->firstOrFail()->outstanding(), 4);
            if (bccomp($amount, $owed, 4) > 0) {
                throw ValidationException::withMessages(['amount' => __('pos::gift.credit_over', ['have' => bccomp($owed, '0', 4) > 0 ? $owed : '0'])]);
            }

            $card = $this->open(GiftCard::CREDIT, $amount, $customer, $expiresOn, $note);

            $voucher = $this->vouchers->post($this->vouchers->create([
                'type' => Voucher::JOURNAL,
                'trx_date' => now()->toDateString(),
                'branch_id' => $card->branch_id,
                'party_type' => 'customer',
                'party_id' => $customer->id,
                'narration' => __('pos::gift.narration_credit', ['code' => $card->code]),
                'origin' => Voucher::ORIGIN_COUNTER,
            ], $this->vouchers->twoLineEntry(
                type: Voucher::JOURNAL,
                fromAccountId: (int) $liability->id,
                toAccountId: (int) $receivable->id,
                amount: $amount,
            )));

            $this->move($card, GiftCardMove::ISSUE, $amount, (int) $voucher->id, null, $note);
            $card->auditAction('store_credit_given', __('pos::gift.audit', ['code' => $card->code, 'amount' => $amount]));

            return $card;
        });
    }

    /**
     * ⭐ ক্যাশব্যাক — কেনার পরে ক্রেতার নামে স্টোর ক্রেডিট (Retail, ১৮ ডিসেম্বর ২০২৬; অফার সই হয়ে চালু, [[CounterOffers::earnOn()]])।
     * ⓘ [[credit()]]-এর মতো কার্ড, কিন্তু উৎস ছাড়ের খরচ: ডেবিট ৫৩০০ / ক্রেডিট ২১৫১ — ক্রেতার নিজের জমা কাটে না।
     * ⓘ মেয়াদ সেটিং `promotion.cashback_days` (ফাঁকা/০ = মেয়াদ নেই)।
     */
    public function cashback(Customer $customer, string $amount, \App\Modules\Sales\Models\SalesInvoice $invoice, string $why = 'cashback'): GiftCard
    {
        $amount = $this->amount($amount);
        $liability = StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY);
        $expense = StandardChart::accountFor(StandardChart::DISCOUNT_GIVEN);
        $days = (int) app(\App\Core\Services\SettingsService::class)->get('promotion.cashback_days', 90);

        return DB::transaction(function () use ($customer, $amount, $invoice, $liability, $expense, $days, $why): GiftCard {
            // ⓘ রেফারেলের পুরস্কারও একই পথে — যিনি নিয়ে এলেন তাঁর নামে ([[CounterOffers::earnOn()]])
            $note = __($why === 'referral' ? 'pos::gift.referral_note' : 'pos::gift.cashback_note', ['no' => $invoice->document_no]);
            $card = $this->open(GiftCard::CREDIT, $amount, $customer, $days > 0 ? now()->addDays($days)->toDateString() : null, $note);
            $voucher = $this->vouchers->post($this->vouchers->create([
                'type' => Voucher::JOURNAL,
                'trx_date' => now()->toDateString(),
                'branch_id' => $card->branch_id,
                'narration' => __('pos::gift.narration_cashback', ['code' => $card->code, 'no' => $invoice->document_no]),
                'origin' => Voucher::ORIGIN_COUNTER,
            ], $this->vouchers->twoLineEntry(
                type: Voucher::JOURNAL,
                fromAccountId: (int) $liability->id,
                toAccountId: (int) $expense->id,
                amount: $amount,
            )));
            $this->move($card, GiftCardMove::ISSUE, $amount, (int) $voucher->id, (int) $invoice->id, $note);
            $card->auditAction('cashback_given', __('pos::gift.audit', ['code' => $card->code, 'amount' => $amount]));

            return $card;
        });
    }

    /**
     * ⭐ কাউন্টারে কার্ডে কেনা — যাচাই কেবল পড়ে, বিলের খসড়া বসার আগে (কিছু লেখে না)।
     * ⛔ মেয়াদ শেষ, বন্ধ, ব্যালান্সের বেশি, বা স্টোর ক্রেডিট অন্য ক্রেতার — চলে না।
     */
    public function assertCanRedeem(string $code, string $amount, ?Customer $customer): void
    {
        $this->usable($this->find($code), $this->amountFor('gift_card.amount', $amount), $customer);
    }

    /**
     * ⭐ বিল পাকা হওয়ার লেনদেনের ভেতরে — কার্ডে তালা, ব্যালান্স কমানো, নড়াচড়া, আর খাতা:
     *   ডেবিট ২১৫১ দায় / ক্রেডিট ক্রেতার পাওনা (বিলের একটা অংশ শোধ; বদলের টাকার একই পথ)।
     */
    public function redeem(string $code, string $amount, Customer $customer, \App\Modules\Sales\Models\SalesInvoice $invoice): GiftCard
    {
        $amount = $this->amountFor('gift_card.amount', $amount);
        $card = GiftCard::query()->whereKey($this->find($code)->id)->lockForUpdate()->firstOrFail();
        $this->usable($card, $amount, $customer);

        $voucher = $this->vouchers->post($this->vouchers->create([
            'type' => Voucher::JOURNAL,
            'trx_date' => $invoice->trx_date?->toDateString() ?? now()->toDateString(),
            'branch_id' => $invoice->branch_id,
            'party_type' => 'customer',
            'party_id' => $customer->id,
            'narration' => __('pos::gift.narration_redeem', ['code' => $card->code, 'bill' => $invoice->document_no]),
            'origin' => Voucher::ORIGIN_COUNTER,
        ], $this->vouchers->twoLineEntry(
            type: Voucher::JOURNAL,
            fromAccountId: (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id,
            toAccountId: (int) StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY)->id,
            amount: $amount,
        )));

        $card->balance = bcsub((string) $card->balance, $amount, 4);
        if (bccomp((string) $card->balance, '0', 4) === 0) {
            $card->status = GiftCard::USED;
        }
        $card->save();

        $this->move($card, GiftCardMove::REDEEM, $amount, (int) $voucher->id, (int) $invoice->id, null);
        $card->auditAction('gift_card_spent', __('pos::gift.audit', ['code' => $card->code, 'amount' => $amount]));

        return $card;
    }

    private function find(string $code): GiftCard
    {
        $card = GiftCard::query()->where('code', trim($code))->first();
        if ($card === null) {
            throw ValidationException::withMessages(['gift_card.code' => __('pos::gift.not_found')]);
        }

        return $card;
    }

    private function usable(GiftCard $card, string $amount, ?Customer $customer): void
    {
        $fail = fn (string $key, array $r = []) => throw ValidationException::withMessages(['gift_card.code' => __('pos::gift.'.$key, $r)]);

        if ($card->status !== GiftCard::ACTIVE) {
            $fail('spent');
        }
        if ($card->isExpired()) {
            $fail('expired_cant');
        }
        if ($card->kind === GiftCard::CREDIT && (int) $card->customer_id !== (int) $customer?->id) {
            $fail('not_theirs');
        }
        if (bccomp($amount, (string) $card->balance, 4) > 0) {
            $fail('over_balance', ['balance' => \App\Core\Support\Money::format((string) $card->balance, 2)]);
        }
    }

    private function amountFor(string $field, string $amount): string
    {
        $amount = trim($amount);
        if (preg_match('/^\d{1,12}(\.\d{1,2})?$/', $amount) !== 1 || bccomp($amount, '0', 4) <= 0) {
            throw ValidationException::withMessages([$field => __('pos::gift.amount_bad')]);
        }

        return bcadd($amount, '0', 4);
    }

    private function open(string $kind, string $amount, ?Customer $customer, ?string $expiresOn, ?string $note): GiftCard
    {
        return GiftCard::query()->create([
            'company_id' => CompanyContext::id(),
            'branch_id' => CompanyContext::branchId(),
            'kind' => $kind,
            'code' => $this->newCode(),
            'customer_id' => $customer?->id,
            'amount' => $amount,
            'balance' => $amount,
            'status' => GiftCard::ACTIVE,
            'expires_on' => $expiresOn,
            'note' => $note,
            'created_by' => auth()->id(),
        ]);
    }

    private function move(GiftCard $card, string $kind, string $amount, ?int $voucherId, ?int $invoiceId, ?string $note): void
    {
        GiftCardMove::query()->create([
            'company_id' => $card->company_id,
            'gift_card_id' => $card->id,
            'kind' => $kind,
            'amount' => $amount,
            'balance_after' => $card->balance,
            'voucher_id' => $voucherId,
            'invoice_id' => $invoiceId,
            'note' => $note,
            'created_by' => auth()->id(),
        ]);
    }

    /** ১৬ অঙ্কের নম্বর, চার চার করে — অনুমান করা যায় না, কোম্পানিতে একটাই */
    private function newCode(): string
    {
        do {
            $code = implode('-', array_map(fn () => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT), range(1, 4)));
        } while (GiftCard::query()->where('code', $code)->exists());

        return $code;
    }

    private function amount(string $amount): string
    {
        $amount = trim($amount);
        if (preg_match('/^\d{1,12}(\.\d{1,2})?$/', $amount) !== 1 || bccomp($amount, '0', 4) <= 0) {
            throw ValidationException::withMessages(['amount' => __('pos::gift.amount_bad')]);
        }

        return bcadd($amount, '0', 4);
    }
}
