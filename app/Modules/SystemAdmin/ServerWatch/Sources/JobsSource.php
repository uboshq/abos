<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch\Sources;

use App\Core\Services\SettingsService;
use App\Models\ServerReading;
use App\Modules\SystemAdmin\ServerWatch\HostSpec;
use App\Modules\SystemAdmin\ServerWatch\JobLedger;
use App\Modules\SystemAdmin\ServerWatch\Reading;
use Cron\CronExpression;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * ⭐ The "scheduled jobs" panel: every job of ABOS's own schedule, when it is due, and what its last run did — read from the
 *    run ledger ([[JobLedger]]), never from the job list alone (owner, 7 Dec 2026).
 *
 * ⓘ Three states, each from a fact:
 *   - the last run failed (exit not 0 or an exception) → red `job_failed`;
 *   - the time it was due passed more than `server.alert.job_late_minutes` ago with no run since → amber `job_missed`.
 *     Amber, not red: a job can carry its own `when()` condition that skipped it on purpose, and the scheduler does not
 *     say so (it fires no event for a filtered job);
 *   - the ledger itself is younger than that due time (just deployed) → grey `ledger_too_new`, never a false "missed".
 * ⓘ Read in the console only — the scheduler's job list exists in console processes (routes/console.php), and the collect
 *   runs there; a web request would see an empty schedule.
 */
final class JobsSource implements AppSource
{
    public function __construct(private readonly SettingsService $settings) {}

    public function read(HostSpec $self): array
    {
        $events = app(Schedule::class)->events();

        if ($events === []) {
            return [Reading::unavailable('job.status', 'no_schedule_here')];
        }

        $now = Carbon::now();
        $late = max(1, (int) $this->settings->get('server.alert.job_late_minutes'));
        $ledgerSince = ServerReading::query()->ofHost($self->code)->where('key', JobLedger::KEY)->min('taken_at');
        $ledgerSince = $ledgerSince === null ? null : Carbon::parse((string) $ledgerSince);
        $out = [];
        $seen = [];

        foreach ($events as $event) {
            $name = JobLedger::nameOf($event);

            if (isset($seen[$name])) {
                continue;
            }

            $seen[$name] = true;
            $out[] = $this->one($self, $event, $name, $now, $late, $ledgerSince);
        }

        return $out;
    }

    private function one(HostSpec $self, Event $event, string $name, Carbon $now, int $late, ?Carbon $ledgerSince): Reading
    {
        $zone = $event->timezone ?? config('app.timezone');
        $zone = is_string($zone) || $zone instanceof \DateTimeZone ? $zone : 'UTC';

        try {
            $cron = new CronExpression($event->expression);
            $due = Carbon::instance($cron->getPreviousRunDate($now->copy()->subMinutes($late)->setTimezone($zone), 0, true));
            $next = Carbon::instance($cron->getNextRunDate($now->copy()->setTimezone($zone)));
        } catch (Throwable) {
            return Reading::unavailable('job.status', 'cron_unreadable', $name, ['cron' => $event->expression]);
        }

        $last = ServerReading::query()->ofHost($self->code)->where('key', JobLedger::KEY)->where('subject', $name)
            ->orderByDesc('taken_at')->orderByDesc('id')->first();
        $ran = $last?->detail ?? [];
        $detail = [
            'cron' => $event->expression,
            'due' => $due->toIso8601String(),
            'next' => $next->toIso8601String(),
            'last_at' => $last?->taken_at->toIso8601String(),
            'last_ms' => is_int($ran['ms'] ?? null) ? $ran['ms'] : null,
            'last_exit' => is_int($ran['exit'] ?? null) ? $ran['exit'] : null,
            'last_error' => is_string($ran['error'] ?? null) ? $ran['error'] : null,
        ];

        if ($last !== null && $last->state === Reading::BAD) {
            return Reading::fact('job.status', Reading::BAD, $detail, $name, null, null, 'job_failed');
        }

        if ($last !== null && $last->taken_at->greaterThanOrEqualTo($due)) {
            return Reading::fact('job.status', Reading::OK, $detail, $name);
        }

        if ($ledgerSince === null || $ledgerSince->greaterThan($due)) {
            return Reading::fact('job.status', Reading::INFO, $detail, $name, null, null, 'ledger_too_new');
        }

        return Reading::fact('job.status', Reading::WARN, $detail, $name, null, null, 'job_missed');
    }
}
