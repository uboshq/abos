<?php

declare(strict_types=1);

namespace App\Modules\Pos\Services;

use App\Core\Contracts\CustomerGiftCards;
use App\Modules\Pos\Models\GiftCard;

/**
 * ⭐ গ্রাহকের নামের চালু কার্ডের জের — আগাম-ইঞ্জিনের এক-জায়গার হিসাবে ([[CustomerGiftCards]]; কার্ড POS-এই থাকে)।
 */
final class PosCustomerGiftCards implements CustomerGiftCards
{
    public function balanceOf(int $customerId): string
    {
        return bcadd((string) GiftCard::query()
            ->where('customer_id', $customerId)
            ->where('status', GiftCard::ACTIVE)
            ->where(fn ($q) => $q->whereNull('expires_on')->orWhere('expires_on', '>=', now()->toDateString()))
            ->sum('balance'), '0', 4);
    }
}
