<?php

declare(strict_types=1);

namespace App\Core\Platform;

use App\Core\Support\SpreadsheetCell;
use App\Models\Company;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ZipArchive;

/**
 * ⭐ বিদায় ও পূর্ণ রপ্তানি — একটা কোম্পানির সব সারি (যে টেবিলে company_id আছে) টেবিল-প্রতি CSV, এক zip-এ
 * (পরিকল্পনা ধাপ B, ১৫ ডিসেম্বর ২০২৬; GDPR/ডেটা ফেরতের মান)। ⓘ গোপন ঘর (পাসওয়ার্ড, চাবি, দুই ধাপ) বাদ।
 * ⓘ ফাইল storage/app/private/platform-exports-এ — ওয়েব থেকে সরাসরি খোলা যায় না, কেবল প্ল্যাটফর্মের নামানো-পথে।
 */
final class CompanyExport
{
    private const SECRET = ['password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes', 'token', 'secret', 'api_key', 'two_factor_secret'];

    public static function dir(): string
    {
        return storage_path('app/private/platform-exports');
    }

    /** @return array{file: string, tables: int, rows: int} */
    public function run(Company $company, ?string $dir = null): array
    {
        @set_time_limit(600);
        // ⓘ $dir — কোম্পানির নিজের ব্যাকআপ আলাদা ফোল্ডারে ([[CompanyBackups]]); না দিলে প্ল্যাটফর্মের বিদায়-রপ্তানির ফোল্ডার
        $dir ??= self::dir();
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }
        $name = preg_replace('/[^A-Za-z0-9_-]/', '', (string) $company->code).'-'.now()->format('Ymd-His').'.zip';
        $path = $dir.'/'.$name;

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $tables = 0;
        $rows = 0;
        // ⓘ প্রতি টেবিল নিজের অস্থায়ী ফাইলে, ZIP পড়ে বন্ধের সময় — আগে পুরো টেবিল মেমরিতে জমত, বড় কোম্পানিতে মেমরি ফুরাত
        $temps = [];

        foreach ($this->tablesWithCompany() as $table) {
            $cols = array_values(array_diff(Schema::getColumnListing($table), self::SECRET));
            $tmpPath = (string) tempnam(sys_get_temp_dir(), 'cexp');
            $tmp = fopen($tmpPath, 'w+');
            fwrite($tmp, "\xEF\xBB\xBF");
            fputcsv($tmp, $cols);
            $n = 0;
            DB::table($table)->where('company_id', $company->id)->orderBy($cols[0])->select($cols)
                ->chunk(2000, function ($chunk) use ($tmp, &$n): void {
                    foreach ($chunk as $row) {
                        fputcsv($tmp, SpreadsheetCell::row(array_map(fn ($v) => is_scalar($v) || $v === null ? $v : json_encode($v), (array) $row)));
                        $n++;
                    }
                });
            fclose($tmp);
            if ($n > 0) {
                $zip->addFile($tmpPath, $table.'.csv');
                $temps[] = $tmpPath;
                $tables++;
                $rows += $n;
            } else {
                @unlink($tmpPath);
            }
        }
        $company_row = (array) DB::table('companies')->where('id', $company->id)->first();
        $zip->addFromString('company.json', (string) json_encode($company_row, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        $zip->addFromString('README.txt', "Export of {$company->code} at ".now()->toIso8601String()."\nOne CSV per table (UTF-8 with BOM). Secrets removed.\n");
        $zip->close();
        foreach ($temps as $t) {
            @unlink($t);
        }

        return ['file' => $name, 'tables' => $tables, 'rows' => $rows];
    }

    /** @return list<string> */
    private function tablesWithCompany(): array
    {
        $out = [];
        foreach (Schema::getTables() as $t) {
            $name = (string) ($t['name'] ?? '');
            if ($name === '' || in_array($name, ['companies', 'sessions', 'jobs', 'failed_jobs', 'cache', 'cache_locks', 'password_reset_tokens'], true)) {
                continue;
            }
            if (Schema::hasColumn($name, 'company_id')) {
                $out[] = $name;
            }
        }
        sort($out);

        return $out;
    }
}
