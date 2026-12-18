<?php

declare(strict_types=1);

namespace App\Modules\Crm\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Crm\Models\Event;

/**
 * ⭐ ইভেন্টের খোলা পাতার দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — [[TokenDoor]]-এর পেছনে।
 *
 * ⓘ চাবি ৪০ অক্ষরের টোকেন; নাম লেখানো বন্ধ বা শেষ ইভেন্ট কেবল দেখা যায় (আগের মতোই)।
 * ⓘ নিয়ন্ত্রকের নিজের খোঁজ আর guestDoorOpen থাকছে (দুই স্তর)।
 */
final class EventLinkDoor implements OpensByToken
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
        return '/^[A-Za-z0-9]{40}$/';
    }

    public function reason(): string
    {
        return 'ইভেন্টের পাতা — কেবল শিরোনাম, সময়, খালি আসন দেখা আর নাম লেখানো';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $event = Event::query()->withoutGlobalScopes()->where('token', $token)->first();

        return $event === null ? null : new TokenDoorKey((int) $event->company_id, $event->branch_id === null ? null : (int) $event->branch_id, $event);
    }
}
