<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Prepaid;

use App\Core\Engines\Prepaid\Contracts\PrepaidBooks;
use App\Core\Engines\Prepaid\Holding;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use Illuminate\Support\Carbon;

/**
 * ⭐ বিউটির আগাম-দায়ের খাতা ([[PrepaidBooks]]; IFRS 15 "contract liability") — সার্ভিস-প্যাকেজের একই খাত আর একই ভাউচারের পথ।
 *
 * - প্যাকেজ/সদস্যপদ → আগাম প্যাকেজের দায় ([[StandardChart::SERVICE_PACKAGES]] ২১৫৭); ওয়ালেট → গিফট/স্টোর ক্রেডিটের দায় (২১৫১)।
 * - ব্যবহার/সময়: দায় ডেবিট, বিক্রি ক্রেডিট, আয়ের শাখায়। ফেরানো: উল্টো। মেয়াদ: দায় ডেবিট, অন্যান্য আয় ক্রেডিট, বেচা শাখায়।
 */
final class BeautyPrepaidBooks implements PrepaidBooks
{
    public function __construct(private readonly VoucherService $vouchers) {}

    public function release(Holding $holding, int $branchId, string $amount, string $memo): ?int
    {
        return $this->post($branchId, $this->liability($holding), StandardChart::SALES, $amount,
            __('beauty::prepaid.narration_release', ['what' => $memo]));
    }

    public function unrelease(Holding $holding, int $branchId, string $amount, string $memo): ?int
    {
        return $this->post($branchId, StandardChart::SALES, $this->liability($holding), $amount,
            __('beauty::prepaid.narration_unrelease', ['what' => $holding->label ?? $holding->kind, 'why' => $memo]));
    }

    public function breakage(Holding $holding, string $amount, string $memo): ?int
    {
        return $this->post($holding->soldBranchId, $this->liability($holding), StandardChart::OTHER_INCOME, $amount,
            __('beauty::prepaid.narration_breakage', ['what' => $memo]));
    }

    /**
     * ⭐ বিক্রির দিন — ডেবিট গ্রাহকের পাওনা (মোট, গ্রাহকের নামে) / ক্রেডিট দায় (net) আর ভ্যাট (পরিকল্পনার করের খাত, না থাকলে ২১২০)।
     *   রসিদ আগেই গ্রাহকের অগ্রিমে (ক্রেডিট পাওনা) — এই ডেবিট সেটা মেলায়।
     */
    public function sold(string $kind, int $customerId, int $branchId, array $quote, string $memo): ?int
    {
        if (bccomp($quote['total'], '0', 4) <= 0) {
            return null;
        }
        $narration = __('beauty::prepaid.narration_sold', ['what' => $memo]);
        $lines = [
            ['account_id' => (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id, 'debit' => $quote['total'], 'credit' => '0', 'narration' => $narration],
            ['account_id' => (int) StandardChart::accountFor($this->liabilityOf($kind))->id, 'debit' => '0', 'credit' => $quote['net'], 'narration' => $narration],
        ];
        if (bccomp($quote['vat'], '0', 4) > 0) {
            $lines[] = ['account_id' => $quote['vat_account_id'] ?? (int) StandardChart::accountFor(StandardChart::VAT_PAYABLE)->id,
                'debit' => '0', 'credit' => $quote['vat'], 'narration' => $narration];
        }

        return (int) $this->vouchers->post($this->vouchers->create([
            'type' => Voucher::JOURNAL,
            'trx_date' => Carbon::now()->toDateString(),
            'branch_id' => $branchId,
            'narration' => $narration,
            'origin' => Voucher::ORIGIN_COUNTER,
            'party_type' => 'customer',
            'party_id' => $customerId,
        ], $lines))->id;
    }

    private function liability(Holding $holding): string
    {
        return $this->liabilityOf($holding->kind);
    }

    private function liabilityOf(string $kind): string
    {
        return $kind === Holding::WALLET ? StandardChart::GIFT_CARD_LIABILITY : StandardChart::SERVICE_PACKAGES;
    }

    /** ⓘ ডেবিট `$debitCode` / ক্রেডিট `$creditCode` — সাথে সাথে খাতায়, শাখায় (সার্ভিস-প্যাকেজের ছাঁচ)। শূন্য হলে ভাউচার নয়। */
    private function post(int $branchId, string $debitCode, string $creditCode, string $amount, string $narration): ?int
    {
        if (bccomp($amount, '0', 4) <= 0) {
            return null;
        }

        return (int) $this->vouchers->post($this->vouchers->create([
            'type' => Voucher::JOURNAL,
            'trx_date' => Carbon::now()->toDateString(),
            'branch_id' => $branchId,
            'narration' => $narration,
            'origin' => Voucher::ORIGIN_COUNTER,
        ], $this->vouchers->twoLineEntry(type: Voucher::JOURNAL,
            fromAccountId: (int) StandardChart::accountFor($creditCode)->id,
            toAccountId: (int) StandardChart::accountFor($debitCode)->id, amount: $amount)))->id;
    }
}
