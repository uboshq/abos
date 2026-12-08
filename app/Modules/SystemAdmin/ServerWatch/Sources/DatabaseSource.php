<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\ServerWatch\Sources;

use App\Modules\SystemAdmin\ServerWatch\HostSpec;
use App\Modules\SystemAdmin\ServerWatch\Measure;
use App\Modules\SystemAdmin\ServerWatch\Reading;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * ⭐ The database — its size, the server's connections, cache, slow queries, lock waits, and whether every migration ran.
 *
 * ── ⚠️ On shared hosting the database server is everyone's ─────────────────────────
 * `SHOW GLOBAL STATUS` on EBN is the one MariaDB all accounts share (123 connections on 7 Dec — not ours). The figures are
 * real but the server's; they carry `scope: shared_server` so the screen says so. Our own size is our own schema only.
 *
 * ⓘ These are status reads, not table reads — no company row is touched (EveryRawQueryNamesItsCompanyTest::DECLARED).
 */
final class DatabaseSource implements AppSource
{
    private const STATUS = [
        'Threads_connected', 'Max_used_connections', 'Slow_queries', 'Uptime',
        'Innodb_buffer_pool_read_requests', 'Innodb_buffer_pool_reads', 'Innodb_row_lock_current_waits',
    ];

    public function read(HostSpec $self): array
    {
        $driver = DB::connection()->getDriverName();

        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return [Reading::unavailable('db.version', 'not_mysql', '', ['driver' => $driver])];
        }

        $scope = $self->driver === 'cpanel' ? 'shared_server' : 'server';
        $schema = (string) DB::connection()->getDatabaseName();
        $out = [];

        try {
            $version = DB::select('SELECT VERSION() AS v');
            $out[] = Reading::fact('db.version', Reading::INFO, ['text' => (string) ($version[0]->v ?? '')]);

            $size = DB::select('SELECT COALESCE(SUM(data_length + index_length), 0) AS bytes FROM information_schema.tables WHERE table_schema = ?', [$schema]);
            $out[] = Reading::measured('db.size_bytes', Measure::of(($size[0]->bytes ?? 0)), 'B', $schema);

            $status = [];

            foreach (DB::select('SHOW GLOBAL STATUS WHERE Variable_name IN ('.implode(',', array_fill(0, count(self::STATUS), '?')).')', self::STATUS) as $row) {
                $status[(string) $row->Variable_name] = Measure::of($row->Value);
            }

            $max = DB::select("SHOW VARIABLES LIKE 'max_connections'");
            $limit = isset($max[0]->Value) ? Measure::of($max[0]->Value) : null;
        } catch (Throwable $e) {
            return [...$out, Reading::unavailable('db.connections', 'db_status_denied', '', ['error' => mb_substr($e->getMessage(), 0, 160)])];
        }

        if (isset($status['Threads_connected'])) {
            $out[] = Reading::measured('db.connections', $status['Threads_connected'], null, '', ['scope' => $scope, 'limit' => $limit, 'peak' => $status['Max_used_connections'] ?? null]);
        }

        if (($status['Innodb_buffer_pool_read_requests'] ?? 0) > 0) {
            $out[] = Reading::measured('db.cache_hit_pct',
                round(100 * (1 - ($status['Innodb_buffer_pool_reads'] ?? 0) / $status['Innodb_buffer_pool_read_requests']), 2), '%', '', ['scope' => $scope]);
        }

        if (isset($status['Slow_queries'])) {
            $out[] = Reading::measured('db.slow_total', $status['Slow_queries'], null, '', ['scope' => $scope, 'rate_of' => 'db.slow_per_hour', 'factor' => 3600, 'rate_unit' => '/h']);
        }

        if (isset($status['Innodb_row_lock_current_waits'])) {
            $out[] = Reading::measured('db.lock_waits', $status['Innodb_row_lock_current_waits'], null, '', ['scope' => $scope]);
        }

        $out[] = $this->migrations();

        return $out;
    }

    /**
     * ⓘ Every migration file the app knows (its own folder and every module's) against what the database says ran.
     */
    private function migrations(): Reading
    {
        try {
            /** @var \Illuminate\Database\Migrations\Migrator $migrator */
            $migrator = app('migrator');

            if (! $migrator->repositoryExists()) {
                return Reading::fact('db.migrations_pending', Reading::BAD, ['ran' => 0], '', null, null, 'no_migration_table');
            }

            $files = array_keys($migrator->getMigrationFiles([database_path('migrations'), ...$migrator->paths()]));
            $ran = $migrator->getRepository()->getRan();
            $pending = array_values(array_diff($files, $ran));

            return Reading::fact('db.migrations_pending', $pending === [] ? Reading::OK : Reading::BAD,
                ['files' => count($files), 'ran' => count($ran), 'first_pending' => $pending[0] ?? null], '', Measure::of(count($pending)));
        } catch (Throwable) {
            return Reading::unavailable('db.migrations_pending', 'db_status_denied');
        }
    }
}
