<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch\Drivers;

use App\Modules\SystemAdmin\ServerWatch\HostSpec;

/**
 * Which driver reads a host — the host's settings row decides ([[HostSpec::$driver]]), nothing is sniffed.
 */
final class Drivers
{
    public function for(HostSpec $host): HostDriver
    {
        return match ($host->driver) {
            'cpanel' => app(CpanelDriver::class),
            'prometheus' => app(PrometheusDriver::class),
            default => app(ProcDriver::class),
        };
    }
}
