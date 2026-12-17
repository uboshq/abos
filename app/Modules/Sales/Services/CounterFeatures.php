<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Services\BranchSettings;
use App\Core\Support\CompanyContext;
use App\Modules\Pos\Services\PackEngine;

/**
 * কাউন্টারের কোন বাড়তি সুবিধা এই শাখায়/কাউন্টারে চালু (মালিক, ১৮ ডিসেম্বর ২০২৬ — অ্যাপোলোর ছবি)।
 *
 * ⭐ মালিক: *"যেটি ওষুধের লাগবে না এগুলো কন্ট্রোল প্যানেলে বসায় রাখো … যেগুলো ফার্মেসির দোকানে লাগালে
 *   ফার্মেসির দোকানে চালু হবে, নয়তো বোতামগুলো হাইড থাকবে।"*
 *
 * ⓘ দুই দল:
 *   - `ALL` — সব দোকানের (স্টকে নেই, কোম্পানির বিল, কাউন্টারে পাঠান, হাতের বিল, ভাগে বিল) —
 *     কন্ট্রোল প্যানেলে শাখা ধরে চালু/বন্ধ, ডিফল্টে চালু।
 *   - `PHARMACY` — ওষুধের দোকানের (ডাক্তার/প্রেসক্রিপশন, জেনেরিক, ব্যাচ-মেয়াদ পাহারা, পুরনো/নতুন MRP,
 *     পাতা/খুচরা, আবার কেনার SMS) — ⛔ কেবল কাউন্টারে "ফার্মেসি" ধরন চালু থাকলে
 *     ([[PackEngine::enabledKinds()]]: কোম্পানি › শাখা › কাউন্টার), তার ওপর নিজের সুইচ।
 *     ধরন বন্ধ থাকলে বোতামগুলো পর্দাতেই আসে না।
 *
 * ⛔ এক কাউন্টার — আলাদা ফার্মেসি কাউন্টার নয় (মালিক রাজি, ১৮ ডিসেম্বর)।
 */
final class CounterFeatures
{
    public const ALL = ['oos', 'company_bill', 'to_counter', 'manual_bill', 'category_split'];

    public const PHARMACY = ['doctor', 'generic', 'batch_guard', 'mrp_change', 'loose', 'refill'];

    public const PHARMACY_KIND = 'pharmacy';

    public function __construct(
        private readonly BranchSettings $settings,
        private readonly PackEngine $packs,
    ) {}

    public static function key(string $feature): string
    {
        return 'sales.pos.feat.'.$feature;
    }

    /**
     * @return array<string, bool>
     */
    public function for(?int $branchId, ?int $tillId = null): array
    {
        $out = [];

        foreach (self::ALL as $feature) {
            $out[$feature] = (bool) $this->settings->get(self::key($feature), $branchId);
        }

        $pharmacy = $this->isPharmacy($branchId, $tillId);

        foreach (self::PHARMACY as $feature) {
            $out[$feature] = $pharmacy && (bool) $this->settings->get(self::key($feature), $branchId);
        }

        return $out;
    }

    public function on(string $feature, ?int $branchId, ?int $tillId = null): bool
    {
        return $this->for($branchId, $tillId)[$feature] ?? false;
    }

    public function isPharmacy(?int $branchId, ?int $tillId = null): bool
    {
        return $this->packs->enabledKinds(CompanyContext::id(), $branchId, $tillId)
            ->contains(fn ($kind): bool => $kind->key === self::PHARMACY_KIND || $kind->group_key === self::PHARMACY_KIND);
    }
}
