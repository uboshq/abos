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
