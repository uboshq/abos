<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Core\Contracts\OnlineGiftCards;
use App\Modules\Customer\Models\Customer;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Models\GiftCardMove;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ অনলাইন অর্ডারের গিফট কার্ড — Pos-এর দিক ([[OnlineGiftCards]]); কাজ সব কাউন্টারের একই [[GiftCardService]]-এ।
 */
final class PosOnlineGiftCards implements OnlineGiftCards
{
    public function __construct(private readonly GiftCardService $cards) {}

    public function isAvailable(): bool
    {
        return true;
    }

    public function balanceOf(string $code): ?string
    {
        $balance = GiftCard::query()->where('code', trim($code))->value('balance');

        return $balance === null ? null : (string) $balance;
    }

    public function assertPin(string $code, ?string $pin): void
    {
        $this->cards->assertPin($code, $pin);
    }

    public function redeemForOrder(string $code, string $amount, Model $customer, int $branchId, string $orderNo, string $ref): array
    {
        assert($customer instanceof Customer);
        $move = $this->cards->redeemForOrder($code, $amount, $customer, $branchId, $orderNo, $ref);

        return ['move_id' => (int) $move->id, 'card_id' => (int) $move->gift_card_id, 'amount' => (string) $move->amount];
    }

    public function restoreForOrder(int $spentMoveId, Model $customer, int $branchId, string $ref): int
    {
        assert($customer instanceof Customer);

        return (int) $this->cards->restoreForOrder(GiftCardMove::query()->findOrFail($spentMoveId), $customer, $branchId, $ref)->id;
    }

    public function cashback(Model $customer, string $amount, Model $invoice, string $why = 'cashback'): int
    {
        assert($customer instanceof Customer && $invoice instanceof SalesInvoice);

        return (int) $this->cards->cashback($customer, $amount, $invoice, $why)->id;
    }

    public function cardFacts(int $cardId): ?array
    {
        $card = GiftCard::query()->find($cardId, ['id', 'code', 'kind']);

        return $card === null ? null : ['code' => (string) $card->code, 'kind' => (string) $card->kind];
    }
}
