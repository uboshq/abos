<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\OnlineMoneyBooks;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** ⓘ হিসাব মডিউল নেই — খাতা নেই; কমার্স `isAvailable()` দেখে আগেই থামে, তাই বাকিগুলো ডাকা ভুল */
final class NoOnlineMoneyBooks implements OnlineMoneyBooks
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function assertMoneyAccount(int $accountId): void
    {
        throw new LogicException('No books: the accounts module is not installed.');
    }

    public function cashAccountId(): ?int
    {
        return null;
    }

    public function receipt(array $head, int $moneyAccountId, string $amount, string $narration): Model
    {
        throw new LogicException('No books: the accounts module is not installed.');
    }

    public function payment(array $head, int $moneyAccountId, string $amount, string $narration): Model
    {
        throw new LogicException('No books: the accounts module is not installed.');
    }

    public function receiptMoneyLine(int $voucherId): ?array
    {
        return null;
    }
}
