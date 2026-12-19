<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Services;

use App\Core\Contracts\OnlineMoneyBooks;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ অনলাইনে নেওয়া টাকার রসিদ আর ফেরত — হিসাবের দিক ([[OnlineMoneyBooks]])।
 * ⓘ আগে কমার্স নিজে [[VoucherService]], [[StandardChart]] আর [[MoneyAccountRule]] ডাকত; এখন সেই একই পথ এখানে, একই নিয়মে।
 */
final class AccountsOnlineMoneyBooks implements OnlineMoneyBooks
{
    public function __construct(private readonly VoucherService $vouchers) {}

    public function isAvailable(): bool
    {
        return true;
    }

    public function assertMoneyAccount(int $accountId): void
    {
        app(MoneyAccountRule::class)->assert($accountId, false, 'payment_method_id');
    }

    public function cashAccountId(): ?int
    {
        $id = Account::query()->postable()->where('is_group', false)->where('is_active', true)
            ->whereIn('parent_id', Account::query()->where('code', StandardChart::CASH_IN_HAND)->select('id'))
            ->orderBy('code')->value('id');

        return $id === null ? null : (int) $id;
    }

    public function receipt(array $head, int $moneyAccountId, string $amount, string $narration): Model
    {
        $receivable = (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id;

        return $this->vouchers->post($this->vouchers->create(
            ['type' => Voucher::RECEIPT, 'origin' => Voucher::ORIGIN_COUNTER, 'narration' => $narration] + $head,
            $this->vouchers->twoLineEntry(Voucher::RECEIPT, $receivable, $moneyAccountId, $amount, $narration),
        ));
    }

    public function payment(array $head, int $moneyAccountId, string $amount, string $narration): Model
    {
        $receivable = (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id;

        return $this->vouchers->post($this->vouchers->create(
            ['type' => Voucher::PAYMENT, 'origin' => Voucher::ORIGIN_COUNTER, 'narration' => $narration] + $head,
            $this->vouchers->twoLineEntry(Voucher::PAYMENT, $moneyAccountId, $receivable, $amount, $narration),
        ));
    }

    public function receiptMoneyLine(int $voucherId): ?array
    {
        $receipt = Voucher::query()->with('lines')->find($voucherId);

        if ($receipt === null) {
            return null;
        }

        $receivable = (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id;
        $money = (int) $receipt->lines->first(fn ($line) => (int) $line->account_id !== $receivable && bccomp((string) $line->debit, '0', 4) > 0)?->account_id;

        return $money === 0 ? null : ['account_id' => $money, 'branch_id' => (int) $receipt->branch_id, 'instrument' => $receipt->instrument];
    }
}
