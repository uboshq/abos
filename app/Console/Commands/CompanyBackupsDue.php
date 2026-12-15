<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Platform\CompanyBackups;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use Illuminate\Console\Command;

/**
 * ⭐ কোম্পানির নিজের ব্যাকআপ — প্রতি ঘণ্টায় চলে; "ঘণ্টায়" চালু হলে প্রতিবার, "দিনে" চালু হলে দিনের প্রথমবার; তারপর ছাঁটা
 *   ([[CompanyBackups]]; মালিক, ১৬ ডিসেম্বর ২০২৬)। বন্ধ কোম্পানি বাদ।
 */
final class CompanyBackupsDue extends Command
{
    protected $signature = 'abos:company-backups';

    protected $description = 'Hourly/daily backups each company asked for, then prune old ones';

    public function handle(): int
    {
        @ini_set('memory_limit', '512M');
        $made = 0;
        foreach (Company::query()->where(fn ($q) => $q->whereNull('platform_status')->orWhereNotIn('platform_status', ['closed']))->get() as $company) {
            try {
                $made += (int) CompanyContext::forCompany((int) $company->id, function () use ($company): int {
                    $s = app(SettingsService::class);
                    $s->flush();
                    $files = CompanyBackups::files((int) $company->id);
                    $hourly = (bool) $s->get('system.backup.company_hourly', false);
                    $daily = (bool) $s->get('system.backup.company_daily', true) && ($files === [] || ! $files[0]['at']->isToday());
                    $did = 0;
                    if ($hourly || $daily) {
                        CompanyBackups::make($company);
                        $did = 1;
                    }
                    CompanyBackups::prune((int) $company->id, (int) $s->get('system.backup.keep_hours', 24), (int) $s->get('system.backup.keep_days', 30));

                    return $did;
                });
            } catch (\Throwable $e) {
                report($e);
                $this->error($company->code.': '.$e->getMessage());
            }
        }
        $this->info("Company backups made: {$made}");

        return self::SUCCESS;
    }
}
