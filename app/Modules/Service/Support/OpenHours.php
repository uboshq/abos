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
        $setup = self::setup();
        if ($setup === null || $hours <= 0) {
            return $start->copy()->addHours($hours);
        }
        [$open, $close, $closedDays, $holidays] = $setup;
        $left = $hours * 60;
        $cursor = $start->copy()->second(0);
        for ($guard = 0; $guard < 800; $guard++) {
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

        return $start->copy()->addHours($hours); // ⓘ সব দিন বন্ধ এমন ভুল সেটিংয়ে আগের মতো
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
