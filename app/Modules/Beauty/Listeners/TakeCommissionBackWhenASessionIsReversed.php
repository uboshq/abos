<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Listeners;

use App\Core\Events\PrepaidUseReversed;
use App\Modules\Beauty\Commission\BeautyCommissionFeed;

/** ⭐ প্যাকেজ/ওয়ালেটের সেশন উল্টানো হলে সেই সেশনের কমিশন উল্টো সারিতে ([[BeautyCommissionFeed::sessionReversed()]]); বুকিং-লাইনের ব্যবহার কেবল */
final class TakeCommissionBackWhenASessionIsReversed
{
    public function __construct(private readonly BeautyCommissionFeed $feed) {}

    public function handle(PrepaidUseReversed $event): void
    {
        $p = $event->payload;
        $type = $p['source_type'] ?? null;
        if (! in_array($type, ['beauty_appointment_line', 'beauty_bill_line'], true) || ! is_numeric($p['source_id'] ?? null)) {
            return;
        }
        // ⓘ উল্টানো আগেই খাতায় — কমিশনের ভুলে কিছু থামে না, খবর লগে
        try {
            // ⭐ প্যাকেজ থেকে দেওয়া পণ্যের একক ([[BeautyCommissionFeed::packageProductReversed()]]) — উল্টানো মূল্যের অনুপাতে
            $type === 'beauty_bill_line'
                ? $this->feed->packageProductReversed((int) $p['source_id'], (int) ($p['reversal_id'] ?? 0), (string) ($p['value'] ?? '0'))
                : $this->feed->sessionReversed((int) $p['source_id'], (int) ($p['reversal_id'] ?? 0));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
