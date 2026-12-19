<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Support;

use App\Core\Services\SettingsService;

/**
 * ⭐ "পূর্ণ ক্রয় পদ্ধতি" (purchase.full_process) — Managio-র ছাঁটা ক্রয় মেনু (মালিক, ২০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ বন্ধ থাকলে দোকানের তিন কাজ (কাউন্টার ক্রয়, ক্রয় বিল, ক্রয় ফেরত) আর চার রিপোর্ট; চালু করলে সব ফেরে। ডিফল্ট: ABOS/আদিতে
 *   চালু, Managio-তে বন্ধ। নিজের সারিগুলো `needs_setting`-এ (দরজাও ৪০৪), তালিকার ছাঁকনি-সারি আর অতিথি সারি এখান দিয়ে `shown_when`-এ।
 */
final class PurchaseProcess
{
    public const SETTING = 'purchase.full_process';

    public static function full(): bool
    {
        return (bool) app(SettingsService::class)->get(self::SETTING, true);
    }
}
