<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch\Drivers;

use App\Modules\SystemAdmin\ServerWatch\HostSpec;
use App\Modules\SystemAdmin\ServerWatch\Measure;
use App\Modules\SystemAdmin\ServerWatch\Reading;
use Closure;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * ⭐ Shared cPanel + CloudLinux (EBN, where live and demo run) — **our own share** of the machine, read through `uapi`.
 *
 * ── ⛔ Why not `/proc` for CPU and RAM here ─────────────────────────────────────────
 * Inside CageFS `/proc/cpuinfo` and `/proc/meminfo` describe the whole shared host (72 threads, 251 GB on 7 Dec) — not what
 * this account may use (1 core, 6 GB). Showing those as "our RAM" would be a lie. So CPU %, RAM and the disk come from the
 * account's LVE limits (`ResourceUsage get_usages`); the host's own CPU model, cores, load and uptime are kept but marked
 * `scope: host` so the screen labels them as the host's.
 *
 * ⓘ `uapi` needs `proc_open`, which shared hosting turns off for web requests; the scheduler runs with it on
 *   (`-d disable_functions=` in the crontab). Without it every account figure is unavailable with that reason.
 */
final class CpanelDriver implements HostDriver
{
    /** LVE ids that are a limit of our share, beyond CPU, RAM and disk. */
    private const LIMITS = [
        'lveep' => 'lve.entry_processes',
        'lvenproc' => 'lve.processes',
        'lveio' => 'lve.io_bytes',
        'lveiops' => 'lve.iops',
        'lveinodes' => 'lve.inodes',
        'bandwidth' => 'lve.bandwidth_bytes',
        'cachedmysqldiskusage' => 'lve.mysql_disk_bytes',
    ];

    /**
     * @param  (Closure(list<string>): ?string)|null  $uapi  runs `uapi --output=json <args>` and gives its stdout; a test hands in a fixed answer.
     */
    public function __construct(
        private readonly ProcDriver $proc,
        private readonly ?Closure $uapi = null,
    ) {}

    public function read(HostSpec $host): array
    {
        $out = [];

        /* ⓘ The host's own facts — real, but the host's, and said so */
        foreach ([...$this->proc->cpu(), $this->proc->uptime(), $this->proc->os()] as $reading) {
            if ($reading->key !== 'cpu.percent') {
                $out[] = $reading->with(['scope' => 'host']);
            }
        }

        $usage = $this->usages();

        if ($usage === null) {
            $reason = function_exists('proc_open') ? 'uapi_failed' : 'no_proc_open';
            array_push($out,
                Reading::unavailable('cpu.percent', $reason),
                Reading::unavailable('ram.used_bytes', $reason),
                Reading::unavailable('ram.total_bytes', $reason),
                Reading::unavailable('disk.used_bytes', $reason),
            );
        } else {
            array_push($out, ...$this->account($usage));
        }

        array_push($out,
            Reading::unavailable('ram.swap_bytes', 'shared_hosting_no_swap'),
            Reading::unavailable('temp.cpu_c', 'no_thermal_sensor'),
            Reading::unavailable('net.in_mbps', 'no_nic_counters'),
            Reading::unavailable('net.out_mbps', 'no_nic_counters'),
            Reading::unavailable('io.read_mbs', 'diskstats_denied'),
            Reading::unavailable('io.write_mbs', 'diskstats_denied'),
            Reading::unavailable('ctr.running', 'shared_hosting_no_containers'),
            Reading::unavailable('sec.open_ports', 'shared_hosting_no_root'),
            Reading::unavailable('sec.ssh_sessions', 'shared_hosting_no_root'),
            Reading::unavailable('sec.os_updates', 'shared_hosting_no_root'),
            Reading::unavailable('sec.smart', 'shared_hosting_no_root'),
        );

        return $out;
    }

    /**
     * @param  array<string, array{usage: float, maximum: ?float}>  $usage
     * @return list<Reading>
     */
    private function account(array $usage): array
    {
        $out = [];
        $cpu = $usage['lvecpu'] ?? null;

        /* ⓘ lvecpu is per cent of one core and its maximum is the account's ceiling — shown as a share of that ceiling */
        $out[] = $cpu !== null && ($cpu['maximum'] ?? 0) > 0
            ? Reading::measured('cpu.percent', round(100 * $cpu['usage'] / Measure::of($cpu['maximum']), 1), '%', '', ['scope' => 'account', 'limit_pct_of_core' => $cpu['maximum']])
            : Reading::unavailable('cpu.percent', 'uapi_no_limit');

        $ram = $usage['lvememphy'] ?? null;

        if ($ram !== null && ($ram['maximum'] ?? 0) > 0) {
            $out[] = Reading::measured('ram.used_bytes', $ram['usage'], 'B', '', ['scope' => 'account']);
            $out[] = Reading::measured('ram.total_bytes', Measure::of($ram['maximum']), 'B', '', ['scope' => 'account']);
        } else {
            $out[] = Reading::unavailable('ram.used_bytes', 'uapi_no_limit');
            $out[] = Reading::unavailable('ram.total_bytes', 'uapi_no_limit');
        }

        $disk = $usage['disk_usage'] ?? null;

        if ($disk !== null && ($disk['maximum'] ?? 0) > 0) {
            $out[] = Reading::measured('disk.used_bytes', $disk['usage'], 'B', 'account', ['scope' => 'account']);
            $out[] = Reading::measured('disk.total_bytes', Measure::of($disk['maximum']), 'B', 'account', ['scope' => 'account']);
        } else {
            $out[] = Reading::unavailable('disk.used_bytes', 'uapi_no_limit');
        }

        foreach (self::LIMITS as $id => $key) {
            if (isset($usage[$id])) {
                $out[] = Reading::measured($key, $usage[$id]['usage'], null, '', ['limit' => $usage[$id]['maximum']]);
            }
        }

        return $out;
    }

    /**
     * @return array<string, array{usage: float, maximum: ?float}>|null
     */
    private function usages(): ?array
    {
        $json = $this->run(['ResourceUsage', 'get_usages']);
        $data = $json === null ? null : json_decode($json, true);
        $rows = is_array($data) ? ($data['result']['data'] ?? null) : null;

        if (! is_array($rows) || (int) ($data['result']['status'] ?? 0) !== 1) {
            return null;
        }

        $out = [];

        foreach ($rows as $row) {
            if (! is_array($row) || ! isset($row['id']) || ! is_numeric($row['usage'] ?? null)) {
                continue;
            }

            $out[(string) $row['id']] = [
                'usage' => Measure::of($row['usage']),
                'maximum' => is_numeric($row['maximum'] ?? null) ? Measure::of($row['maximum']) : null,
            ];
        }

        return $out === [] ? null : $out;
    }

    /**
     * @param  list<string>  $args
     */
    private function run(array $args): ?string
    {
        if ($this->uapi !== null) {
            return ($this->uapi)($args);
        }

        if (! function_exists('proc_open')) {
            return null;
        }

        try {
            $process = new Process(['uapi', '--output=json', ...$args]);
            $process->setTimeout(20);
            $process->run();

            return $process->isSuccessful() ? $process->getOutput() : null;
        } catch (Throwable) {
            return null;
        }
    }
}
