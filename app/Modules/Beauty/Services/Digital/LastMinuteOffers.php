<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Core\Services\SettingsService;
use App\Core\Support\Money;
use App\Modules\Beauty\Models\Appointment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Beauty plan row 74 - fill an empty hour: a time still free within `beauty.last_minute_hours` from now is offered online at
 * `beauty.last_minute_percent` off (company settings; 0 = off, the default). Only online bookings; only the start decides.
 *
 * - the times page tags those starts; the price is the one Core pricing engine's, lowered here once, at the hold
 * - the booking's lines carry the lower price (checkout bills the line price, the deposit sums the lines), and the booking
 *   keeps the percent (bw_appointments.last_minute_percent) - set once, so the same hold asked again never lowers it twice
 */
final class LastMinuteOffers
{
    public const MAX_PERCENT = '90';

    public const MAX_HOURS = 72;

    public function __construct(private readonly SettingsService $settings) {}

    /** the percent off, '0' when off; clamped to 0..MAX_PERCENT */
    public function percent(): string
    {
        $p = (string) $this->settings->get('beauty.last_minute_percent', '0');
        if (! is_numeric($p) || bccomp($p, '0', 2) <= 0) {
            return '0';
        }

        return bccomp($p, self::MAX_PERCENT, 2) > 0 ? self::MAX_PERCENT : bcadd($p, '0', 2);
    }

    /** the last start the offer covers, or null when off */
    public function until(?CarbonImmutable $now = null): ?CarbonImmutable
    {
        if ($this->percent() === '0') {
            return null;
        }
        $hours = max(1, min(self::MAX_HOURS, (int) $this->settings->get('beauty.last_minute_hours', 3)));

        return ($now ?? CarbonImmutable::now())->addHours($hours);
    }

    public function covers(CarbonImmutable $startsAt, ?CarbonImmutable $now = null): bool
    {
        $until = $this->until($now);

        return $until !== null && $startsAt->greaterThan($now ?? CarbonImmutable::now()) && $startsAt->lessThanOrEqualTo($until);
    }

    public function lower(string $price): string
    {
        return Money::round(bcdiv(bcmul($price, bcsub('100', $this->percent(), 4), 6), '100', 6), 2);
    }

    /** Lower the held booking's lines once, if its start is covered; returns the percent given or null */
    public function apply(Appointment $appointment): ?string
    {
        $startsAt = CarbonImmutable::parse((string) $appointment->getRawOriginal('starts_at'), 'UTC');
        if ($appointment->last_minute_percent !== null || ! $this->covers($startsAt)) {
            return null;
        }
        $percent = $this->percent();

        DB::transaction(function () use ($appointment, $percent): void {
            $fresh = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->first();
            if ($fresh === null || $fresh->last_minute_percent !== null) {
                return;
            }
            $lines = DB::table('bw_appointment_lines')->where('company_id', $appointment->company_id)->where('appointment_id', $appointment->id)->get(['id', 'price']);
            foreach ($lines as $l) {
                DB::table('bw_appointment_lines')->where('company_id', $appointment->company_id)->where('id', $l->id)
                    ->update(['price' => $this->lower((string) $l->price), 'updated_at' => now()]);
            }
            $fresh->forceFill(['last_minute_percent' => $percent])->save();
        });
        $appointment->refresh();

        return $appointment->last_minute_percent !== null ? (string) $appointment->last_minute_percent : null;
    }
}
