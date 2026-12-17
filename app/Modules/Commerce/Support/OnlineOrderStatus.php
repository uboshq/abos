<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Support;

/**
 * অনলাইন অর্ডারের ধাপ (D2, 18 Dec 2026): নেওয়া হয়েছে → তৈরি (নেওয়ার/পাঠানোর জন্য) → হাতে দেওয়া; যেকোনো খোলা ধাপে বাতিল।
 *
 * ⛔ মাল ধরা, চালান আর বিল বিক্রয় আদেশের নিজের পথে — এই ধাপগুলো কেবল দোকানের কাজের খবর।
 */
enum OnlineOrderStatus: string
{
    case PLACED = 'placed';
    case READY = 'ready';
    case HANDED_OVER = 'handed_over';
    case CANCELLED = 'cancelled';

    public function isOpen(): bool
    {
        return $this === self::PLACED || $this === self::READY;
    }
}
