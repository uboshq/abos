<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch;

use App\Core\Services\SettingsService;
use App\Models\AssistantEvent;
use App\Models\Company;
use App\Models\ServerReading;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * ⭐ The read side of the server dashboard: what one person may see, shaped for the screen (owner, 7 Dec 2026).
 *
 * ⛔ Three shapes, never one shape with parts hidden by the screen — a shared-hosting customer's answer simply has no CPU,
 *   no disk, no container in it, so nothing can leak through a page's source or a JSON call.
 * ⛔ A key the host did not give is `unavailable` with its reason (`reason_text` in the person's language) — the screen prints
 *   "এই সার্ভার এটা দেয় না" and the reason. Never a zero, never yesterday's number passed off as today's.
 */
final class ServerBoard
{
    public const RANGES = ['1h' => 1, '24h' => 24, '7d' => 168, '30d' => 720];

    /** Points per chart line — enough to read, few enough for a phone. */
    private const POINTS = 96;

    public function __construct(
        private readonly Hosts $hosts,
        private readonly Thresholds $lines,
        private readonly ServerAccess $access,
        private readonly ViewLog $views,
        private readonly SettingsService $settings,
        private readonly AiBox $ai,
    ) {}

    /**
     * @param  array{level: WatchLevel, as: string}  $grant
     * @return array<string, mixed>
     */
    public function for(array $grant, int $companyId, ?string $hostCode = null, string $range = '24h', ?User $viewer = null): array
    {
        $range = array_key_exists($range, self::RANGES) ? $range : '24h';

        if ($grant['level'] === WatchLevel::Shared) {
            return ['level' => WatchLevel::Shared->value, 'as' => $grant['as'], 'range' => $range] + $this->shared($companyId, $range);
        }

        /* ⛔ A customer on their own server sees that server only — the host in the address is not theirs to pick */
        $host = $grant['level'] === WatchLevel::Platform && $hostCode !== null ? $this->hosts->find($hostCode) : null;
        $host ??= $this->hosts->self() ?? ($this->hosts->all()[0] ?? null);

        $out = ['level' => $grant['level']->value, 'as' => $grant['as'], 'range' => $range];

        if ($grant['level'] === WatchLevel::Platform) {
            $out['hosts'] = array_map(fn (HostSpec $h) => $h->forScreen(), $this->hosts->all());
            $out['access'] = $this->accessRows();
        } else {
            $out['owner_may_see'] = $this->access->ownerMaySee($companyId);
            $out['who_viewed'] = $this->views->forCompany($companyId);
        }

        /* ⭐ "এআই — কী করছে" (phase d): Copilot's own ledger — every company for the platform admin (counts only), else its own */
        $out['ai'] = $this->ai->for($grant['level'] === WatchLevel::Platform ? null : $companyId, self::RANGES[$range], $viewer);

        if ($host === null) {
            return $out + ['host' => null, 'taken_at' => null, 'sections' => []];
        }

        return $out + $this->server($host, $range, $grant['level'] === WatchLevel::Platform ? null : $companyId);
    }

    /**
     * @return array<string, mixed>
     */
    private function server(HostSpec $host, string $range, ?int $onlyCompany): array
    {
        $at = ServerReading::query()->ofHost($host->code)->where('key', '!=', JobLedger::KEY)->max('taken_at');

        if ($at === null) {
            return ['host' => $host->forScreen(), 'taken_at' => null, 'sections' => []];
        }

        $takenAt = Carbon::parse((string) $at, config('app.timezone'));
        /** @var Collection<int, ServerReading> $now */
        $now = ServerReading::query()->ofHost($host->code)->where('taken_at', $at)->get();
        $one = fn (string $key, string $subject = '') => $now->first(fn (ServerReading $r) => $r->key === $key && $r->subject === $subject);
        $many = fn (string $key) => $now->filter(fn (ServerReading $r) => $r->key === $key)->values();

        return [
            'host' => $host->forScreen(),
            'taken_at' => $takenAt->toIso8601String(),
            'age_seconds' => (int) $takenAt->diffInSeconds(Carbon::now()),
            'sections' => [
                'cpu' => $this->cpu($host, $one),
                'ram' => $this->ram($one),
                'temp' => $this->temperature($one),
                'disks' => $this->disks($host, $many, $one),
                'uptime' => $this->item($one('host.uptime_s'), 'host.uptime_s'),
                'os' => $this->item($one('host.os'), 'host.os'),
                'containers' => $this->containers($one, $many),
                'network' => [
                    'in' => $this->item($one('net.in_mbps'), 'net.in_mbps'),
                    'out' => $this->item($one('net.out_mbps'), 'net.out_mbps'),
                    'read' => $this->item($one('io.read_mbs'), 'io.read_mbs'),
                    'write' => $this->item($one('io.write_mbs'), 'io.write_mbs'),
                ],
                'limits' => $now->filter(fn (ServerReading $r) => str_starts_with($r->key, 'lve.'))
                    ->mapWithKeys(fn (ServerReading $r) => [substr($r->key, 4) => $this->item($r, $r->key)])->all(),
                'database' => $host->self ? $this->database($one, $many) : $this->notThisApp(),
                'backups' => $host->self ? $this->backups($one, $many) : $this->notThisApp(),
                'domains' => $host->self ? $this->domains($host, $many) : $this->notThisApp(),
                'jobs' => $host->self ? $this->jobs($one, $many) : $this->notThisApp(),
                'services' => $host->self ? $this->services($one, $many, $onlyCompany) : $this->notThisApp(),
                'security' => $this->security($one, $onlyCompany),
                'app' => $host->self ? ['release' => $this->item($one('app.release'), 'app.release'), 'php' => $this->item($one('app.php'), 'app.php')] : $this->notThisApp(),
            ],
            'charts' => $this->charts($host, $range),
        ];
    }

    /**
     * @param  callable(string, string=): ?ServerReading  $one
     * @return array<string, mixed>
     */
    private function cpu(HostSpec $host, callable $one): array
    {
        $peak = ServerReading::query()->ofHost($host->code)->where('key', 'cpu.percent')
            ->where('taken_at', '>=', Carbon::now()->subDay())->max('value');

        return [
            'percent' => $this->item($one('cpu.percent'), 'cpu.percent'),
            'peak_24h' => $peak === null ? null : round(Measure::of($peak), 1),
            'model' => $this->item($one('cpu.model'), 'cpu.model'),
            'cores' => $this->item($one('cpu.cores'), 'cpu.cores'),
            'ghz' => $this->item($one('cpu.ghz'), 'cpu.ghz'),
            'load' => [
                $this->item($one('cpu.load1'), 'cpu.load1'),
                $this->item($one('cpu.load5'), 'cpu.load5'),
                $this->item($one('cpu.load15'), 'cpu.load15'),
            ],
        ];
    }

    /**
     * @param  callable(string, string=): ?ServerReading  $one
     * @return array<string, mixed>
     */
    private function ram(callable $one): array
    {
        $used = $one('ram.used_bytes');
        $total = $one('ram.total_bytes');
        $out = [
            'used' => $this->item($used, 'ram.used_bytes'),
            'total' => $this->item($total, 'ram.total_bytes'),
            'swap' => $this->item($one('ram.swap_bytes'), 'ram.swap_bytes'),
        ];

        if ($used?->number() !== null && $total?->number() !== null) {
            $out['judged'] = $this->lines->ram(Measure::of($used->number()), Measure::of($total->number()));
        }

        return $out;
    }

    /**
     * @param  callable(string, string=): ?ServerReading  $one
     * @return array<string, mixed>
     */
    private function temperature(callable $one): array
    {
        $reading = $one('temp.cpu_c');
        $item = $this->item($reading, 'temp.cpu_c');

        if ($reading?->number() !== null) {
            $judged = $this->lines->temperature(Measure::of($reading->number()));
            $item['state'] = $judged['state'];
            $item['band'] = $judged['band'];
            $item['band_text'] = __('system_admin::server.band.'.$judged['band']);
            $item['alert'] = $judged['alert'];
        }

        return $item + ['bands' => $this->lines->temperatureBands()];
    }

    /**
     * ⭐ One row per disk, as found; the line (85 %) is checked on each disk on its own, never on the sum.
     *
     * @param  callable(string): Collection<int, ServerReading>  $many
     * @param  callable(string, string=): ?ServerReading  $one
     * @return array<string, mixed>
     */
    private function disks(HostSpec $host, callable $many, callable $one): array
    {
        $labels = $this->settings->get('server.disk_labels');
        $labels = is_array($labels) ? $labels : [];
        $rows = [];

        foreach ($many('disk.used_bytes') as $used) {
            if ($used->state === Reading::UNAVAILABLE) {
                return ['line' => $this->lines->diskLine(), 'rows' => [], 'unavailable' => $this->item($used, 'disk.used_bytes')];
            }

            $total = $one('disk.total_bytes', $used->subject);

            if ($total?->number() === null) {
                continue;
            }

            $judged = $this->lines->disk(Measure::of($used->number()), Measure::of($total->number()));
            $label = is_array($labels[$host->code.':'.$used->subject] ?? null) ? $labels[$host->code.':'.$used->subject] : [];
            $rows[] = [
                'subject' => $used->subject,
                'name' => trim((string) ($label['name'] ?? '')) !== '' ? (string) $label['name'] : ($used->subject === 'account' ? __('system_admin::server.disk_account') : $used->subject),
                'use' => trim((string) ($label['use'] ?? '')),
                'used' => Measure::of($used->number()),
                'total' => Measure::of($total->number()),
                'percent' => $judged['percent'],
                'state' => $judged['state'],
                'scope' => $used->detail['scope'] ?? 'host',
                'full_in_days' => $this->daysToFull($host, $used->subject, Measure::of($total->number())),
            ];
        }

        if ($rows === []) {
            return ['line' => $this->lines->diskLine(), 'rows' => [], 'unavailable' => $this->item(null, 'disk.used_bytes')];
        }

        return [
            'line' => $this->lines->diskLine(),
            'rows' => $rows,
            'used' => array_sum(array_column($rows, 'used')),
            'total' => array_sum(array_column($rows, 'total')),
            'over_line' => count(array_filter($rows, fn (array $r) => $r['state'] === Reading::BAD)),
        ];
    }

    /**
     * ⓘ A straight line through the last 14 days of this disk's use; a disk that is not filling has no date. Under two days of
     *   history there is no estimate — two points a minute apart would promise anything.
     */
    public function daysToFull(HostSpec $host, string $subject, float $total): ?int
    {
        $points = ServerReading::query()->ofHost($host->code)->where('key', 'disk.used_bytes')->where('subject', $subject)
            ->where('taken_at', '>=', Carbon::now()->subDays(14))->whereNotNull('value')->orderBy('taken_at')
            ->get(['value', 'taken_at']);

        if ($points->count() < 2) {
            return null;
        }

        $first = $points->first()->taken_at;

        if ($first->diffInHours($points->last()->taken_at) < 48) {
            return null;
        }

        $xs = $points->map(fn (ServerReading $p) => $first->diffInSeconds($p->taken_at) / 86400)->all();
        $ys = $points->map(fn (ServerReading $p) => Measure::of($p->number()))->all();
        $n = count($xs);
        $mx = array_sum($xs) / $n;
        $my = array_sum($ys) / $n;
        $num = 0.0;
        $den = 0.0;

        foreach ($xs as $i => $x) {
            $num += ($x - $mx) * ($ys[$i] - $my);
            $den += ($x - $mx) ** 2;
        }

        $slope = $den > 0 ? $num / $den : 0.0;
        $left = $total - Measure::of(end($ys));

        return $slope > 0 ? (int) ceil($left / $slope) : null;
    }

    /**
     * @param  callable(string, string=): ?ServerReading  $one
     * @param  callable(string): Collection<int, ServerReading>  $many
     * @return array<string, mixed>
     */
    private function containers(callable $one, callable $many): array
    {
        $running = $one('ctr.running');

        if ($running === null || $running->state === Reading::UNAVAILABLE) {
            return ['running' => $this->item($running, 'ctr.running'), 'rows' => []];
        }

        $cpu = $many('ctr.cpu_percent')->keyBy('subject');

        return [
            'running' => $this->item($running, 'ctr.running'),
            'rows' => $many('ctr.mem_bytes')->map(fn (ServerReading $r) => [
                'name' => $r->subject,
                'mem' => Measure::of($r->number()),
                'limit' => $r->detail['limit_bytes'] ?? null,
                'cpu' => isset($cpu[$r->subject]) ? Measure::of($cpu[$r->subject]->number()) : null,
            ])->sortByDesc('mem')->values()->all(),
        ];
    }

    /**
     * @param  callable(string, string=): ?ServerReading  $one
     * @param  callable(string): Collection<int, ServerReading>  $many
     * @return array<string, mixed>
     */
    private function database(callable $one, callable $many): array
    {
        return [
            'version' => $this->item($one('db.version'), 'db.version'),
            'sizes' => $many('db.size_bytes')->map(fn (ServerReading $r) => ['name' => $r->subject, 'bytes' => Measure::of($r->number())])->all(),
            'connections' => $this->item($one('db.connections'), 'db.connections'),
            'cache_hit' => $this->item($one('db.cache_hit_pct'), 'db.cache_hit_pct'),
            'slow_per_hour' => $this->item($one('db.slow_per_hour'), 'db.slow_per_hour'),
            'lock_waits' => $this->item($one('db.lock_waits'), 'db.lock_waits'),
            'migrations' => $this->item($one('db.migrations_pending'), 'db.migrations_pending'),
        ];
    }

    /**
     * @param  callable(string, string=): ?ServerReading  $one
     * @param  callable(string): Collection<int, ServerReading>  $many
     * @return array<string, mixed>
     */
    private function backups(callable $one, callable $many): array
    {
        return [
            'last' => $this->item($one('backup.last'), 'backup.last'),
            /* ⓘ one row per day, newest seven (sample "ব্যাকআপ — ৭ দিন") — a day with several dump files shows their count and total,
               never 35 rows of files (gate 8 Dec) */
            'dumps' => $many('backup.dump')->filter(fn (ServerReading $r) => is_string($r->detail['at'] ?? null))
                ->groupBy(fn (ServerReading $r) => Carbon::parse((string) $r->detail['at'])->setTimezone(config('app.timezone'))->toDateString())
                ->map(fn (Collection $day) => ['at' => $day->max(fn (ServerReading $r) => (string) $r->detail['at']), 'files' => $day->count(),
                    'bytes' => $day->sum(fn (ServerReading $r) => Measure::of($r->number()))])
                ->sortByDesc('at')->take(7)->values()->all(),
            'log' => $this->item($one('backup.log', 'backup.log'), 'backup.log'),
            'offsite' => $this->item($one('backup.offsite', 'receipt'), 'backup.offsite'),
            'status' => $many('backup.status')->map(fn (ServerReading $r) => ['name' => $r->subject] + $this->item($r, 'backup.status'))->values()->all(),
            'restore_drill' => $this->item($one('backup.restore_drill', 'abos'), 'backup.restore_drill'),
            'script' => $this->item($one('backup.script'), 'backup.script'),
        ];
    }

    /**
     * ⭐ Each scheduled job: its last run from the ledger, its next time — problems first, then by name ([[JobsSource]]).
     *
     * @param  callable(string, string=): ?ServerReading  $one
     * @param  callable(string): Collection<int, ServerReading>  $many
     * @return array<string, mixed>
     */
    private function jobs(callable $one, callable $many): array
    {
        $rows = $many('job.status');
        $whole = $rows->first(fn (ServerReading $r) => $r->subject === '' && $r->state === Reading::UNAVAILABLE);

        if ($rows->isEmpty() || $whole !== null) {
            /* ⓘ a source that broke says so ("reading this part went wrong"), never "not measured yet" (gate 8 Dec) */
            return $this->item($whole ?? $one('source.JobsSource'), 'job.status');
        }

        $names = (array) __('system_admin::server.job');
        $order = [Reading::BAD => 0, Reading::WARN => 1, Reading::UNAVAILABLE => 2, Reading::INFO => 3, Reading::OK => 4];

        return ['rows' => $rows->map(function (ServerReading $r) use ($names) {
            $command = (string) strtok($r->subject, ' ');

            return ['command' => $r->subject, 'name' => is_string($names[$command] ?? null) ? $names[$command] : $r->subject] + $this->item($r, 'job.status');
        })->sortBy(fn (array $row) => [$order[$row['state']] ?? 5, $row['name']])->values()->all()];
    }

    /**
     * @param  callable(string): Collection<int, ServerReading>  $many
     * @return list<array<string, mixed>>
     */
    private function domains(HostSpec $host, callable $many): array
    {
        $up = ServerReading::query()->ofHost($host->code)->where('key', 'site.up')->where('taken_at', '>=', Carbon::now()->subDays(30))
            ->groupBy('subject')->selectRaw('subject, AVG(value) as share, COUNT(*) as n')->get()->keyBy('subject');
        $answers = $many('site.up')->keyBy('subject');

        return $many('ssl.days')->map(function (ServerReading $r) use ($up, $answers) {
            $item = $this->item($r, 'ssl.days');

            if ($r->number() !== null) {
                $item['state'] = $this->lines->certificate(Measure::of($r->number()));
            }

            $share = $up[$r->subject] ?? null;

            return ['domain' => $r->subject, 'ssl' => $item,
                'answers' => isset($answers[$r->subject]) ? Measure::of($answers[$r->subject]->number()) === 1.0 : null,
                'uptime_30d' => $share === null ? null : round(100 * Measure::of($share->getAttribute('share')), 2),
                'checks_30d' => $share === null ? 0 : (int) $share->getAttribute('n')];
        })->values()->all();
    }

    /**
     * @param  callable(string, string=): ?ServerReading  $one
     * @return array<string, mixed>
     */
    private function security(callable $one, ?int $onlyCompany): array
    {
        $failed = $onlyCompany === null ? $one('sec.failed_logins', 'all') : $one('sec.failed_logins', 'company:'.$onlyCompany);

        return [
            /* ⓘ A company with no wrong sign-in today has no row of its own — that is a measured zero, not a gap */
            'failed_logins' => $failed === null && $onlyCompany !== null && $one('sec.failed_logins', 'all') !== null
                ? ['state' => Reading::OK, 'value' => 0.0, 'unit' => null, 'reason' => null, 'reason_text' => null, 'detail' => []]
                : $this->item($failed, 'sec.failed_logins'),
            'locked_now' => $this->item($one('sec.locked_now', 'all'), 'sec.locked_now'),
            'open_ports' => $this->item($one('sec.open_ports'), 'sec.open_ports'),
            'ssh_sessions' => $this->item($one('sec.ssh_sessions'), 'sec.ssh_sessions'),
            'os_updates' => $this->item($one('sec.os_updates'), 'sec.os_updates'),
            'smart' => $this->item($one('sec.smart'), 'sec.smart'),
        ];
    }

    /**
     * ⭐ Outside services as ABOS knows them ([[ServicesSource]]) — the platform admin sees each channel across companies,
     *    a customer only its own company's rows; the SMS balance says why it is not known.
     *
     * @param  callable(string, string=): ?ServerReading  $one
     * @param  callable(string): Collection<int, ServerReading>  $many
     * @return array<string, mixed>
     */
    private function services(callable $one, callable $many, ?int $onlyCompany): array
    {
        $failed = $one('source.ServicesSource');

        if ($failed !== null) {
            return $this->item($failed, 'svc.channel');
        }

        $mine = fn (string $key) => $many($key)->filter(fn (ServerReading $r) => $onlyCompany === null || ($r->detail['company'] ?? null) === $onlyCompany)->values();
        $rank = [Reading::BAD => 0, Reading::WARN => 1, Reading::OK => 2, Reading::INFO => 3, Reading::UNAVAILABLE => 4];
        $channels = [];

        foreach ($mine('svc.channel')->groupBy(fn (ServerReading $r) => (string) ($r->detail['channel'] ?? '')) as $channel => $rows) {
            $on = $rows->filter(fn (ServerReading $r) => $r->reason !== 'channel_off');
            $worst = $on->sortBy(fn (ServerReading $r) => $rank[$r->state] ?? 5)->first() ?? $rows->first();
            $channels[] = ['channel' => (string) $channel, 'on' => $on->count(), 'ok' => $on->where('state', Reading::OK)->count(),
                'checked_at' => $on->map(fn (ServerReading $r) => $r->detail['checked_at'] ?? null)->filter()->min()] + $this->item($worst, 'svc.channel');
        }

        $waiting = $mine('svc.sms_waiting');
        $late = $waiting->first(fn (ServerReading $r) => $r->state === Reading::WARN);

        return [
            'channels' => $channels,
            'phones' => $mine('svc.sms_phone')->map(fn (ServerReading $r) => ['name' => (string) ($r->detail['name'] ?? '')] + $this->item($r, 'svc.sms_phone'))->all(),
            'sms_waiting' => $waiting->isEmpty() ? $this->item(null, 'svc.sms_waiting')
                : ['state' => $late !== null ? Reading::WARN : Reading::OK, 'value' => $waiting->sum(fn (ServerReading $r) => Measure::of($r->number())), 'unit' => null,
                    'reason' => $late?->reason, 'reason_text' => $late !== null ? __('system_admin::server.reason.'.$late->reason) : null, 'detail' => []],
            'sms_balance' => ['state' => Reading::UNAVAILABLE, 'value' => null, 'unit' => null, 'reason' => 'no_sms_balance',
                'reason_text' => __('system_admin::server.reason.no_sms_balance'), 'detail' => []],
            'drive' => $this->item($one('backup.offsite', 'receipt'), 'backup.offsite'),
        ];
    }

    /**
     * @return array<string, list<array{at: string, value: float}>>
     */
    private function charts(HostSpec $host, string $range): array
    {
        $hours = self::RANGES[$range];
        $from = Carbon::now()->subHours($hours);
        $bucket = max(300, (int) ceil($hours * 3600 / self::POINTS));
        $out = [];

        foreach (['cpu.percent', 'ram.used_bytes', 'temp.cpu_c', 'net.in_mbps', 'net.out_mbps', 'io.read_mbs', 'io.write_mbs'] as $key) {
            $points = ServerReading::query()->ofHost($host->code)->where('key', $key)->where('subject', '')
                ->where('taken_at', '>=', $from)->whereNotNull('value')->orderBy('taken_at')->get(['value', 'taken_at']);
            $buckets = [];

            foreach ($points as $p) {
                $slot = intdiv($p->taken_at->getTimestamp(), $bucket) * $bucket;
                $buckets[$slot][] = Measure::of($p->number());
            }

            $out[$key] = array_map(
                fn (int $slot, array $values) => ['at' => Carbon::createFromTimestamp($slot, config('app.timezone'))->toIso8601String(), 'value' => round(array_sum($values) / count($values), 2)],
                array_keys($buckets), $buckets,
            );
        }

        return $out;
    }

    /**
     * ⛔ The shared-hosting answer: their own use, the service level, the last backup — nothing about the machine.
     *
     * @return array<string, mixed>
     */
    private function shared(int $companyId, string $range): array
    {
        $self = $this->hosts->self();
        /* ⓘ the shared customer looks in days (7 or 30, sample); an hour range means the default 30 */
        $days = $range === '7d' ? 7 : 30;
        $service = null;
        $backup = null;

        if ($self !== null) {
            $share = ServerReading::query()->ofHost($self->code)->where('key', 'site.up')->where('taken_at', '>=', Carbon::now()->subDays(30))->avg('value');
            $service = $share === null ? null : round(100 * Measure::of($share), 2);
            $last = ServerReading::query()->ofHost($self->code)->where('key', 'backup.last')->orderByDesc('taken_at')->first();
            $backup = $last === null ? null : ['state' => $last->state, 'at' => $last->detail['at'] ?? null];
        }

        return [
            'service_level_30d' => $service,
            'last_backup' => $backup,
            'usage' => [
                'users' => DB::table('company_user')->where('company_id', $companyId)->where('is_active', true)->count(),
                'branches' => DB::table('branches')->where('company_id', $companyId)->count(),
                /* ⓘ files and pictures this company keeps (attachments' own sizes) and mail sent this month — counts it owns */
                'file_bytes' => Measure::of(DB::table('attachments')->where('company_id', $companyId)->sum('size_bytes')),
                'mail_month' => Schema::hasTable('mail_sends')
                    ? DB::table('mail_sends')->where('company_id', $companyId)->where('sent_at', '>=', Carbon::now()->startOfMonth())->count() : null,
            ],
            'daily' => $this->dailyUse($companyId, $days),
            'days' => $days,
        ];
    }

    /**
     * ⭐ Per day, for one company: people who signed in and records written (the audit trail) — the shared customer's chart
     *    (sample "দিনে ব্যবহারকারী ও লেনদেন"). ⓘ Every day of the range has a point; a quiet day is a measured 0.
     *
     * @return list<array{day: string, people: int, records: int}>
     */
    private function dailyUse(int $companyId, int $days): array
    {
        $from = Carbon::today()->subDays($days - 1);
        $people = DB::table('login_history')->where('company_id', $companyId)->where('succeeded', true)->where('created_at', '>=', $from)
            ->groupByRaw('DATE(created_at)')->selectRaw('DATE(created_at) as d, COUNT(DISTINCT user_id) as n')->pluck('n', 'd');
        $records = DB::table('audit_trails')->where('company_id', $companyId)->where('created_at', '>=', $from)
            ->groupByRaw('DATE(created_at)')->selectRaw('DATE(created_at) as d, COUNT(*) as n')->pluck('n', 'd');
        $out = [];

        for ($day = $from->copy(); $day->lte(Carbon::today()); $day->addDay()) {
            $key = $day->toDateString();
            $out[] = ['day' => $key, 'people' => (int) ($people[$key] ?? 0), 'records' => (int) ($records[$key] ?? 0)];
        }

        return $out;
    }

    /**
     * Every company with its hosting kind and both switches — for the platform admin only.
     *
     * @return list<array<string, mixed>>
     */
    private function accessRows(): array
    {
        /*
         * ⭐ Use per company, 30 days — who takes the server most, whose package should change (sample "কোম্পানিভেদে ব্যবহার").
         * ⓘ Counts only, from what ABOS already keeps: active people, branches, good sign-ins, Copilot questions (never their text).
         * ⛔ Not the data size: all companies share one database, and its size is not split by company — the screen says so.
         */
        $from = Carbon::now()->subDays(30);
        $people = DB::table('company_user')->where('is_active', true)->groupBy('company_id')->selectRaw('company_id, COUNT(*) as n')->pluck('n', 'company_id');
        $branches = DB::table('branches')->groupBy('company_id')->selectRaw('company_id, COUNT(*) as n')->pluck('n', 'company_id');
        $signIns = DB::table('login_history')->where('succeeded', true)->where('created_at', '>=', $from)->whereNotNull('company_id')
            ->groupBy('company_id')->selectRaw('company_id, COUNT(*) as n')->pluck('n', 'company_id');
        $questions = DB::table('assistant_events')->where('kind', AssistantEvent::QUESTION)->where('created_at', '>=', $from)
            ->groupBy('company_id')->selectRaw('company_id, COUNT(*) as n')->pluck('n', 'company_id');

        return Company::query()->orderBy('id')->get(['id', 'code', 'name_en', 'name_bn', 'is_active'])->map(fn (Company $c) => [
            'id' => $c->id,
            'code' => (string) $c->code,
            'name' => $c->name(),
            'active' => (bool) $c->is_active,
            'hosting' => $this->access->hosting($c->id),
            'screen_on' => $this->access->screenOn($c->id),
            'owner_may_see' => $this->access->ownerMaySee($c->id),
            'usage' => [
                'people' => (int) ($people[$c->id] ?? 0),
                'branches' => (int) ($branches[$c->id] ?? 0),
                'sign_ins_30d' => (int) ($signIns[$c->id] ?? 0),
                'questions_30d' => (int) ($questions[$c->id] ?? 0),
            ],
        ])->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function notThisApp(): array
    {
        return ['state' => Reading::UNAVAILABLE, 'reason' => 'not_this_app', 'reason_text' => __('system_admin::server.reason.not_this_app')];
    }

    /**
     * @return array{state: string, value: ?float, unit: ?string, reason: ?string, reason_text: ?string, detail: array<string, mixed>}
     */
    public function item(?ServerReading $reading, string $key): array
    {
        if ($reading === null) {
            return ['state' => Reading::UNAVAILABLE, 'value' => null, 'unit' => null, 'reason' => 'not_collected',
                'reason_text' => __('system_admin::server.reason.not_collected'), 'detail' => ['key' => $key]];
        }

        $reason = $reading->reason;

        return [
            'state' => $reading->state,
            'value' => $reading->number(),
            'unit' => $reading->unit,
            'reason' => $reason,
            'reason_text' => $reason === null ? null : __('system_admin::server.reason.'.$reason),
            'detail' => (array) ($reading->detail ?? []),
        ];
    }
}
