<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

/**
 * ⭐ প্রস্তাবের কাগজে "কোন মডিউল খোলা থাকবে" — যাচাইয়ে বাছা প্যাকেজ থেকে (মালিক, ২২ ডিসেম্বর ২০২৬, সিদ্ধান্ত ৬ ক)।
 * ⓘ ভিত সবসময়: কাউন্টার, মজুদ, ক্রয়, হিসাব; বাকিগুলো প্যাকেজের টিক ধরে। যন্ত্র (প্রিন্টার) মডিউল নয় — আলাদা সারিতে।
 */
final class ProposalModules
{
    private const BASE = ['counter', 'inventory', 'purchase', 'accounts'];

    private const BY_PACKAGE = [
        'multi_branch' => ['branches'],
        'retail_wholesale' => ['wholesale'],
        'exchange' => ['exchange'],
        'old_data' => ['old_data'],
        'online_shop' => ['online_shop'],
    ];

    private const DEVICES = ['barcode_printer', 'receipt_printer'];

    /** @param  list<string>|array<int, string>  $package
     * @return array{modules: list<string>, devices: list<string>} লেখার চাবি — `crm::onboarding.mod_*`, `crm::shop_visit.pkg_*` */
    public static function for(array $package): array
    {
        $modules = self::BASE;
        foreach ($package as $p) {
            array_push($modules, ...(self::BY_PACKAGE[$p] ?? []));
        }

        return [
            'modules' => array_values(array_unique($modules)),
            'devices' => array_values(array_intersect(self::DEVICES, $package)),
        ];
    }
}
