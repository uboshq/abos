<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch;

/**
 * Who is looking, and so what they see (owner, 7 Dec 2026).
 *
 * - `Platform` — super admin in every company of the install ([[WholeDatabaseAccess]]): every host, per-company use, the switches.
 * - `OwnServer` — a customer on their own server: their super admin, or the owner when the super admin allows it; read-only.
 * - `Shared` — a shared-hosting customer: never inside the server; only their own use, service level, last backup, their AI use.
 */
enum WatchLevel: string
{
    case Platform = 'platform';
    case OwnServer = 'own_server';
    case Shared = 'shared';
}
