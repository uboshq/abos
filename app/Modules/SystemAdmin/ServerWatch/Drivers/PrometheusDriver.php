<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch\Drivers;

use App\Modules\SystemAdmin\ServerWatch\HostSpec;
use App\Modules\SystemAdmin\ServerWatch\Measure;
use App\Modules\SystemAdmin\ServerWatch\Reading;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * ⭐ A host that already runs Prometheus (node_exporter, cAdvisor, smartctl_exporter) — read-only, over its HTTP query API.
 *
 * ⓘ The Mac mini will get one shared Prometheus from NEXUS (7 Dec 2026); ABOS puts no collector of its own there. Until it
 *   answers, every key is unavailable with `prometheus_unreachable` — the screen says so, it never fills the gap.
 * ⓘ A series the exporters do not publish (no cAdvisor, no smartctl) is `prometheus_no_series`, per key.
 */
final class PrometheusDriver implements HostDriver
{
    private const DISK_FS = 'fstype!~"tmpfs|overlay|squashfs|devtmpfs|autofs|nsfs|ramfs|fuse.*|nfs.*"';

    private const NIC = 'device!~"lo|veth.*|docker.*|br-.*|virbr.*|utun.*|bridge.*"';

    private ?string $url = null;

    private bool $reachable = true;

    public function read(HostSpec $host): array
    {
        $this->url = $host->url;
        $this->reachable = $host->url !== '';

        if (! $this->reachable) {
            return $this->allUnavailable('prometheus_not_set');
        }

        $out = [];
        $out[] = $cpu = $this->one('cpu.percent', '100 * (1 - avg(rate(node_cpu_seconds_total{mode="idle"}[5m])))', '%', 1);

        /* ⓘ The first question tells whether Prometheus answers at all — no need to ask twenty more */
        if ($cpu->reason === 'prometheus_unreachable') {
            return $this->allUnavailable('prometheus_unreachable');
        }

        $model = $this->query('node_cpu_info');
        $name = is_array($model) && isset($model[0]['metric']['model_name']) ? (string) $model[0]['metric']['model_name'] : '';
        $out[] = $name !== '' ? Reading::fact('cpu.model', Reading::INFO, ['text' => $name]) : Reading::unavailable('cpu.model', 'prometheus_no_series');
        $out[] = $this->one('cpu.cores', 'count(count by (cpu) (node_cpu_seconds_total))', null, 0);
        $out[] = $this->one('cpu.ghz', 'avg(node_cpu_scaling_frequency_hertz) / 1e9', 'GHz', 2);
        $out[] = $this->one('cpu.load1', 'node_load1', null, 2);
        $out[] = $this->one('cpu.load5', 'node_load5', null, 2);
        $out[] = $this->one('cpu.load15', 'node_load15', null, 2);
        $out[] = $this->one('ram.used_bytes', 'node_memory_MemTotal_bytes - node_memory_MemAvailable_bytes', 'B', 0);
        $out[] = $this->one('ram.total_bytes', 'node_memory_MemTotal_bytes', 'B', 0);
        $out[] = $this->one('ram.swap_bytes', 'node_memory_SwapTotal_bytes - node_memory_SwapFree_bytes', 'B', 0);

        $temp = $this->one('temp.cpu_c', 'max(node_hwmon_temp_celsius)', '°C', 1);
        $out[] = $temp->isAvailable() ? $temp : $this->one('temp.cpu_c', 'max(node_thermal_zone_temp)', '°C', 1);

        $out[] = $this->one('host.uptime_s', 'time() - node_boot_time_seconds', 's', 0);
        array_push($out, ...$this->disks());
        $out[] = $this->one('net.in_mbps', 'sum(rate(node_network_receive_bytes_total{'.self::NIC.'}[5m])) * 8 / 1e6', 'Mbps', 2);
        $out[] = $this->one('net.out_mbps', 'sum(rate(node_network_transmit_bytes_total{'.self::NIC.'}[5m])) * 8 / 1e6', 'Mbps', 2);
        $out[] = $this->one('io.read_mbs', 'sum(rate(node_disk_read_bytes_total[5m])) / 1e6', 'MB/s', 2);
        $out[] = $this->one('io.write_mbs', 'sum(rate(node_disk_written_bytes_total[5m])) / 1e6', 'MB/s', 2);
        array_push($out, ...$this->containers());

        foreach (['sec.open_ports', 'sec.ssh_sessions', 'sec.os_updates'] as $key) {
            $out[] = Reading::unavailable($key, 'not_in_prometheus');
        }

        $smart = $this->query('smartctl_device_smart_status');
        $out[] = is_array($smart) && $smart !== []
            ? Reading::fact('sec.smart', min(array_map(fn (array $r) => Measure::of($r['value']), $smart)) >= 1 ? Reading::OK : Reading::BAD,
                ['disks' => count($smart)])
            : Reading::unavailable('sec.smart', 'prometheus_no_series');

        /* ⓘ The OS and kernel are labels on node_exporter's info series (`node_os_info`, `node_uname_info`), not numbers */
        $os = $this->query('node_os_info')[0]['metric'] ?? [];
        $uname = $this->query('node_uname_info')[0]['metric'] ?? [];
        $name = is_string($os['pretty_name'] ?? null) ? $os['pretty_name'] : (is_string($uname['sysname'] ?? null) ? $uname['sysname'] : null);
        $kernel = is_string($uname['release'] ?? null) ? $uname['release'] : null;
        $out[] = $name === null && $kernel === null
            ? Reading::unavailable('host.os', 'prometheus_no_series')
            : Reading::fact('host.os', Reading::INFO, ['name' => $name, 'kernel' => $kernel]);

        return $out;
    }

    /**
     * @return list<Reading>
     */
    private function disks(): array
    {
        $size = $this->query('node_filesystem_size_bytes{'.self::DISK_FS.'}');
        $avail = $this->query('node_filesystem_avail_bytes{'.self::DISK_FS.'}');

        if (! is_array($size) || $size === [] || ! is_array($avail)) {
            return [Reading::unavailable('disk.used_bytes', 'prometheus_no_series')];
        }

        $free = [];

        foreach ($avail as $row) {
            $free[(string) ($row['metric']['mountpoint'] ?? '')] = Measure::of($row['value']);
        }

        $out = [];
        $seen = [];

        foreach ($size as $row) {
            $mount = (string) ($row['metric']['mountpoint'] ?? '');
            $device = (string) ($row['metric']['device'] ?? $mount);

            if ($mount === '' || isset($seen[$device]) || ! isset($free[$mount]) || Measure::of($row['value']) <= 0) {
                continue;
            }

            $seen[$device] = true;
            $total = Measure::of($row['value']);
            $detail = ['device' => $device, 'fs' => $row['metric']['fstype'] ?? null, 'path' => $mount];
            $out[] = Reading::measured('disk.used_bytes', $total - $free[$mount], 'B', $mount, $detail);
            $out[] = Reading::measured('disk.total_bytes', $total, 'B', $mount, $detail);
        }

        return $out === [] ? [Reading::unavailable('disk.used_bytes', 'prometheus_no_series')] : $out;
    }

    /**
     * @return list<Reading>
     */
    private function containers(): array
    {
        $memory = $this->query('container_memory_usage_bytes{name!=""}');

        if (! is_array($memory) || $memory === []) {
            return [Reading::unavailable('ctr.running', 'no_cadvisor')];
        }

        $limit = [];

        foreach ($this->query('container_spec_memory_limit_bytes{name!=""}') ?? [] as $row) {
            $limit[(string) ($row['metric']['name'] ?? '')] = Measure::of($row['value']);
        }

        $cpu = [];

        foreach ($this->query('sum by (name) (rate(container_cpu_usage_seconds_total{name!=""}[5m])) * 100') ?? [] as $row) {
            $cpu[(string) ($row['metric']['name'] ?? '')] = Measure::of($row['value']);
        }

        $out = [Reading::measured('ctr.running', Measure::of(count($memory)))];

        foreach ($memory as $row) {
            $name = (string) ($row['metric']['name'] ?? '');
            $detail = ['limit_bytes' => ($limit[$name] ?? 0) > 0 ? $limit[$name] : null, 'image' => $row['metric']['image'] ?? null];
            $out[] = Reading::measured('ctr.mem_bytes', Measure::of($row['value']), 'B', $name, $detail);

            if (isset($cpu[$name])) {
                $out[] = Reading::measured('ctr.cpu_percent', round($cpu[$name], 1), '%', $name);
            }
        }

        return $out;
    }

    private function one(string $key, string $query, ?string $unit, int $decimals): Reading
    {
        $rows = $this->query($query);

        if ($rows === null) {
            return Reading::unavailable($key, 'prometheus_unreachable');
        }

        return $rows === [] || ! is_finite(Measure::of($rows[0]['value']))
            ? Reading::unavailable($key, 'prometheus_no_series')
            : Reading::measured($key, round(Measure::of($rows[0]['value']), $decimals), $unit);
    }

    /**
     * @return list<array{metric: array<string, string>, value: string}>|null  null = Prometheus did not answer
     */
    private function query(string $query): ?array
    {
        if (! $this->reachable || $this->url === null) {
            return null;
        }

        try {
            $response = Http::timeout(5)->acceptJson()->get($this->url.'/api/v1/query', ['query' => $query]);
        } catch (Throwable) {
            $this->reachable = false;

            return null;
        }

        if (! $response->successful() || $response->json('status') !== 'success') {
            if ($response->status() >= 500 || $response->status() === 0) {
                $this->reachable = false;

                return null;
            }

            return [];
        }

        $out = [];

        foreach ((array) $response->json('data.result', []) as $row) {
            if (is_array($row) && isset($row['value'][1])) {
                $out[] = ['metric' => (array) ($row['metric'] ?? []), 'value' => (string) $row['value'][1]];
            }
        }

        return $out;
    }

    /**
     * @return list<Reading>
     */
    private function allUnavailable(string $reason): array
    {
        return array_map(fn (string $key) => Reading::unavailable($key, $reason), self::HOST_KEYS);
    }
}
