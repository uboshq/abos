<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Retention;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Builder;

/**
 * ⭐ বছরের একটা দিন — জন্মদিন আর বিবাহবার্ষিকী মেলানো (abos-64-এর review ৮, CO ১৯ ডিসেম্বর ২০২৬)।
 * ⓘ ২৯ ফেব্রুয়ারির দিন অ-লিপ-বছরে ২৮ ফেব্রুয়ারি ধরা হয় — নইলে চার বছরে তিনবার কেউ শুভেচ্ছা পেতেন না।
 */
final class YearlyDay
{
    public static function where(Builder $query, string $column, CarbonImmutable $day): Builder
    {
        return $query->where(function ($q) use ($column, $day): void {
            $q->where(fn ($w) => $w->whereMonth($column, $day->month)->whereDay($column, $day->day));
            if ($day->month === 2 && $day->day === 28 && ! $day->isLeapYear()) {
                $q->orWhere(fn ($w) => $w->whereMonth($column, 2)->whereDay($column, 29));
            }
        });
    }
}
