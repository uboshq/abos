<?php

declare(strict_types=1);

namespace App\Modules\Crm\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Crm\Services\CalendarFeeds;

/**
 * ⭐ "আমার দিন"-এর iCal লিংকের দরজা (১৯ ডিসেম্বর ২০২৬, CO-র কাজ "খ") — [[TokenDoor]]-এর পেছনে।
 *
 * ⓘ চাবি ৪৮ অক্ষর (খাতায় কেবল sha256, [[CalendarFeeds::find()]]); মানুষ বন্ধ বা অনুমতি না থাকলে নিয়ন্ত্রক 404 দেয়।
 * ⓘ নিয়ন্ত্রকের নিজের খোঁজ আর guestDoorOpen থাকছে (দুই স্তর)।
 */
final class CalendarFeedDoor implements OpensByToken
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
        return 'কর্মীর নিজের দিনের ক্যালেন্ডার (iCal) — ক্যালেন্ডার অ্যাপ নিজে পড়ে; কেবল তাঁর নিজের কাজ';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $feed = app(CalendarFeeds::class)->find($token);

        return $feed === null ? null : new TokenDoorKey((int) $feed->company_id, null, $feed);
    }
}
