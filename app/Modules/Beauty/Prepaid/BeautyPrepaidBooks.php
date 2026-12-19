<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Prepaid;

use App\Core\Engines\Prepaid\Contracts\PrepaidBooks;
use App\Core\Engines\Prepaid\Holding;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Beauty\Models\Service;
use App\Modules\MasterData\Models\Tax;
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

    public function release(Holding $holding, int $branchId, string $amount, string $memo, ?int $serviceId = null): ?int
    {
        $narration = __('beauty::prepaid.narration_release', ['what' => $memo]);
        $split = $this->walletVat($holding, $serviceId, $amount);
        if ($split !== null) {
            return $this->postSplit($branchId, $narration, $amount, $split, false);
        }

        return $this->post($branchId, $this->liability($holding), StandardChart::SALES, $amount, $narration);
    }

    public function split(Holding $holding, string $amount, ?int $serviceId = null): array
    {
        $split = $this->walletVat($holding, $serviceId, $amount);

        return $split === null
            ? ['net' => bcadd($amount, '0', 4), 'vat' => '0.0000', 'vat_account_id' => null]
            : ['net' => $split['net'], 'vat' => $split['vat'], 'vat_account_id' => $split['account_id']];
    }

    public function unrelease(Holding $holding, int $branchId, string $amount, string $memo, ?int $serviceId = null, ?array $split = null): ?int
    {
        $narration = __('beauty::prepaid.narration_unrelease', ['what' => $holding->label ?? $holding->kind, 'why' => $memo]);
        // ⓘ ব্যবহারের দিনের ভাগ দেওয়া থাকলে ঠিক সেটাই উল্টায় (মাঝে ভ্যাটের হার বদলালেও)
        if ($split !== null) {
            if (bccomp($split['vat'], '0', 4) <= 0) {
                return $this->post($branchId, StandardChart::SALES, $this->liability($holding), $amount, $narration);
            }

            return $this->postSplit($branchId, $narration, $amount, ['net' => $split['net'], 'vat' => $split['vat'],
                'account_id' => $split['vat_account_id'] ?? (int) StandardChart::accountFor(StandardChart::VAT_PAYABLE)->id], true);
        }
        $split = $this->walletVat($holding, $serviceId, $amount);
        if ($split !== null) {
            return $this->postSplit($branchId, $narration, $amount, $split, true);
        }

        return $this->post($branchId, StandardChart::SALES, $this->liability($holding), $amount, $narration);
    }

    /**
     * ⭐ ওয়ালেট থেকে সেবা — অঙ্কটা ভ্যাটসহ; সেবার ভ্যাটের হারে ভ্যাট = অঙ্ক × হার ÷ (১০০ + হার), পয়সায় গোল; নিট = অঙ্ক − ভ্যাট
     *   (পয়সার বাকি নিটের সারিতে)। প্যাকেজ/সদস্যপদে ভ্যাট বিক্রির দিনেই হয়ে গেছে, তাই null —
     *   পুরনো খাতা থেকে আনা প্যাকেজেও (`import_ref`; ভ্যাট পুরনো দোকানে দেওয়া, [[PackageBalanceImporter]])।
     *
     * @return array{net: string, vat: string, account_id: int}|null
     */
    private function walletVat(Holding $holding, ?int $serviceId, string $amount): ?array
    {
        if ($holding->kind !== Holding::WALLET || $serviceId === null) {
            return null;
        }
        $taxId = Service::query()->whereKey($serviceId)->value('vat_rate_id');
        $tax = $taxId !== null ? Tax::query()->find((int) $taxId) : null;
        if ($tax === null || bccomp((string) $tax->rate, '0', 4) <= 0) {
            return null;
        }
        $raw = bcdiv(bcmul($amount, (string) $tax->rate, 8), bcadd('100', (string) $tax->rate, 8), 8);
        $vat = bcadd(bcadd($raw, '0.005', 8), '0', 2);
        $net = bcsub($amount, $vat, 4);

        return ['net' => $net, 'vat' => bcadd($vat, '0', 4),
            'account_id' => $tax->account_id !== null ? (int) $tax->account_id : (int) StandardChart::accountFor(StandardChart::VAT_PAYABLE)->id];
    }

    /** ওয়ালেটের দায় ডেবিট (পুরো অঙ্ক) / ক্রেডিট বিক্রি (নিট) + ভ্যাট; `$back` = উল্টো দিক */
    private function postSplit(int $branchId, string $narration, string $amount, array $split, bool $back): ?int
    {
        if (bccomp($amount, '0', 4) <= 0) {
            return null;
        }
        $side = fn (int $account, string $sum, bool $debit) => ['account_id' => $account,
            'debit' => ($debit !== $back) ? $sum : '0', 'credit' => ($debit !== $back) ? '0' : $sum, 'narration' => $narration];
        $lines = [
            $side((int) StandardChart::accountFor(StandardChart::GIFT_CARD_LIABILITY)->id, $amount, true),
            $side((int) StandardChart::accountFor(StandardChart::SALES)->id, $split['net'], false),
        ];
        if (bccomp($split['vat'], '0', 4) > 0) {
            $lines[] = $side($split['account_id'], $split['vat'], false);
        }

        return (int) $this->vouchers->post($this->vouchers->create([
            'type' => Voucher::JOURNAL, 'trx_date' => Carbon::now()->toDateString(), 'branch_id' => $branchId,
            'narration' => $narration, 'origin' => Voucher::ORIGIN_COUNTER,
        ], $lines))->id;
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
