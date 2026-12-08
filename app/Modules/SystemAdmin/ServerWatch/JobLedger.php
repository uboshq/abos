<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch;

use App\Models\ServerReading;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * ⭐ Every scheduled run writes its own line (owner, 7 Dec 2026: "read the log line per run, never whether the job exists").
 *
 * ⓘ Laravel's scheduler keeps no record of what ran; on 7 Dec three Mac jobs had failed in silence for two weeks while the
 *   job list looked fine. So each finished or failed run of ABOS's own schedule becomes one `job.run` row — when, how long,
 *   the exit code. [[JobsSource]] then compares it with when the job was due.
 * ⓘ A fact, not a number (value null): it is kept two days ([[Collector::FACT_DAYS]]) — a job that runs every minute
 *   would otherwise fill a month of rows for nothing.
 * ⛔ Never the error's text: an exception can carry a customer's data in its message; the class name says enough.
 */
final class JobLedger
{
    /** ⛔ Not a snapshot row: written whenever a job ends, so the board's "latest reading time" skips it ([[ServerBoard]]). */
    public const KEY = 'job.run';

    public function __construct(private readonly Hosts $hosts) {}

    public function finished(ScheduledTaskFinished $event): void
    {
        $exit = $event->task->exitCode;
        $this->keep($event->task, $exit === null || $exit === 0 ? Reading::OK : Reading::BAD,
            ['ms' => (int) round($event->runtime * 1000), 'exit' => $exit], $exit === null || $exit === 0 ? null : 'job_failed');
    }

    public function failed(ScheduledTaskFailed $event): void
    {
        $this->keep($event->task, Reading::BAD, ['error' => class_basename($event->exception)], 'job_failed');
    }

    public static function nameOf(Event $task): string
    {
        $description = trim((string) $task->description);

        if ($description !== '') {
            return mb_substr($description, 0, 190);
        }

        $command = (string) $task->command;
        $command = (string) preg_replace("/^.*?artisan'?\\s+/", '', $command);
        $command = (string) preg_replace('/\\s*>.*$/', '', $command);

        return mb_substr(trim($command) !== '' ? trim($command) : 'closure', 0, 190);
    }

    /**
     * @param  array<string, mixed>  $detail
     */
    private function keep(Event $task, string $state, array $detail, ?string $reason): void
    {
        try {
            ServerReading::query()->create([
                'host' => $this->hosts->self()?->code ?? 'this',
                'key' => self::KEY,
                'subject' => self::nameOf($task),
                'value' => null,
                'unit' => null,
                'state' => $state,
                'reason' => $reason,
                'detail' => $detail + ['at' => Carbon::now()->toIso8601String()],
                'taken_at' => Carbon::now(),
            ]);
        } catch (Throwable) {
            /* ⓘ The ledger never breaks the job it describes — a missing row shows as "missed" on the screen anyway */
        }
    }
}
