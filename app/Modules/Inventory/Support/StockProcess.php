<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Support;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Branch;

/**
 * ⭐ "পূর্ণ মজুদ পদ্ধতি" (inventory.full_process) — Managio-র ছাঁটা মজুদ মেনু (মালিক, ২০ ডিসেম্বর ২০২৬)।
 *
 * ⓘ বন্ধ থাকলে দোকানের মজুদের কাজ আর ছয় রিপোর্ট; গুদাম, তাকে বসানো, মাল বের করা, লট বসানো, মান যাচাই আর গুদামের রিপোর্টগুলো সরে।
 *   ডিফল্ট: ABOS/আদিতে চালু, Managio-তে বন্ধ।
 * ⛔ তাকে বসানোর পর্দা না থাকলে কেনা মাল কেউ বসাতে পারত না, আর অবিক্রেয় পড়ে থাকত — তাই তখন সরাসরি ক্রয়ের মাল সোজা বিক্রয়যোগ্য
 *   ঘরে নামে ([[placesOnArrival()]], [[\App\Modules\Purchase\Services\PurchaseBillService]])।
 */
final class StockProcess
{
    public const SETTING = 'inventory.full_process';

    public static function full(): bool
    {
        return (bool) app(SettingsService::class)->get(self::SETTING, true);
    }

    /** ⓘ পূর্ণ পদ্ধতি বন্ধ — কেনা মাল বসানোর অপেক্ষা ছাড়াই বিক্রয়যোগ্য */
    public static function placesOnArrival(): bool
    {
        return ! self::full();
    }

    /** ⓘ শাখা-গুদামের সারি (স্থানান্তর, গুদামভিত্তিক মজুদ) — পূর্ণ পদ্ধতিতে, নয়তো একাধিক শাখা থাকলে */
    public static function fullOrManyBranches(): bool
    {
        if (self::full()) {
            return true;
        }

        $companyId = CompanyContext::id();

        return $companyId !== null
            && Branch::query()->where('company_id', $companyId)->where('is_active', true)->count() > 1;
    }
}
