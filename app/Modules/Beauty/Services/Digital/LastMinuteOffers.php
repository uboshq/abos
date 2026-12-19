<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Core\Services\SettingsService;
use App\Core\Support\Money;
use App\Modules\Beauty\Models\Appointment;
use App\Modules\Beauty\Models\BranchProfile;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Beauty plan row 74 - fill an empty hour: a time still free within `beauty.last_minute_hours` from now is offered online at
 * `beauty.last_minute_percent` off (company settings; 0 = off, the default). Only online bookings; only the start decides.
 *
 * - the times page tags those starts; the price is the one Core pricing engine's, lowered here once, at the hold
 * - the booking's lines carry the lower price (checkout bills the line price, the deposit sums the lines), and the booking
 *   keeps the percent (bw_appointments.last_minute_percent) - set once, so the same hold asked again never lowers it twice
 *
 * Plan row 51 - the branch's regular off-peak hours (bw_branch_profiles.off_peak: weekdays, from-to in the branch's own
 * time, a percent) go the same way. When a start is both last-minute and off-peak the bigger percent is given, never the
 * two added; the booking keeps which one (bw_appointments.offer_kind) beside its percent.
 */
final class LastMinuteOffers
{
    public const MAX_PERCENT = '90';

    public const MAX_HOURS = 72;

    public const LAST_MINUTE = 'last_minute';

    public const OFF_PEAK = 'off_peak';

    /** off-peak rules a branch may keep */
    public const MAX_RULES = 6;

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

    /** the price less the percent (the last-minute percent when none is given), half-up to the paisa */
    public function lower(string $price, ?string $percent = null): string
    {
        return Money::round(bcdiv(bcmul($price, bcsub('100', $percent ?? $this->percent(), 4), 6), '100', 6), 2);
    }

    /**
     * Plan row 51 - the branch's off-peak rules, cleaned: days 0..6 (0 = Sunday, as the branch's opening hours), HH:MM
     * from < to, a percent above 0 and at most MAX_PERCENT. A rule that is not whole is left out, never half-read.
     *
     * @return list<array{days: list<int>, from: string, to: string, percent: string}>
     */
    public static function rules(BranchProfile $profile): array
    {
        $raw = json_decode((string) ($profile->getRawOriginal('off_peak') ?? ''), true);
        $out = [];

        foreach (array_slice(is_array($raw) ? array_values($raw) : [], 0, self::MAX_RULES) as $r) {
            $days = is_array($r['days'] ?? null) ? array_values(array_unique(array_filter(array_map('intval', $r['days']), fn (int $d) => $d >= 0 && $d <= 6))) : [];
            $from = (string) ($r['from'] ?? '');
            $to = (string) ($r['to'] ?? '');
            $p = (string) ($r['percent'] ?? '');
            if ($days === [] || preg_match('/^\d{2}:\d{2}$/', $from) !== 1 || preg_match('/^\d{2}:\d{2}$/', $to) !== 1 || $to <= $from
                || ! is_numeric($p) || bccomp($p, '0', 2) <= 0) {
                continue;
            }
            sort($days);
            $out[] = ['days' => $days, 'from' => $from, 'to' => $to, 'percent' => bccomp($p, self::MAX_PERCENT, 2) > 0 ? self::MAX_PERCENT : bcadd($p, '0', 2)];
        }

        return $out;
    }

    /** the biggest off-peak percent covering this start in the branch's own time, '0' when none */
    public function offPeakPercent(BranchProfile $profile, CarbonImmutable $startsAt): string
    {
        $local = $startsAt->setTimezone($profile->timezone ?: 'Asia/Dhaka');
        $hm = $local->format('H:i');
        $best = '0';

        foreach (self::rules($profile) as $r) {
            if (in_array($local->dayOfWeek, $r['days'], true) && $hm >= $r['from'] && $hm < $r['to'] && bccomp($r['percent'], $best, 2) > 0) {
                $best = $r['percent'];
            }
        }

        return $best;
    }

    /**
     * The online offer for this start: the bigger of last-minute and off-peak (equal = last-minute), or null when neither.
     *
     * @return array{percent: string, kind: string}|null
     */
    public function best(?BranchProfile $profile, CarbonImmutable $startsAt, ?CarbonImmutable $now = null): ?array
    {
        $last = $this->covers($startsAt, $now) ? $this->percent() : '0';
        $off = $profile !== null ? $this->offPeakPercent($profile, $startsAt) : '0';

        if (bccomp($last, '0', 2) <= 0 && bccomp($off, '0', 2) <= 0) {
            return null;
        }

        return bccomp($off, $last, 2) > 0 ? ['percent' => $off, 'kind' => self::OFF_PEAK] : ['percent' => $last, 'kind' => self::LAST_MINUTE];
    }

    /** Lower the held booking's lines once, if its start has an offer; returns the percent given or null */
    public function apply(Appointment $appointment): ?string
    {
        $startsAt = CarbonImmutable::parse((string) $appointment->getRawOriginal('starts_at'), 'UTC');
        $offer = $appointment->last_minute_percent === null
            ? $this->best(BranchProfile::query()->where('branch_id', $appointment->branch_id)->first(), $startsAt)
            : null;
        if ($offer === null) {
            return null;
        }
        $percent = $offer['percent'];

        DB::transaction(function () use ($appointment, $percent, $offer): void {
            $fresh = Appointment::query()->whereKey($appointment->id)->lockForUpdate()->first();
            if ($fresh === null || $fresh->last_minute_percent !== null) {
                return;
            }
            $lines = DB::table('bw_appointment_lines')->where('company_id', $appointment->company_id)->where('appointment_id', $appointment->id)->get(['id', 'price']);
            foreach ($lines as $l) {
                DB::table('bw_appointment_lines')->where('company_id', $appointment->company_id)->where('id', $l->id)
                    ->update(['price' => $this->lower((string) $l->price, $percent), 'updated_at' => now()]);
            }
            $fresh->forceFill(['last_minute_percent' => $percent, 'offer_kind' => $offer['kind']])->save();
        });
        $appointment->refresh();

        return $appointment->last_minute_percent !== null ? (string) $appointment->last_minute_percent : null;
    }
}
