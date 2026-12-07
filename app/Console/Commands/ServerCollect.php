<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\SystemAdmin\ServerWatch\Collector;
use Illuminate\Console\Command;

/**
 * ⭐ The server watch's one run — every five minutes from the scheduler (owner, 7 Dec 2026; `docs/server-facts-7-dec.md`).
 *
 * ⓘ Runs from the scheduler on purpose: on shared hosting only the cron line has `proc_open` (`-d disable_functions=`), which
 *   the cPanel driver needs for `uapi`. A web request never collects.
 * ⛔ Read-only towards every server; it writes only its own rows.
 */
class ServerCollect extends Command
{
    protected $signature = 'abos:server-collect';

    protected $description = 'Read every watched server (read-only) and keep the readings for the server dashboard';

    public function handle(Collector $collector): int
    {
        foreach ($collector->run() as $host => $rows) {
            $this->line("{$host}: {$rows}");
        }

        return self::SUCCESS;
    }
}
