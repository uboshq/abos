<?php

declare(strict_types=1);

namespace App\Core\Engines\Report;

use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সময়ের ভাগ — দিন, সপ্তাহ, মাস, বছর (মালিক, ২ ডিসেম্বর ২০২৬: "প্রোডাক্ট ওয়াইজ ডে ওয়াইজ, মান্থ ওয়াইজ, ইয়ার ওয়াইজ …
 * কাস্টমার ওয়াইজ … সামারি")।
 *
 * ⓘ এক জায়গায় দুইটা কথা, যাতে সারি আর কলাম কখনো আলাদা না হয়:
 *   [[sql()]]   একটা তারিখ কোন ভাগে পড়ে — SQL-এর চাবি (`2026-11-05`, `2026-W45`, `2026-11`, `2026`)
 *   [[list()]]  পরিসরের প্রতিটা ভাগ, ক্রমে, ফাঁকা ভাগসহ — একই চাবি, দেখানোর নাম, আর ভাগের নিজের শুরু-শেষ (উৎসে নামার জন্য)
 * ⛔ সপ্তাহ ISO-র (সোমবার শুরু, `%x-W%v`) — ক্রয় বিশ্লেষণের একই নিয়ম ([[PurchaseAnalysisReports]])।
 * ⓘ প্রথম আর শেষ ভাগ পরিসরে কাটা: ৫–২০ নভেম্বরের "মাস" মানে ৫–২০ নভেম্বর, পুরো মাস নয় — উৎসে নামলেও তাই।
 */
final class PeriodBuckets
{
    public const DAY = 'day';

    public const WEEK = 'week';

    public const MONTH = 'month';

    public const YEAR = 'year';

    public const ALL = [self::DAY, self::WEEK, self::MONTH, self::YEAR];

    /**
     * ⛔ ছকে সর্বোচ্চ কতটা কলাম — এর বেশি হলে পাতা পড়া যায় না, আর কোয়েরিও ভারী (প্রতিটা ভাগ একটা `SUM(CASE …)`)।
     * ⓘ দুই মাসের দিন (৬২) ধরে; বেশি হলে বার্তা: সপ্তাহ বা মাস বাছুন।
     */
    public const MAX_COLUMNS = 62;

    /** ছাঁকনির মান থেকে ভাগ — অচেনা হলে মাস */
    public static function of(mixed $period): string
    {
        return in_array($period, self::ALL, true) ? $period : self::MONTH;
    }

    /** একটা তারিখের কলাম (`d.trx_date`) কোন ভাগে — SQL */
    public static function sql(string $period, string $dateColumn): string
    {
        return match (self::of($period)) {
            self::DAY => "DATE_FORMAT({$dateColumn}, '%Y-%m-%d')",
            self::WEEK => "DATE_FORMAT({$dateColumn}, '%x-W%v')",
            self::YEAR => "DATE_FORMAT({$dateColumn}, '%Y')",
            default => "DATE_FORMAT({$dateColumn}, '%Y-%m')",
        };
    }

    /**
     * পরিসরের প্রতিটা ভাগ, ক্রমে।
     *
     * @return list<array{key: string, label: string, hint: string, from: string, to: string}>
     */
    public static function list(string $period, string $from, string $to, int $max = self::MAX_COLUMNS): array
    {
        $period = self::of($period);
        $start = Carbon::parse($from)->startOfDay();
        $end = Carbon::parse($to)->startOfDay();
        $out = [];
        $cursor = $start->copy();

        while ($cursor->lte($end)) {
            [$bucketStart, $bucketEnd] = match ($period) {
                self::DAY => [$cursor->copy(), $cursor->copy()],
                self::WEEK => [$cursor->copy()->startOfWeek(Carbon::MONDAY), $cursor->copy()->endOfWeek(Carbon::SUNDAY)],
                self::YEAR => [$cursor->copy()->startOfYear(), $cursor->copy()->endOfYear()],
                default => [$cursor->copy()->startOfMonth(), $cursor->copy()->endOfMonth()],
            };

            $a = $bucketStart->max($start);
            $b = $bucketEnd->startOfDay()->min($end);

            $out[] = [
                'key' => self::keyOf($period, $cursor),
                'label' => self::labelOf($period, $cursor),
                'hint' => self::hintOf($period, $a, $b),
                'from' => $a->toDateString(),
                'to' => $b->toDateString(),
            ];

            if (count($out) > $max) {
                throw ValidationException::withMessages(['period' => __('core.report.too_many_periods', ['max' => $max])]);
            }

            $cursor = $b->copy()->addDay();
        }

        return $out;
    }

    /** কলামের ঘরের নাম — চাবির অক্ষর SQL-এর ছদ্মনামে চলে এমন (`p_2026_11_05`, `p_2026_W45`) */
    public static function column(string $key): string
    {
        return 'p_'.preg_replace('/[^0-9A-Za-z]/', '_', $key);
    }

    private static function keyOf(string $period, Carbon $day): string
    {
        return match ($period) {
            self::DAY => $day->format('Y-m-d'),
            self::WEEK => $day->format('o').'-W'.$day->format('W'),
            self::YEAR => $day->format('Y'),
            default => $day->format('Y-m'),
        };
    }

    /** ⓘ সংখ্যা ইংরেজিতে (মালিক, ১৬ নভেম্বর ২০২৬), মাসের নাম ভাষার */
    private static function labelOf(string $period, Carbon $day): string
    {
        return match ($period) {
            self::DAY => $day->format('d-m').' '.__('core.report.weekday_'.$day->dayOfWeek),
            self::WEEK => __('core.report.week_short', ['n' => $day->format('W')]),
            self::YEAR => $day->format('Y'),
            default => __('core.report.month_'.$day->format('n')).' '.$day->format('Y'),
        };
    }

    private static function hintOf(string $period, Carbon $a, Carbon $b): string
    {
        return match ($period) {
            self::DAY => __('core.report.weekday_'.$a->dayOfWeek),
            self::WEEK => $a->format('d-m').' – '.$b->format('d-m'),
            default => $a->format('d-m-Y').' – '.$b->format('d-m-Y'),
        };
    }
}
