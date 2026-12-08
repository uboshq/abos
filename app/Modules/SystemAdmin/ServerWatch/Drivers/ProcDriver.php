<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch\Drivers;

use App\Modules\SystemAdmin\ServerWatch\HostSpec;
use App\Modules\SystemAdmin\ServerWatch\Measure;
use App\Modules\SystemAdmin\ServerWatch\Reading;

/**
 * ⭐ Linux `/proc` and `/sys`, read-only — for a host ABOS runs on where nothing else watches it.
 *
 * ⓘ Network and disk I/O are counters (`net.rx_total`…): the collector turns two runs into a rate
 *   ([[Collector::rates()]]), so a five-minute average is shown, not a guess from one moment.
 * ⛔ What `/proc` cannot say (containers, open ports, ssh, OS updates, SMART) is unavailable with the reason — no root,
 *   no docker.sock, no shell-out.
 */
final class ProcDriver implements HostDriver
{
    /** Filesystems that are real disks; tmpfs, overlay, proc and the like are not. */
    private const REAL_FS = ['ext2', 'ext3', 'ext4', 'xfs', 'btrfs', 'zfs', 'f2fs', 'vfat', 'exfat', 'ntfs', 'ntfs3', 'apfs', 'hfs'];

    /** Whole block devices, not partitions — summing partitions too would count every byte twice. */
    private const WHOLE_DISK = '/^(sd[a-z]+|vd[a-z]+|xvd[a-z]+|hd[a-z]+|nvme\d+n\d+|mmcblk\d+)$/';

    /**
     * @param  string  $root  '' on a real host; a test points it at a folder shaped like `/` to read fixed files.
     * @param  int  $cpuWindowMs  how long the two `/proc/stat` looks are apart.
     */
    public function __construct(
        private readonly string $root = '',
        private readonly int $cpuWindowMs = 500,
    ) {}

    public function read(HostSpec $host): array
    {
        return [
            ...$this->cpu(),
            ...$this->memory(),
            $this->temperature(),
            $this->uptime(),
            $this->os(),
            ...$this->disks(),
            ...$this->network(),
            ...$this->diskIo(),
            Reading::unavailable('ctr.running', 'no_container_runtime'),
            Reading::unavailable('sec.open_ports', 'needs_root'),
            Reading::unavailable('sec.ssh_sessions', 'needs_root'),
            Reading::unavailable('sec.os_updates', 'needs_root'),
            Reading::unavailable('sec.smart', 'needs_root'),
        ];
    }

    /**
     * @return list<Reading>
     */
    public function cpu(): array
    {
        $out = [];
        $info = $this->file('/proc/cpuinfo');

        if ($info === null) {
            foreach (['cpu.model', 'cpu.cores', 'cpu.ghz'] as $key) {
                $out[] = Reading::unavailable($key, 'proc_unreadable');
            }
        } else {
            /*
             * ⛔ x86 lists "processor : 0" first — a case-blind "Processor" took the CPU number as its name (Mac run, 8 Dec 2026).
             * ⓘ x86 names it "model name"; ARM boards "Hardware", or a capital "Processor" followed by words, never a bare number.
             */
            preg_match('/^model name\s*:\s*(.+)$/m', $info, $model) === 1
                || preg_match('/^Hardware\s*:\s*(.+)$/m', $info, $model) === 1
                || preg_match('/^Processor\s*:\s*(\D.*)$/m', $info, $model);
            $out[] = isset($model[1]) && trim($model[1]) !== ''
                ? Reading::fact('cpu.model', Reading::INFO, ['text' => trim($model[1])])
                : Reading::unavailable('cpu.model', 'cpuinfo_no_model');

            $cores = preg_match_all('/^processor\s*:/mi', $info);
            $out[] = $cores > 0 ? Reading::measured('cpu.cores', Measure::of($cores)) : Reading::unavailable('cpu.cores', 'cpuinfo_no_model');

            preg_match_all('/^cpu MHz\s*:\s*([\d.]+)/mi', $info, $mhz);
            $out[] = $mhz[1] !== []
                ? Reading::measured('cpu.ghz', round(array_sum(array_map('floatval', $mhz[1])) / count($mhz[1]) / 1000, 2), 'GHz')
                : Reading::unavailable('cpu.ghz', 'cpuinfo_no_clock');
        }

        $first = $this->cpuTicks();

        if ($first === null) {
            $out[] = Reading::unavailable('cpu.percent', 'proc_unreadable');
        } else {
            usleep($this->cpuWindowMs * 1000);
            $second = $this->cpuTicks() ?? $first;
            $total = $second['total'] - $first['total'];
            $idle = $second['idle'] - $first['idle'];
            $out[] = $total > 0
                ? Reading::measured('cpu.percent', round(max(0.0, min(100.0, 100 * (1 - $idle / $total))), 1), '%')
                : Reading::unavailable('cpu.percent', 'proc_unreadable');
        }

        $load = $this->file('/proc/loadavg');
        $parts = $load === null ? [] : (preg_split('/\s+/', trim($load)) ?: []);

        foreach (['cpu.load1' => 0, 'cpu.load5' => 1, 'cpu.load15' => 2] as $key => $at) {
            $out[] = isset($parts[$at]) && is_numeric($parts[$at])
                ? Reading::measured($key, Measure::of($parts[$at]))
                : Reading::unavailable($key, 'proc_unreadable');
        }

        return $out;
    }

    /**
     * @return list<Reading>
     */
    public function memory(): array
    {
        $info = $this->file('/proc/meminfo');
        $kb = [];

        foreach ($info === null ? [] : explode("\n", $info) as $line) {
            if (preg_match('/^(\w+):\s+(\d+)\s*kB/', $line, $m) === 1) {
                $kb[$m[1]] = Measure::of($m[2]);
            }
        }

        if (! isset($kb['MemTotal'], $kb['MemAvailable'])) {
            return [
                Reading::unavailable('ram.used_bytes', 'proc_unreadable'),
                Reading::unavailable('ram.total_bytes', 'proc_unreadable'),
                Reading::unavailable('ram.swap_bytes', 'proc_unreadable'),
            ];
        }

        $out = [
            Reading::measured('ram.used_bytes', ($kb['MemTotal'] - $kb['MemAvailable']) * 1024, 'B'),
            Reading::measured('ram.total_bytes', $kb['MemTotal'] * 1024, 'B'),
        ];

        $out[] = isset($kb['SwapTotal'], $kb['SwapFree'])
            ? Reading::measured('ram.swap_bytes', ($kb['SwapTotal'] - $kb['SwapFree']) * 1024, 'B')
            : Reading::unavailable('ram.swap_bytes', 'proc_unreadable');

        return $out;
    }

    /**
     * ⓘ The CPU package sensor first (x86_pkg_temp, coretemp, cpu, soc); otherwise the hottest zone — a hot board is still hot.
     */
    public function temperature(): Reading
    {
        $named = [];
        $any = [];

        foreach ($this->glob('/sys/class/thermal/thermal_zone*') as $zone) {
            $milli = $this->number($zone.'/temp');

            if ($milli === null) {
                continue;
            }

            $type = strtolower(trim((string) $this->rawFile($zone.'/type')));
            $any[] = $milli / 1000;

            if (preg_match('/x86_pkg_temp|coretemp|cpu|soc|k10temp|tctl/', $type) === 1) {
                $named[] = $milli / 1000;
            }
        }

        foreach ($this->glob('/sys/class/hwmon/hwmon*/temp*_input') as $input) {
            $milli = $this->number($input);

            if ($milli !== null) {
                $any[] = $milli / 1000;
            }
        }

        $pick = $named !== [] ? max($named) : ($any !== [] ? max($any) : null);

        return $pick === null
            ? Reading::unavailable('temp.cpu_c', 'no_thermal_sensor')
            : Reading::measured('temp.cpu_c', round($pick, 1), '°C');
    }

    public function uptime(): Reading
    {
        $raw = $this->file('/proc/uptime');
        $seconds = $raw === null ? null : strtok(trim($raw), ' ');

        return is_string($seconds) && is_numeric($seconds)
            ? Reading::measured('host.uptime_s', Measure::of($seconds), 's')
            : Reading::unavailable('host.uptime_s', 'proc_unreadable');
    }

    /**
     * The operating system as the machine names it (`/etc/os-release`) and its kernel — for "software and versions".
     * ⓘ Only what it is; whether an update waits needs root ([[sec.os_updates]]) and is said there.
     */
    public function os(): Reading
    {
        $release = $this->file('/etc/os-release');
        $name = $release !== null && preg_match('/^PRETTY_NAME="?([^"\n]+)"?$/m', $release, $m) === 1 ? trim($m[1]) : null;
        $kernel = $this->file('/proc/sys/kernel/osrelease');
        $kernel = $kernel === null ? null : trim($kernel);

        return $name === null && $kernel === null
            ? Reading::unavailable('host.os', 'os_unreadable')
            : Reading::fact('host.os', Reading::INFO, ['name' => $name, 'kernel' => $kernel]);
    }

    /**
     * ⭐ Every real disk on its own row — found, not listed by hand; a new disk shows up by itself.
     *
     * @return list<Reading>
     */
    public function disks(): array
    {
        $mounts = $this->file('/proc/mounts');
        $seen = [];
        $out = [];

        foreach ($mounts === null ? [] : explode("\n", $mounts) as $line) {
            $cols = preg_split('/\s+/', trim($line)) ?: [];

            if (count($cols) < 3 || ! str_starts_with($cols[0], '/dev/') || ! in_array(strtolower($cols[2]), self::REAL_FS, true)) {
                continue;
            }

            $device = $cols[0];
            $path = str_replace('\\040', ' ', $cols[1]);

            if (isset($seen[$device])) {
                continue;
            }

            $seen[$device] = true;
            array_push($out, ...$this->spaceOf($path, $path, ['device' => $device, 'fs' => strtolower($cols[2])]));
        }

        if ($out === []) {
            /* ⓘ No mount table to read (CageFS, Windows, macOS) — the disk ABOS itself sits on is still measurable */
            $out = $this->spaceOf(base_path(), 'app', ['device' => null, 'fs' => null]);
        }

        return $out === [] ? [Reading::unavailable('disk.used_bytes', 'disk_unreadable')] : $out;
    }

    /**
     * @param  array<string, mixed>  $detail
     * @return list<Reading>
     */
    private function spaceOf(string $path, string $subject, array $detail): array
    {
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);

        if (! is_float($total) || ! is_float($free) || $total <= 0) {
            return [];
        }

        return [
            Reading::measured('disk.used_bytes', $total - $free, 'B', $subject, $detail + ['path' => $path]),
            Reading::measured('disk.total_bytes', $total, 'B', $subject, $detail + ['path' => $path]),
        ];
    }

    /**
     * @return list<Reading>
     */
    public function network(): array
    {
        $raw = $this->file('/proc/net/dev');
        $rx = 0.0;
        $tx = 0.0;
        $nics = 0;

        foreach ($raw === null ? [] : explode("\n", $raw) as $line) {
            if (preg_match('/^\s*([^:\s]+):\s*(.+)$/', $line, $m) !== 1 || $m[1] === 'lo') {
                continue;
            }

            $cols = preg_split('/\s+/', trim($m[2])) ?: [];

            if (count($cols) < 9) {
                continue;
            }

            $rx += Measure::of($cols[0]);
            $tx += Measure::of($cols[8]);
            $nics++;
        }

        /* ⓘ CageFS shows the cards with zero bytes — zero on every card is "not shown", not "silent network" */
        if ($nics === 0 || ($rx === 0.0 && $tx === 0.0)) {
            return [Reading::unavailable('net.in_mbps', 'no_nic_counters'), Reading::unavailable('net.out_mbps', 'no_nic_counters')];
        }

        return [
            Reading::measured('net.rx_total', $rx, 'B', '', ['rate_of' => 'net.in_mbps', 'factor' => 8 / 1_000_000, 'rate_unit' => 'Mbps']),
            Reading::measured('net.tx_total', $tx, 'B', '', ['rate_of' => 'net.out_mbps', 'factor' => 8 / 1_000_000, 'rate_unit' => 'Mbps']),
        ];
    }

    /**
     * @return list<Reading>
     */
    public function diskIo(): array
    {
        $raw = $this->file('/proc/diskstats');

        if ($raw === null) {
            return [Reading::unavailable('io.read_mbs', 'diskstats_denied'), Reading::unavailable('io.write_mbs', 'diskstats_denied')];
        }

        $read = 0.0;
        $written = 0.0;

        foreach (explode("\n", $raw) as $line) {
            $cols = preg_split('/\s+/', trim($line)) ?: [];

            if (count($cols) < 10 || preg_match(self::WHOLE_DISK, $cols[2]) !== 1) {
                continue;
            }

            $read += Measure::of($cols[5]) * 512;
            $written += Measure::of($cols[9]) * 512;
        }

        return [
            Reading::measured('io.read_total', $read, 'B', '', ['rate_of' => 'io.read_mbs', 'factor' => 1 / 1_000_000, 'rate_unit' => 'MB/s']),
            Reading::measured('io.write_total', $written, 'B', '', ['rate_of' => 'io.write_mbs', 'factor' => 1 / 1_000_000, 'rate_unit' => 'MB/s']),
        ];
    }

    /**
     * @return array{total: float, idle: float}|null
     */
    private function cpuTicks(): ?array
    {
        $stat = $this->file('/proc/stat');

        if ($stat === null || preg_match('/^cpu\s+(.+)$/m', $stat, $m) !== 1) {
            return null;
        }

        $ticks = array_map('floatval', preg_split('/\s+/', trim($m[1])) ?: []);

        if (count($ticks) < 4) {
            return null;
        }

        /* user nice system idle iowait irq softirq steal — idle and iowait are both "not working" */
        return ['total' => array_sum(array_slice($ticks, 0, 8)), 'idle' => $ticks[3] + ($ticks[4] ?? 0.0)];
    }

    private function file(string $path): ?string
    {
        $raw = $this->rawFile($this->root.$path);

        return $raw === null || trim($raw) === '' ? null : $raw;
    }

    private function rawFile(string $fullPath): ?string
    {
        if (! @is_file($fullPath) || ! @is_readable($fullPath)) {
            return null;
        }

        $raw = @file_get_contents($fullPath);

        return is_string($raw) ? $raw : null;
    }

    private function number(string $fullPath): ?float
    {
        $raw = $this->rawFile($fullPath);

        return $raw !== null && is_numeric(trim($raw)) ? Measure::of(trim($raw)) : null;
    }

    /**
     * @return list<string>
     */
    private function glob(string $pattern): array
    {
        return @glob($this->root.$pattern) ?: [];
    }
}
