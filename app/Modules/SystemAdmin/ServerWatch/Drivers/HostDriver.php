<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch\Drivers;

use App\Modules\SystemAdmin\ServerWatch\HostSpec;
use App\Modules\SystemAdmin\ServerWatch\Reading;

/**
 * ⭐ One way to read a server's own body — CPU, memory, temperature, disks, network, disk I/O, containers, host security.
 *
 * ⛔ Read-only, always: no restart, no write, no docker.sock. Each key in [[HOST_KEYS]] comes back either measured or as
 *   [[Reading::unavailable()]] with the reason — a driver never leaves a key out silently and never makes a number up.
 */
interface HostDriver
{
    /**
     * The host keys every driver answers for (measured or unavailable).
     */
    public const HOST_KEYS = [
        'cpu.percent', 'cpu.model', 'cpu.cores', 'cpu.ghz', 'cpu.load1', 'cpu.load5', 'cpu.load15',
        'ram.used_bytes', 'ram.total_bytes', 'ram.swap_bytes',
        'temp.cpu_c', 'host.uptime_s', 'host.os',
        'disk.used_bytes',
        'net.in_mbps', 'net.out_mbps', 'io.read_mbs', 'io.write_mbs',
        'ctr.running',
        'sec.open_ports', 'sec.ssh_sessions', 'sec.os_updates', 'sec.smart',
    ];

    /**
     * @return list<Reading>
     */
    public function read(HostSpec $host): array;
}
