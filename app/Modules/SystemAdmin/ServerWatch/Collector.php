<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch;

use App\Models\ServerReading;
use App\Modules\SystemAdmin\ServerWatch\Drivers\Drivers;
use App\Modules\SystemAdmin\ServerWatch\Sources\AppSource;
use App\Modules\SystemAdmin\ServerWatch\Sources\BackupSource;
use App\Modules\SystemAdmin\ServerWatch\Sources\CertificateSource;
use App\Modules\SystemAdmin\ServerWatch\Sources\DatabaseSource;
use App\Modules\SystemAdmin\ServerWatch\Sources\JobsSource;
use App\Modules\SystemAdmin\ServerWatch\Sources\LoginSource;
use App\Modules\SystemAdmin\ServerWatch\Sources\ReleaseSource;
use App\Modules\SystemAdmin\ServerWatch\Sources\ServicesSource;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * ⭐ One run of the server watch (`abos:server-collect`, every five minutes): each host through its own driver, the app's own
 * sources on the `self` host, counters turned into rates, everything kept with one shared time.
 *
 * ⛔ Read-only towards every server. The only writes are its own rows (`srv_readings`) and their trimming.
 * ⓘ A source that throws becomes one unavailable row (`source_failed`) — one broken reader never blanks the whole screen.
 */
final class Collector
{
    /** Facts (rows without a number) are only "now"; two days is enough to see the last runs. */
    public const FACT_DAYS = 2;

    /** Numbers feed the 30-day charts and the disk-full estimate. */
    public const NUMBER_DAYS = 31;

    /** @var list<class-string<AppSource>> */
    public const SOURCES = [DatabaseSource::class, BackupSource::class, CertificateSource::class, LoginSource::class, ReleaseSource::class, JobsSource::class, ServicesSource::class];

    public function __construct(
        private readonly Hosts $hosts,
        private readonly Drivers $drivers,
    ) {}

    /**
     * @return array<string, int>  rows kept per host code
     */
    public function run(?Carbon $at = null): array
    {
        $at ??= Carbon::now();
        $kept = [];

        foreach ($this->hosts->all() as $host) {
            try {
                $readings = $this->drivers->for($host)->read($host);
            } catch (Throwable $e) {
                $readings = [Reading::unavailable('cpu.percent', 'driver_failed', '', ['error' => mb_substr($e->getMessage(), 0, 160)])];
            }

            if ($host->self) {
                foreach (self::SOURCES as $class) {
                    try {
                        array_push($readings, ...app($class)->read($host));
                    } catch (Throwable $e) {
                        $readings[] = Reading::unavailable('source.'.class_basename($class), 'source_failed', '', ['error' => mb_substr($e->getMessage(), 0, 160)]);
                    }
                }
            }

            $readings = [...$readings, ...$this->rates($host, $readings, $at)];
            $kept[$host->code] = $this->keep($host, $readings, $at);
        }

        $this->trim($at);

        return $kept;
    }

    /**
     * ⓘ A counter (bytes in, sectors read, slow queries so far) against its own value of the run before → a rate per second
     *   × the reading's factor. A counter that went down (reboot, server restart) gives no rate this once, and says so.
     *
     * @param  list<Reading>  $readings
     * @return list<Reading>
     */
    private function rates(HostSpec $host, array $readings, Carbon $at): array
    {
        $out = [];

        foreach ($readings as $reading) {
            $rateOf = $reading->detail['rate_of'] ?? null;

            if (! is_string($rateOf) || $reading->value === null) {
                continue;
            }

            $previous = ServerReading::query()->ofHost($host->code)->where('key', $reading->key)->where('subject', $reading->subject)
                ->where('taken_at', '<', $at)->whereNotNull('value')->orderByDesc('taken_at')->first();

            if ($previous === null) {
                $out[] = Reading::unavailable($rateOf, 'first_run', $reading->subject);

                continue;
            }

            $seconds = $previous->taken_at->diffInSeconds($at);
            $delta = $reading->value - Measure::of($previous->number());

            if ($seconds <= 0 || $delta < 0) {
                $out[] = Reading::unavailable($rateOf, 'counter_reset', $reading->subject);

                continue;
            }

            $detail = array_intersect_key($reading->detail, ['scope' => true]) + ['over_seconds' => (int) $seconds];
            $out[] = Reading::measured($rateOf, round($delta / $seconds * Measure::of(($reading->detail['factor'] ?? 1)), 4),
                is_string($reading->detail['rate_unit'] ?? null) ? $reading->detail['rate_unit'] : null, $reading->subject, $detail);
        }

        return $out;
    }

    /**
     * @param  list<Reading>  $readings
     */
    private function keep(HostSpec $host, array $readings, Carbon $at): int
    {
        DB::transaction(function () use ($host, $readings, $at) {
            foreach ($readings as $reading) {
                ServerReading::query()->create([
                    'host' => $host->code,
                    'key' => $reading->key,
                    'subject' => mb_substr($reading->subject, 0, 190),
                    'value' => $reading->value,
                    'unit' => $reading->unit,
                    'state' => $reading->state,
                    'reason' => $reading->reason,
                    'detail' => $reading->detail === [] ? null : $reading->detail,
                    'taken_at' => $at,
                ]);
            }
        });

        return count($readings);
    }

    private function trim(Carbon $at): void
    {
        ServerReading::query()->where('taken_at', '<', $at->copy()->subDays(self::NUMBER_DAYS))->delete();
        // ⓘ The last run of each scheduled job stays, however old — a weekly job's failure must not vanish after two days
        $lastRuns = ServerReading::query()->where('key', JobLedger::KEY)->groupBy('host', 'subject')->selectRaw('MAX(id) as id')->pluck('id')->all();
        ServerReading::query()->whereNull('value')->where('taken_at', '<', $at->copy()->subDays(self::FACT_DAYS))
            ->when($lastRuns !== [], fn ($q) => $q->whereNotIn('id', $lastRuns))->delete();
    }
}
