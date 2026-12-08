<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch;

/**
 * One watched server, as the settings row `server.hosts` names it.
 *
 * `driver` — `proc` (Linux /proc, read-only), `cpanel` (shared cPanel/CloudLinux: our own LVE limits through `uapi`),
 * `prometheus` (a host that already runs Prometheus, read-only over its HTTP API). ⛔ Never docker.sock.
 * `self` — the machine this ABOS runs on; only it carries the app's own readings (database, backups, certificates, logins).
 */
final class HostSpec
{
    public const DRIVERS = ['proc', 'cpanel', 'prometheus'];

    public function __construct(
        public readonly string $code,
        public readonly string $name,
        public readonly string $driver,
        public readonly string $url,
        public readonly bool $self,
    ) {}

    /**
     * @param  array<string, mixed>  $row
     */
    public static function fromRow(array $row): ?self
    {
        $code = trim((string) ($row['code'] ?? ''));
        $driver = trim((string) ($row['driver'] ?? ''));

        if ($code === '' || preg_match('/^[a-z0-9][a-z0-9_-]{0,39}$/', $code) !== 1 || ! in_array($driver, self::DRIVERS, true)) {
            return null;
        }

        return new self(
            code: $code,
            name: trim((string) ($row['name'] ?? '')),
            driver: $driver,
            url: rtrim(trim((string) ($row['url'] ?? '')), '/'),
            self: (bool) ($row['self'] ?? false),
        );
    }

    /**
     * @return array{code: string, name: string, driver: string, self: bool}
     */
    public function forScreen(): array
    {
        /* ⓘ An unnamed host is named in the reader's words ("this server"), never by its settings code (gate 8 Dec: chip read "this") */
        $name = $this->name !== '' ? $this->name : ($this->self ? (string) __('system_admin::server.ui.this_server') : $this->code);

        return ['code' => $this->code, 'name' => $name, 'driver' => $this->driver, 'self' => $this->self];
    }
}
