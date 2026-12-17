<?php

declare(strict_types=1);

namespace App\Modules\Service\Support;

use App\Core\Services\SettingsService;
use Illuminate\Support\Carbon;

/**
 * ⭐ সার্ভিসের ফাঁক ৯১ (১৯ ডিসেম্বর ২০২৬) — দোকানের খোলা ঘণ্টার ঘড়ি (Zoho/SAP FSM "business hours"):
 *   সময়সীমা গোনা হয় কেবল খোলার সময়ে — রাত, সাপ্তাহিক বন্ধ আর ছুটির দিন বাদ।
 * ⓘ সেটিং: `service.hours.open` / `service.hours.close` ("10:00" / "20:00"), `service.hours.closed_days` ("fri" বা "fri,sat"),
 *   `service.hours.holidays` (একটা করে YYYY-MM-DD, কমা বা নতুন লাইনে)। খোলা/বন্ধের সময় না দিলে ঘড়ি আগের মতো ২৪ ঘণ্টা।
 */
final class OpenHours
{
    private const DAYS = ['sun', 'mon', 'tue', 'wed', 'thu', 'fri', 'sat'];

    /** ⓘ শুরুর সময় থেকে `$hours` খোলা ঘণ্টা পরে কখন */
    public static function add(Carbon $start, int $hours): Carbon
    {
        return self::addMinutes($start, $hours * 60);
    }

    /** ⓘ শুরুর সময় থেকে `$minutes` খোলা মিনিট পরে কখন */
    public static function addMinutes(Carbon $start, int $minutes): Carbon
    {
        $setup = self::setup();
        if ($setup === null || $minutes <= 0) {
            return $start->copy()->addMinutes(max(0, $minutes));
        }
        [$open, $close, $closedDays, $holidays] = $setup;
        $left = $minutes;
        $cursor = $start->copy()->second(0);
        for ($guard = 0; $guard < 20000; $guard++) { // ⓘ রিভিউ: দিনে ২ ঘণ্টা খোলা আর বড় চুক্তি-ঘণ্টাতেও লুপ ফুরোয় না
            $dayOpen = $cursor->copy()->setTimeFromTimeString($open);
            $dayClose = $cursor->copy()->setTimeFromTimeString($close);
            if (in_array(self::DAYS[$cursor->dayOfWeek], $closedDays, true) || in_array($cursor->toDateString(), $holidays, true) || $cursor->gte($dayClose)) {
                $cursor = $cursor->copy()->addDay()->setTimeFromTimeString($open);

                continue;
            }
            if ($cursor->lt($dayOpen)) {
                $cursor = $dayOpen;
            }
            $room = (int) $cursor->diffInMinutes($dayClose);
            if ($left <= $room) {
                return $cursor->copy()->addMinutes($left);
            }
            $left -= $room;
            $cursor = $cursor->copy()->addDay()->setTimeFromTimeString($open);
        }

        return $start->copy()->addMinutes($minutes); // ⓘ সব দিন বন্ধ এমন ভুল সেটিংয়ে আগের মতো
    }

    /** ⓘ রিভিউ (abos-64): দুই সময়ের মাঝে কত খোলা সেকেন্ড — আটকে থাকার রাত SLA-র ঘড়ি সরায় না; সেটিং না থাকলে দেয়ালের ঘড়ি */
    public static function secondsBetween(Carbon $from, Carbon $to): int
    {
        if ($to->lte($from)) {
            return 0;
        }
        $setup = self::setup();
        if ($setup === null) {
            return (int) $from->diffInSeconds($to);
        }
        [$open, $close, $closedDays, $holidays] = $setup;
        $sum = 0;
        $day = $from->copy()->startOfDay();
        for ($guard = 0; $guard < 20000 && $day->lt($to); $guard++, $day = $day->copy()->addDay()) {
            if (in_array(self::DAYS[$day->dayOfWeek], $closedDays, true) || in_array($day->toDateString(), $holidays, true)) {
                continue;
            }
            $a = $day->copy()->setTimeFromTimeString($open)->max($from);
            $b = $day->copy()->setTimeFromTimeString($close)->min($to);
            if ($b->gt($a)) {
                $sum += (int) $a->diffInSeconds($b);
            }
        }

        return $sum;
    }

    /**
     * ⭐ ফাঁক ১৪৫ — একটা দিনের খোলা থেকে বন্ধ (নেওয়ার সময়-স্লটের জন্য); বন্ধের দিন বা ছুটিতে null।
     *   ⓘ ঘণ্টা বসানো না থাকলে ১০:০০–২০:০০ (স্লট তো রাত তিনটায় দেওয়া যায় না)।
     *
     * @return array{0: Carbon, 1: Carbon}|null
     */
    public static function window(Carbon $day): ?array
    {
        $setup = self::setup() ?? ['10:00', '20:00', [], []];
        [$open, $close, $closedDays, $holidays] = $setup;
        if (in_array(self::DAYS[$day->dayOfWeek], $closedDays, true) || in_array($day->toDateString(), $holidays, true)) {
            return null;
        }

        return [$day->copy()->setTimeFromTimeString($open), $day->copy()->setTimeFromTimeString($close)];
    }

    /** @return array{0: string, 1: string, 2: list<string>, 3: list<string>}|null */
    private static function setup(): ?array
    {
        $settings = app(SettingsService::class);
        $open = trim((string) $settings->get('service.hours.open', ''));
        $close = trim((string) $settings->get('service.hours.close', ''));
        if (preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $open) !== 1 || preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $close) !== 1 || $open >= $close) {
            return null;
        }
        $closedDays = array_values(array_intersect(self::DAYS, array_map(fn (string $d): string => strtolower(substr(trim($d), 0, 3)),
            explode(',', (string) $settings->get('service.hours.closed_days', '')))));
        if (count($closedDays) >= 7) {
            return null;
        }
        $holidays = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', (string) $settings->get('service.hours.holidays', '')) ?: []),
            fn (string $d): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1));

        return [$open, $close, $closedDays, $holidays];
    }
}
