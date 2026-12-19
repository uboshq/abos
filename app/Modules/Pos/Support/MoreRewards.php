<?php

declare(strict_types=1);

namespace App\Modules\Pos\Support;

use App\Core\Services\SettingsService;

/**
 * ⭐ "আরও পুরস্কার পদ্ধতি" (pos.more_rewards) — Managio-র ছাঁটা পুরস্কারের ভাগ (মালিক, ২০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ বন্ধ থাকলে ভাগে পাঁচটা: অফার, কুপন, ক্রেতার পয়েন্ট, গিফট কার্ড, অফার ও ছাড়ের রিপোর্ট। চালু করলে স্ট্যাম্প কার্ড, ক্যাশব্যাক,
 *   রেফারেল, জন্মদিন, হ্যাপি আওয়ার, সদস্যপদ, বিশেষ ছাড়, উপহারসহ ক্রয়… ফেরে। ডিফল্ট: ABOS/আদিতে চালু, Managio-তে বন্ধ।
 *   ⓘ নিজের সারি `needs_setting`-এ (দরজাও ৪০৪); প্রমোশনের অতিথি সারি এখান দিয়ে `shown_when`-এ।
 */
final class MoreRewards
{
    public const SETTING = 'pos.more_rewards';

    public static function on(): bool
    {
        return (bool) app(SettingsService::class)->get(self::SETTING, true);
    }

    /** ⓘ ছাঁটা ভাগের নিজের সারি (গিফট কার্ড, অফারের রিপোর্ট) — কেবল তখন, যাতে ABOS-এর মেনু আগের মতোই থাকে */
    public static function off(): bool
    {
        return ! self::on();
    }
}
