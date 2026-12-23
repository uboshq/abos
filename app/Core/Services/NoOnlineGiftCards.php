<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\OnlineGiftCards;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/** ⓘ খুচরা বিক্রি (Pos) নেই — কার্ড নেই; কমার্স `isAvailable()` দেখে আগেই থামে */
final class NoOnlineGiftCards implements OnlineGiftCards
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function balanceOf(string $code): ?string
    {
        return null;
    }

    public function assertPin(string $code, ?string $pin): void {}

    public function redeemForOrder(string $code, string $amount, Model $customer, int $branchId, string $orderNo, string $ref): array
    {
        throw new LogicException('No gift cards: the retail module is not installed.');
    }

    public function restoreForOrder(int $spentMoveId, Model $customer, int $branchId, string $ref): int
    {
        throw new LogicException('No gift cards: the retail module is not installed.');
    }

    public function cashback(Model $customer, string $amount, Model $invoice, string $why = 'cashback'): int
    {
        throw new LogicException('No gift cards: the retail module is not installed.');
    }

    public function cardFacts(int $cardId): ?array
    {
        return null;
    }
}
