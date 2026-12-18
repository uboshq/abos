<?php

declare(strict_types=1);

namespace App\Modules\Crm\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Crm\Services\Events;

/**
 * ⭐ নিজের নাম-লেখানোর বাতিল-চাবির দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — [[TokenDoor]]-এর পেছনে।
 *
 * ⓘ আলাদা ৪০ অক্ষরের বাতিলের চাবি (খাতায় কেবল sha256, [[Events::findByCancelToken()]])।
 * ⓘ নিয়ন্ত্রকের নিজের খোঁজ আর guestDoorOpen থাকছে (দুই স্তর)।
 */
final class EventCancelDoor implements OpensByToken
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
        return 'নিজের ইভেন্টের নাম লেখানো — দেখা আর শুরুর আগে বাতিল';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $reg = app(Events::class)->findByCancelToken($token);

        return $reg === null ? null : new TokenDoorKey((int) $reg->company_id, null, $reg);
    }
}
