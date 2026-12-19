<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\CounterGiftCards;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/** ⓘ Pos বন্ধ — গিফট কার্ড নেই; ভাঙাতে চাইলে মানা, বাকিগুলোতে করার কিছু নেই ([[CounterGiftCards]]). */
final class NoCounterGiftCards implements CounterGiftCards
{
    public function counterBalance(string $code, string $pin): array
    {
        return ['ok' => false, 'message' => __('pos::gift.not_found')];
    }

    public function assertCanRedeem(string $code, string $amount, ?Model $customer, ?string $pin = null): void
    {
        throw ValidationException::withMessages(['gift_card' => __('pos::gift.not_found')]);
    }

    public function redeem(string $code, string $amount, Model $customer, Model $invoice): void
    {
        throw ValidationException::withMessages(['gift_card' => __('pos::gift.not_found')]);
    }

    public function clawback(Model $invoice, string $ref, string $fraction): void {}

    public function cashback(Model $customer, string $amount, Model $invoice, string $why = 'cashback'): void {}

    public function shortfall(string $ref): string
    {
        return '0';
    }

    public function cardProductId(): ?int
    {
        return null;
    }

    public function isCardProduct(int $productId): bool
    {
        return false;
    }

    public function assertCardLines(array $lines): void {}

    public function receiptCards(int $invoiceId): array
    {
        return [];
    }
}
