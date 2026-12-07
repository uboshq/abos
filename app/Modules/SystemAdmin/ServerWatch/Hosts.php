<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch;

use App\Core\Services\SettingsService;

/**
 * The watched servers, from the product-wide settings row `server.hosts`; each row picks its own driver.
 *
 * ⓘ A row that names an unknown driver or a bad code is skipped, not guessed. Only the first `self` row counts as this machine,
 *   because two "this machine" rows would show the same database and backups twice.
 */
final class Hosts
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @return list<HostSpec>
     */
    public function all(): array
    {
        $rows = $this->settings->get('server.hosts');
        $hosts = [];
        $seenSelf = false;
        $seenCodes = [];

        foreach (is_array($rows) ? $rows : [] as $row) {
            $host = is_array($row) ? HostSpec::fromRow($row) : null;

            if ($host === null || isset($seenCodes[$host->code])) {
                continue;
            }

            if ($host->self && $seenSelf) {
                $host = new HostSpec($host->code, $host->name, $host->driver, $host->url, false);
            }

            $seenSelf = $seenSelf || $host->self;
            $seenCodes[$host->code] = true;
            $hosts[] = $host;
        }

        return $hosts;
    }

    public function find(string $code): ?HostSpec
    {
        foreach ($this->all() as $host) {
            if ($host->code === $code) {
                return $host;
            }
        }

        return null;
    }

    public function self(): ?HostSpec
    {
        foreach ($this->all() as $host) {
            if ($host->self) {
                return $host;
            }
        }

        return null;
    }
}
