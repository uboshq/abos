<?php

declare(strict_types=1);

namespace App\Modules\Crm\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Crm\Services\Bookings;

/**
 * ⭐ নিজের সাক্ষাতের বাতিল-চাবির দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — [[TokenDoor]]-এর পেছনে।
 *
 * ⓘ আলাদা ৪০ অক্ষরের বাতিলের চাবি (খাতায় কেবল sha256, [[Bookings::findByCancelToken()]])।
 * ⓘ নিয়ন্ত্রকের নিজের খোঁজ আর guestDoorOpen থাকছে (দুই স্তর)।
 */
final class BookingCancelDoor implements OpensByToken
{
    public function module(): string
    {
        return 'crm';
    }

    public function tokenParameter(): string
    {
        return 'cancel';
    }

    public function shape(): string
    {
        return '/^[A-Za-z0-9]{40}$/';
    }

    public function reason(): string
    {
        return 'নিজের নেওয়া সাক্ষাৎ — দেখা আর শুরুর আগে বাতিল';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $booking = app(Bookings::class)->findByCancelToken($token);

        return $booking === null ? null : new TokenDoorKey((int) $booking->company_id, $booking->branch_id === null ? null : (int) $booking->branch_id, $booking);
    }
}
