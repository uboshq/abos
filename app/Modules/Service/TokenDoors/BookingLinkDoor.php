<?php

declare(strict_types=1);

namespace App\Modules\Service\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Service\Models\Booking;

/**
 * ⭐ গ্রাহকের নিজের মেরামত-অনুরোধের লিংকের দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — `/repair/book/{company}/my/{token}`।
 *
 * ⓘ চাবি ৪০ অক্ষরের এলোমেলো manage_token। ঠিকানার কোম্পানি-কোড না মিললে নিয়ন্ত্রক নিজে 404 দেয় (দুই স্তর)।
 * ⓘ বাতিল অনুরোধের পাতা দেখা যায় (অবস্থা "বাতিল"), বদল-বাতিল [[BookingDesk]] কেবল নতুন অবস্থায় নেয় — আগের মতোই।
 */
final class BookingLinkDoor implements OpensByToken
{
    public function module(): string
    {
        return 'service';
    }

    public function tokenParameter(): string
    {
        return 'token';
    }

    public function shape(): string
    {
        return '/^[A-Za-z0-9]{40}$/';
    }

    public function reason(): string
    {
        return 'গ্রাহকের নিজের মেরামত-অনুরোধ — দেখা, আর দোকান হাত দেওয়ার আগে দিন/বেলা বদল বা বাতিল';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $booking = Booking::query()->withoutGlobalScopes()->where('manage_token', $token)->first();

        return $booking === null ? null
            : new TokenDoorKey((int) $booking->company_id, $booking->branch_id === null ? null : (int) $booking->branch_id, $booking);
    }
}
