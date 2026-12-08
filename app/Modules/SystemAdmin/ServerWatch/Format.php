<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch;

/**
 * ⓘ How a server figure reads on the screen — bytes in GB/TB, seconds in days and hours, a rate with its unit.
 *   Only for showing: every sum and every line (85 %, 90 %) is judged on the raw number ([[Thresholds]]).
 */
final class Format
{
    private const UNITS = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];

    public static function bytes(?float $bytes, int $decimals = 1): string
    {
        if ($bytes === null) {
            return '—';
        }

        $i = 0;

        while (abs($bytes) >= 1024 && $i < count(self::UNITS) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return number_format($bytes, $i === 0 ? 0 : $decimals).' '.self::UNITS[$i];
    }

    public static function duration(?float $seconds): string
    {
        if ($seconds === null) {
            return '—';
        }

        $s = (int) $seconds;
        $days = intdiv($s, 86400);
        $hours = intdiv($s % 86400, 3600);
        $minutes = intdiv($s % 3600, 60);

        if ($days > 0) {
            return __('system_admin::server.days_hours', ['d' => $days, 'h' => $hours]);
        }

        return $hours > 0 ? __('system_admin::server.hours_minutes', ['h' => $hours, 'm' => $minutes]) : __('system_admin::server.minutes', ['m' => $minutes]);
    }

    /**
     * @param  array<string, mixed>|null  $item  a board item (`value`, `unit`)
     */
    public static function item(?array $item, int $decimals = 1): string
    {
        $value = $item['value'] ?? null;

        if (! is_numeric($value)) {
            return '—';
        }

        $unit = (string) ($item['unit'] ?? '');

        return match ($unit) {
            'B' => self::bytes(Measure::of($value)),
            's' => self::duration(Measure::of($value)),
            '%' => number_format(Measure::of($value), $decimals).'%',
            /* ⓘ "1.50" → "1.5", "2.00" → "2" — only the decimals are trimmed, never "100" → "1" */
            '' => $decimals > 0 ? rtrim(rtrim(number_format(Measure::of($value), $decimals), '0'), '.') : number_format(Measure::of($value)),
            default => number_format(Measure::of($value), $decimals).' '.$unit,
        };
    }

    public static function percent(?float $part, ?float $whole): ?float
    {
        return $part === null || $whole === null || $whole <= 0 ? null : round(100 * $part / $whole, 1);
    }
}
