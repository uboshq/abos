<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Support;

use App\Core\Services\SettingsService;

/**
 * ⭐ ক্রয়ের চার ভাগ — দোকান, ডিপো, রেস্টুরেন্ট, ফ্যাক্টরি (মালিক, ২২ ডিসেম্বর ২০২৬)। মডিউল একটাই; কোম্পানির ব্যবসার ধরন ভাগে টিক দেয়
 * ([[BusinessKindSetup]]), আর এক কোম্পানিতে একাধিক ভাগ একসাথে চলে। ⓘ ডিপো ভাগ = আগের "পূর্ণ ক্রয় পদ্ধতি" ([[PurchaseProcess]])।
 * ⓘ সুইচ কেবল মেনুর সারি দেখায়-লুকায়; ভিতরের কাজ সবসময় চালু (ইঞ্জিন সবসময় চালু, মালিকের "সব ক")।
 */
final class PurchaseParts
{
    public const PARTS = ['shop', 'depot', 'restaurant', 'factory'];

    public static function on(string $part): bool
    {
        $key = $part === 'depot' ? PurchaseProcess::SETTING : 'purchase.part_'.$part;

        return (bool) app(SettingsService::class)->get($key, true);
    }
}
