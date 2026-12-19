<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Support;

use App\Modules\Beauty\Models\BranchProfile;
use Carbon\CarbonImmutable;

/**
 * ⭐ শাখার ঘড়ি — শাখার নিজের সময়-অঞ্চলে "আজ" আর একটা দিনের শেষ মুহূর্ত (Tab2-এর review ৪, CO ১৯ ডিসেম্বর ২০২৬)।
 * ⓘ অঞ্চল [[BranchProfile]]-এর `timezone` (বুকিংয়ের ঘড়ির একই উৎস), না থাকলে Asia/Dhaka। সার্ভারের অঞ্চল যা-ই হোক,
 *   সদস্যপদের তারিখ শাখার ক্যালেন্ডারের দিন।
 */
final class BranchClock
{
    public const FALLBACK = 'Asia/Dhaka';

    public static function zone(int|string|null $branchId): string
    {
        $tz = $branchId === null ? null : BranchProfile::query()->where('branch_id', (int) $branchId)->value('timezone');

        return is_string($tz) && $tz !== '' && in_array($tz, timezone_identifiers_list(), true) ? $tz : self::FALLBACK;
    }

    /** শাখায় আজকের তারিখ — দিনের শুরু, অ্যাপের অঞ্চলে একই Y-m-d (তারিখের ঘরের সাথে তুলনার জন্য) */
    public static function today(int|string|null $branchId, ?CarbonImmutable $now = null): CarbonImmutable
    {
        $local = ($now ?? CarbonImmutable::now())->setTimezone(self::zone($branchId))->toDateString();

        return CarbonImmutable::parse($local, config('app.timezone'));
    }

    /** শাখার ক্যালেন্ডারে এই দিনের শেষ মুহূর্ত, অ্যাপের অঞ্চলে (লিংকের মেয়াদ রাখার জন্য) */
    public static function endOf(int|string|null $branchId, CarbonImmutable $day): CarbonImmutable
    {
        return CarbonImmutable::parse($day->toDateString().' 23:59:59', self::zone($branchId))->setTimezone(config('app.timezone'));
    }

    /** অ্যাপের অঞ্চলের একটা মুহূর্ত শাখার ক্যালেন্ডারে কোন দিন (Y-m-d) */
    public static function dateOf(int|string|null $branchId, CarbonImmutable $moment): string
    {
        return $moment->setTimezone(self::zone($branchId))->toDateString();
    }
}
