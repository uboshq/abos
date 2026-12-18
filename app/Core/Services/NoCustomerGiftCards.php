<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\CustomerGiftCards;

/** গিফট কার্ডের মডিউল বন্ধ — কারও কার্ড নেই। */
final class NoCustomerGiftCards implements CustomerGiftCards
{
    public function balanceOf(int $customerId): string
    {
        return '0.0000';
    }
}
