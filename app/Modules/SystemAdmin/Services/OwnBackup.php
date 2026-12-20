<?php

declare(strict_types=1);

namespace App\Modules\SystemAdmin\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use ZipArchive;

/**
 * ⭐ গ্রাহকের নিজের ব্যাকআপ — কেবল নিজের কোম্পানির ডেটা, একটা ZIP-এ (মালিক, ২১ ডিসেম্বর ২০২৬: "তারা সিস্টেম অ্যাডমিনে একটা ব্যাকআপের
 * ব্যবস্থা রাখো … ঘন্টায় ঘন্টায় তার নিজের পিসিতে … পেন ড্রাইভে")।
 *
 * <p>যা যায়: যে টেবিলে `company_id` আছে তার এই কোম্পানির সারি; আর যে টেবিলে নেই কিন্তু এমন টেবিলের দিকে বিদেশি-চাবি আছে
 *   (বিলের লাইন, মজুদের সারি …) তার সেই সারিগুলো — প্রতি টেবিল একটা JSON-লাইনের ফাইল, সাথে `manifest.json`।
 * ⛔ যা যায় না: পাসওয়ার্ড, টোকেন, গোপন চাবি, PIN-এর ঘর ([[SKIP_COLUMNS]]); সেশন, কিউ, ক্যাশের টেবিল ([[SKIP_TABLES]])।
 * ⓘ এটা পড়ার কাজ — কিছুই লেখে না, কেবল "শেষ কবে নেওয়া" ([[markTaken()]])।
 */
final class OwnBackup
{
    public const TAKEN = 'backup.own_last_at';

    public const AGENT = 'backup.own_agent';

    /** @var list<string> */
    public const SKIP_COLUMNS = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'api_token', 'secret',
        'token', 'token_hash', 'pin', 'pin_hash', 'otp', 'otp_hash', 'key_hash', 'secret_hash', 'private_key'];

    /** @var list<string> */
    public const SKIP_TABLES = ['sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'job_batches', 'password_reset_tokens',
        'personal_access_tokens', 'migrations', 'telescope_entries', 'telescope_entries_tags', 'telescope_monitoring'];

    /** ZIP বানিয়ে তার পথ ফেরত — ডাকার পরে ফাইলটা মুছে ফেলা ডাকনেওয়ালার কাজ */
    public function zip(int $companyId): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('zip extension missing');
        }

        $db = DB::getDatabaseName();
        $columns = collect(DB::select('SELECT TABLE_NAME t, COLUMN_NAME c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ?', [$db]))
            ->groupBy('t')->map(fn ($rows) => $rows->pluck('c')->all());

        $direct = $columns->filter(fn (array $cols, string $t) => in_array('company_id', $cols, true) && ! in_array($t, self::SKIP_TABLES, true))->keys()->all();

        $links = collect(DB::select('SELECT TABLE_NAME t, COLUMN_NAME c, REFERENCED_TABLE_NAME p, REFERENCED_COLUMN_NAME pc
            FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = ? AND REFERENCED_TABLE_NAME IS NOT NULL', [$db]))
            ->filter(fn ($k) => in_array($k->p, $direct, true) && ! in_array($k->t, $direct, true) && ! in_array($k->t, self::SKIP_TABLES, true))
            ->groupBy('t');

        $dir = storage_path('app/own-backup/'.$companyId.'-'.bin2hex(random_bytes(6)));
        @mkdir($dir, 0700, true);
        $counts = [];

        foreach ($direct as $table) {
            $counts[$table] = $this->dump($dir, $table, DB::table($table)->where($table.'.company_id', $companyId));
        }

        foreach ($links as $table => $keys) {
            // ⓘ প্রথম চাবিটাই যথেষ্ট — লাইন তার মাথার কাগজ ধরে এই কোম্পানির
            $k = $keys->first();
            $counts[$table] = $this->dump($dir, $table, DB::table($table)->whereIn($table.'.'.$k->c,
                DB::table($k->p)->select($k->pc)->where($k->p.'.company_id', $companyId)));
        }

        $company = DB::table('companies')->where('id', $companyId)->first(['code', 'name_en']);
        file_put_contents($dir.'/manifest.json', json_encode([
            'company' => ['code' => $company->code ?? '', 'name' => $company->name_en ?? ''],
            'taken_at' => now()->toIso8601String(),
            'tables' => array_filter($counts),
            'note' => 'One JSON object per line per table. Passwords, tokens and secrets are left out.',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        $zipPath = $dir.'.zip';
        $zip = new ZipArchive;
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach (glob($dir.'/*') ?: [] as $file) {
            $zip->addFile($file, basename($file));
        }
        $zip->close();

        foreach (glob($dir.'/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($dir);

        return $zipPath;
    }

    /** "শেষ কবে নেওয়া" — কোম্পানির সেটিং */
    public function markTaken(int $companyId, string $how): void
    {
        CompanyContext::forCompany($companyId, fn () => app(SettingsService::class)->set(self::TAKEN, ['at' => now()->toIso8601String(), 'how' => $how]));
    }

    public function lastTaken(): ?Carbon
    {
        $v = app(SettingsService::class)->get(self::TAKEN);
        $v = is_string($v) ? json_decode($v, true) : $v;

        return is_array($v) && ! empty($v['at']) ? Carbon::parse((string) $v['at']) : null;
    }

    /** @param \Illuminate\Database\Query\Builder $query */
    private function dump(string $dir, string $table, $query): int
    {
        $n = 0;
        $fh = fopen($dir.'/'.$table.'.jsonl', 'wb');
        foreach ($query->cursor() as $row) {
            $row = (array) $row;
            // ⛔ সেটিংসের গোপন সারি (মেইলের পাসওয়ার্ড, চাবি, এই ব্যাকআপের নিজের লিংক) — নাম দেখে বাদ
            if ($table === 'settings' && preg_match('/password|secret|token|api_key|private|own_agent/i', (string) ($row['key'] ?? '')) === 1) {
                continue;
            }
            // ⛔ অডিটে গোপন ঘরের বদল — মান দুটো খালি (ঘরের নাম থাকে, কে কবে বদলেছে তা থাকে)
            if (isset($row['field']) && preg_match('/password|secret|token|recovery|pin/i', (string) $row['field']) === 1) {
                foreach (['old_value', 'new_value', 'before', 'after'] as $c) {
                    if (array_key_exists($c, $row)) {
                        $row[$c] = null;
                    }
                }
            }
            foreach (self::SKIP_COLUMNS as $c) {
                unset($row[$c]);
            }
            // ⛔ নামে গোপন শোনায় এমন সব ঘর — দুই-ধাপ লগইনের চাবি (mfa_secret), রিকভারি কোড, মেইল-বদলের টোকেন … (ডেমোতে ধরা পড়ল)
            foreach (array_keys($row) as $c) {
                if (preg_match('/password|secret|token|recovery|pin_hash|api_key|private_key/i', (string) $c) === 1) {
                    unset($row[$c]);
                }
            }
            fwrite($fh, json_encode($row, JSON_UNESCAPED_UNICODE)."\n");
            $n++;
        }
        fclose($fh);
        if ($n === 0) {
            @unlink($dir.'/'.$table.'.jsonl');
        }

        return $n;
    }
}
