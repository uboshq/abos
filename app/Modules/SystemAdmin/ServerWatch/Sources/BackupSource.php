<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch\Sources;

use App\Core\Services\BackupService;
use App\Modules\SystemAdmin\ServerWatch\Measure;
use App\Core\Services\SettingsService;
use App\Models\Company;
use App\Modules\SystemAdmin\ServerWatch\HostSpec;
use App\Modules\SystemAdmin\ServerWatch\Reading;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * ⭐ Backups — read from what each run **wrote**, never from whether a job exists (owner via abos-20, 7 Dec 2026).
 *
 * ── ⛔ Why the line per run, not the job ─────────────────────────────────────────────
 * On 7 Dec the Mac's launchd still listed every backup job, and three of them had failed since 23 Nov / 2 Dec in silence; the
 * Google Drive copy had failed since 26 Nov (Drive full); the restore drill had never passed. A "job is there" check is green
 * on all of that. So every row here is a run's own words: the dump file itself, the line it wrote to the log, the status line,
 * the receipt the offsite puller leaves on this server.
 *
 * What it reads:
 * - this server's own dumps (`BackupService::all()`, the folder the cron script and `abos:backup` both write) — last 7 days;
 * - `storage/logs/backup.log`, the line per run, and since when it has been failing;
 * - the offsite receipt `storage/app/backup-offsite.json` (the office Mac writes it after a good pull) — missing is red;
 * - each status/log file the settings row `server.backup_status_files` names (the Mac's pull status, Drive copy, restore
 *   drill…) — a file this server cannot reach is said so, red when it is an offsite copy or the drill;
 * - the restore drill: ABOS's own `test_restore` results, and any drill status file; none at all is red;
 * - whether the backup script that runs (`server.backup_script_path`) is the one in the repo.
 */
final class BackupSource implements AppSource
{
    /** How much of a log tail is read — enough for weeks of one-line-per-run logs. */
    private const TAIL_BYTES = 262_144;

    public function __construct(
        private readonly BackupService $backups,
        private readonly SettingsService $settings,
    ) {}

    public function read(HostSpec $self): array
    {
        return [
            ...$this->dumps(),
            $this->runLog(),
            $this->offsiteReceipt(),
            ...$this->statusFiles(),
            $this->restoreDrill(),
            $this->scriptMatch(),
        ];
    }

    /**
     * @return list<Reading>
     */
    private function dumps(): array
    {
        $late = (int) $this->settings->get('server.alert.backup_late_hours');
        $files = $this->backups->all();
        $since = Carbon::now()->subDays(7)->getTimestamp();
        $out = [];

        foreach ($files as $file) {
            $at = (int) (@filemtime($file) ?: 0);

            if ($at >= $since) {
                $out[] = Reading::measured('backup.dump', Measure::of((@filesize($file) ?: 0)), 'B', basename($file),
                    ['at' => Carbon::createFromTimestamp($at, config('app.timezone'))->toIso8601String()]);
            }
        }

        $newest = $files === [] ? null : $files[array_key_last($files)];

        if ($newest === null) {
            $out[] = Reading::fact('backup.last', Reading::BAD, ['dir' => $this->backups->mirrorPath() === null ? 'local' : 'local+mirror'], '', null, null, 'no_dump_found');

            return $out;
        }

        $at = Carbon::createFromTimestamp((int) (@filemtime($newest) ?: 0), config('app.timezone'));
        $hours = round($at->diffInMinutes(Carbon::now()) / 60, 1);
        $out[] = Reading::fact('backup.last', $hours <= $late ? Reading::OK : Reading::BAD,
            ['file' => basename($newest), 'at' => $at->toIso8601String(), 'bytes' => (int) (@filesize($newest) ?: 0), 'late_hours' => $late],
            '', $hours, 'h', $hours <= $late ? null : 'backup_late');

        return $out;
    }

    /**
     * The backup log's own last word — and, when it is a failure, since when the failures have run.
     */
    private function runLog(): Reading
    {
        $path = storage_path('logs'.DIRECTORY_SEPARATOR.'backup.log');
        $read = self::readLines($path);

        if ($read === null) {
            return Reading::unavailable('backup.log', 'status_not_reachable', 'backup.log', ['path' => 'storage/logs/backup.log']);
        }

        return self::verdictOf('backup.log', 'backup.log', $read, ['path' => 'storage/logs/backup.log'], (int) $this->settings->get('server.alert.backup_late_hours'));
    }

    private function offsiteReceipt(): Reading
    {
        $late = (int) $this->settings->get('server.alert.offsite_late_hours');
        $path = storage_path('app'.DIRECTORY_SEPARATOR.'backup-offsite.json');
        $said = is_file($path) ? json_decode((string) @file_get_contents($path), true) : null;

        if (! is_array($said) || ! isset($said['at'])) {
            return Reading::fact('backup.offsite', Reading::BAD, ['receipt' => 'storage/app/backup-offsite.json'], 'receipt', null, null, 'no_offsite_receipt');
        }

        try {
            $at = Carbon::parse((string) $said['at'])->setTimezone(config('app.timezone'));
        } catch (Throwable) {
            return Reading::fact('backup.offsite', Reading::BAD, ['receipt' => 'storage/app/backup-offsite.json'], 'receipt', null, null, 'no_offsite_receipt');
        }

        $hours = round($at->diffInMinutes(Carbon::now()) / 60, 1);

        return Reading::fact('backup.offsite', $hours <= $late ? Reading::OK : Reading::BAD,
            ['at' => $at->toIso8601String(), 'where' => mb_substr((string) ($said['where'] ?? ''), 0, 160), 'late_hours' => $late],
            'receipt', $hours, 'h', $hours <= $late ? null : 'offsite_late');
    }

    /**
     * @return list<Reading>
     */
    private function statusFiles(): array
    {
        $rows = $this->settings->get('server.backup_status_files');
        $out = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $name = trim((string) ($row['name'] ?? ''));
            $path = trim((string) ($row['path'] ?? ''));
            $role = (string) ($row['role'] ?? 'local');

            if ($name === '' || $path === '' || ! in_array($role, ['local', 'offsite', 'restore_drill'], true)) {
                continue;
            }

            $detail = ['path' => $path, 'role' => $role];
            $read = self::readLines($path);

            if ($read === null) {
                /* ⛔ An offsite copy or a drill we cannot see is not "fine" — red, with the reason */
                $reading = Reading::fact('backup.status', $role === 'local' ? Reading::WARN : Reading::BAD, $detail, $name, null, null, 'status_not_reachable');
            } else {
                $reading = self::verdictOf('backup.status', $name, $read, $detail, (int) ($row['max_age_hours'] ?? 26));
            }

            $out[] = self::beingFixed($reading, $read ?? [], self::fixingSince($row['fixing_since'] ?? null));
        }

        return $out;
    }

    /**
     * ⭐ "Being fixed" (abos-20, 7 Dec 2026: the Drive copy is being repaired — 30-day prune, old copies to the Mac's External
     * disk). A status row may carry `fixing_since` (a date). While it is set and no good run has been written since that
     * moment, a red or unreachable row shows amber with the reason `being_fixed` — the failure itself stays in the detail
     * (`was`, `failing_since`, the line). The first good run after `fixing_since` ends it: from then on the row is judged as
     * any other, so a new failure is red again even though nobody cleared the setting.
     *
     * @param  list<string>  $lines
     */
    public static function beingFixed(Reading $reading, array $lines, ?Carbon $since): Reading
    {
        if ($since === null || $reading->state === Reading::OK || $reading->state === Reading::INFO) {
            return $reading;
        }

        foreach ($lines as $line) {
            $at = self::kindOf($line) === 'ok' ? self::timeIn($line) : null;

            if ($at !== null && $at->greaterThanOrEqualTo($since)) {
                return $reading;
            }
        }

        return $reading->judged(Reading::WARN, 'being_fixed', ['was' => $reading->reason, 'fixing_since' => $since->toIso8601String()]);
    }

    private static function fixingSince(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return Carbon::parse(trim($value), config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * ⓘ ABOS's own restore test (`bak_verifications`, kind `test_restore`) across every company, and any drill status file.
     */
    private function restoreDrill(): Reading
    {
        $ids = Company::query()->pluck('id')->all();
        $last = null;

        if ($ids !== [] && Schema::hasTable('bak_verifications') && Schema::hasTable('bak_runs')) {
            $last = DB::table('bak_verifications as v')
                ->join('bak_runs as r', 'r.id', '=', 'v.run_id')
                ->whereIn('r.company_id', $ids)
                ->where('v.kind', 'test_restore')
                ->orderByDesc('v.verified_at')
                ->first(['v.status', 'v.verified_at', 'r.file']);
        }

        $drillFiles = array_filter(is_array($rows = $this->settings->get('server.backup_status_files')) ? $rows : [],
            fn ($row) => is_array($row) && ($row['role'] ?? null) === 'restore_drill');

        if ($last === null) {
            /* ⓘ A drill status file, when there is one, is already its own row above; here only "ABOS has none of its own" */
            return Reading::fact('backup.restore_drill', $drillFiles === [] ? Reading::BAD : Reading::WARN,
                ['own' => null, 'files' => count($drillFiles)], 'abos', null, null, 'no_restore_drill_recorded');
        }

        $at = Carbon::parse((string) $last->verified_at, config('app.timezone'));
        $days = round($at->diffInHours(Carbon::now()) / 24, 1);
        $passed = $last->status === 'passed';

        return Reading::fact('backup.restore_drill', $passed && $days <= 35 ? Reading::OK : Reading::BAD,
            ['own' => $last->status, 'at' => $at->toIso8601String(), 'file' => basename((string) $last->file)],
            'abos', $days, 'd', $passed ? ($days <= 35 ? null : 'restore_drill_old') : 'restore_drill_failed');
    }

    /**
     * ⓘ Comments and blank lines aside — the steps that run must be the steps in the repo.
     */
    private function scriptMatch(): Reading
    {
        $deployed = trim((string) $this->settings->get('server.backup_script_path'));
        $repo = base_path('infra'.DIRECTORY_SEPARATOR.'backup-abos.sh');

        if ($deployed === '') {
            return Reading::unavailable('backup.script', 'not_set');
        }

        if (! is_file($repo) || ! is_readable($deployed)) {
            return Reading::fact('backup.script', Reading::WARN, ['deployed' => $deployed], '', null, null, 'status_not_reachable');
        }

        $same = self::steps((string) file_get_contents($repo)) === self::steps((string) @file_get_contents($deployed));

        return Reading::fact('backup.script', $same ? Reading::OK : Reading::BAD, ['deployed' => $deployed, 'repo' => 'infra/backup-abos.sh'],
            '', null, null, $same ? null : 'script_differs');
    }

    private static function steps(string $script): string
    {
        $lines = array_filter(array_map('trim', explode("\n", str_replace("\r", '', $script))),
            fn (string $line) => $line !== '' && ! str_starts_with($line, '#'));

        return implode("\n", $lines);
    }

    /**
     * @return list<string>|null  the file's last lines, newest last; null when this server cannot read it
     */
    public static function readLines(string $path): ?array
    {
        if (! @is_file($path) || ! @is_readable($path)) {
            return null;
        }

        $size = (int) (@filesize($path) ?: 0);
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            return null;
        }

        if ($size > self::TAIL_BYTES) {
            fseek($handle, -self::TAIL_BYTES, SEEK_END);
        }

        $raw = (string) stream_get_contents($handle);
        fclose($handle);

        $lines = array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', $raw))), fn (string $l) => $l !== ''));

        /* ⓘ The first line of a cut tail may be half a line */
        if ($size > self::TAIL_BYTES && $lines !== []) {
            array_shift($lines);
        }

        return $lines;
    }

    /**
     * ⭐ One verdict from a run's lines: the last line says ok or failed; a failure says since when (the first failure after
     * the last ok); an ok older than `$maxAgeHours` is late. A file with no line at all is red, not silent.
     *
     * @param  list<string>  $lines
     * @param  array<string, mixed>  $detail
     */
    public static function verdictOf(string $key, string $subject, array $lines, array $detail, int $maxAgeHours): Reading
    {
        if ($lines === []) {
            return Reading::fact($key, Reading::BAD, $detail, $subject, null, null, 'status_empty');
        }

        $last = $lines[array_key_last($lines)];
        $kind = null;

        /* ⓘ An unclassified trailing line (a rclone NOTICE, a summary) — the last line that says ok or failed decides */
        for ($i = count($lines) - 1; $i >= 0 && $kind === null; $i--) {
            $kind = self::kindOf($lines[$i]);
            $last = $kind === null ? $last : $lines[$i];
        }

        $at = self::timeIn($last);
        $detail += ['line' => mb_substr($last, 0, 240), 'at' => $at?->toIso8601String()];

        if ($kind === 'bad') {
            $since = null;

            foreach ($lines as $line) {
                $lineKind = self::kindOf($line);

                if ($lineKind === 'ok') {
                    $since = null;
                } elseif ($lineKind === 'bad' && $since === null) {
                    $since = self::timeIn($line);
                }
            }

            return Reading::fact($key, Reading::BAD, $detail + ['failing_since' => $since?->toIso8601String()], $subject, null, null, 'run_failed');
        }

        if ($kind === null) {
            return Reading::fact($key, Reading::WARN, $detail, $subject, null, null, 'status_unclear');
        }

        if ($at === null) {
            return Reading::fact($key, Reading::OK, $detail, $subject);
        }

        $hours = round($at->diffInMinutes(Carbon::now()) / 60, 1);

        return Reading::fact($key, $hours <= $maxAgeHours ? Reading::OK : Reading::BAD, $detail + ['max_age_hours' => $maxAgeHours],
            $subject, $hours, 'h', $hours <= $maxAgeHours ? null : 'backup_late');
    }

    /**
     * 'ok', 'bad' or null for a line that is neither (a notice, a header).
     */
    public static function kindOf(string $line): ?string
    {
        if (preg_match('/(^|[\s\]:])(FAILED|FAIL|ERROR|WARNING|fail)\b|ভুল|ব্যর্থ|সন্দেহজনক|পাঠানো গেল না/u', $line) === 1) {
            return 'bad';
        }

        if (preg_match('/(^|[\s\]:])ok\b|ঠিক আছে|drive ok/iu', $line) === 1) {
            return 'ok';
        }

        return null;
    }

    public static function timeIn(string $line): ?Carbon
    {
        if (preg_match('/(\d{4})[-\/](\d{2})[-\/](\d{2})[ T](\d{2}):(\d{2})(?::(\d{2}))?/', $line, $m) !== 1) {
            return null;
        }

        try {
            return Carbon::create((int) $m[1], (int) $m[2], (int) $m[3], (int) $m[4], (int) $m[5], (int) ($m[6] ?? 0), config('app.timezone'));
        } catch (Throwable) {
            return null;
        }
    }
}
