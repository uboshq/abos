<?php

declare(strict_types=1);

namespace App\Modules\Crm\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Crm\Services\QuoteLinks;

/**
 * ⭐ কোটেশনের উত্তর-লিংকের দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — [[TokenDoor]]-এর পেছনে।
 *
 * ⓘ চাবি ৪৮ অক্ষর (খাতায় কেবল hash, [[QuoteLinks::find()]]); বাতিল করা লিংক মরা। মেয়াদ-পেরোনো বা উত্তর-দেওয়া লিংক কেবল দেখা যায় (আগের মতোই)।
 * ⓘ নিয়ন্ত্রকের নিজের খোঁজ আর guestDoorOpen থাকছে (দুই স্তর)।
 */
final class QuoteLinkDoor implements OpensByToken
{
    public function module(): string
    {
        return 'crm';
    }

    public function tokenParameter(): string
    {
        return 'token';
    }

    public function shape(): string
    {
        return '/^[A-Za-z0-9]{48}$/';
    }

    public function reason(): string
    {
        return 'গ্রাহকের কোটেশনের পাতা — কেবল সেই কোটেশন দেখা, একবার হ্যাঁ/না আর নাম, পাতা খোলা থাকার সময়';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $link = app(QuoteLinks::class)->find($token);

        return $link === null || $link->revoked_at !== null ? null : new TokenDoorKey((int) $link->company_id, $link->branch_id === null ? null : (int) $link->branch_id, $link);
    }
}
