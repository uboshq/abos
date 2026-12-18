<?php

declare(strict_types=1);

namespace App\Core\Engines\Booking\Contracts;

/**
 * ⭐ সেবা শুরুর আগে শেষ পাহারা — "সেবা চলছে"-তে যাওয়ার আগে [[\App\Core\Engines\Booking\BookingFlow]] এটা ডাকে।
 *
 * ⓘ বিউটিতে: বাধ্যতামূলক সম্মতি ফর্ম সই না হলে থামে (Consent ইঞ্জিন দিয়ে, abos-64)। কিছু বাঁধা না থাকলে কোনো বাধা নেই।
 */
interface StartCheck
{
    /** কেন শুরু করা যাবে না — খালি তালিকা = শুরু করা যায়। @return list<string> পর্দায় দেখানোর মতো বাক্য */
    public function blockers(int $bookingId): array;
}
