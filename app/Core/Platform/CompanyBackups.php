<?php

declare(strict_types=1);

namespace App\Core\Platform;

use App\Models\Company;
use Illuminate\Support\Carbon;

/**
 * ⭐ কোম্পানির নিজের ব্যাকআপ (মালিক, ১৬ ডিসেম্বর ২০২৬: "ইউজার কোম্পানির মালিকে ব্যাকআপ নিতে পারে … ঘন্টায় ঘন্টায় …
 *   প্রতিদিন পেন ড্রাইভে")। কেবল এই কোম্পানির সারি ([[CompanyExport]]) — এক সার্ভারে অনেক কোম্পানি, পুরো ডাটাবেস কারো হাতে যায় না।
 * ⓘ ফাইল থাকে storage/app/company-backups/{id}/; পুরনোগুলো ছাঁটা হয় — শেষ N ঘণ্টার সব, তার আগের দিনে একটা করে M দিন।
 */
final class CompanyBackups
{
    public static function dir(int $companyId): string
    {
        return storage_path('app/company-backups/'.$companyId);
    }

    /** @return list<array{name: string, size: int, at: Carbon}> নতুন আগে */
    public static function files(int $companyId): array
    {
        $out = [];
        foreach (glob(self::dir($companyId).'/*.zip') ?: [] as $path) {
            $out[] = ['name' => basename($path), 'size' => (int) filesize($path), 'at' => Carbon::createFromTimestamp((int) filemtime($path), config('app.timezone'))];
        }
        usort($out, fn ($a, $b) => $b['at'] <=> $a['at']);

        return $out;
    }

    /** ⛔ কেবল এই কোম্পানির ফোল্ডারের, নিরাপদ নামের ফাইল */
    public static function path(int $companyId, string $name): ?string
    {
        if (preg_match('/^[A-Za-z0-9_-]+\.zip$/', $name) !== 1) {
            return null;
        }
        $path = self::dir($companyId).'/'.$name;

        return is_file($path) ? $path : null;
    }

    /** @return array{file: string, tables: int, rows: int} */
    public static function make(Company $company): array
    {
        return app(CompanyExport::class)->run($company, self::dir((int) $company->id));
    }

    /** শেষ $keepHours ঘণ্টার সব রাখে; তার আগের প্রতি দিনের সবচেয়ে নতুনটা $keepDays দিন পর্যন্ত; বাকি মোছে */
    public static function prune(int $companyId, int $keepHours, int $keepDays): int
    {
        $gone = 0;
        $seenDay = [];
        foreach (self::files($companyId) as $f) {
            if ($f['at']->gte(now()->subHours(max(1, $keepHours)))) {
                continue;
            }
            $day = $f['at']->toDateString();
            if (! isset($seenDay[$day]) && $f['at']->gte(now()->subDays(max(1, $keepDays)))) {
                $seenDay[$day] = true;

                continue;
            }
            @unlink(self::dir($companyId).'/'.$f['name']) && $gone++;
        }

        return $gone;
    }
}
