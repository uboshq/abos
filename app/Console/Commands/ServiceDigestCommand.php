<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Services\ServiceDigest;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩০ — মালিকের দৈনিক সার্ভিস সারাংশ SMS-এ, প্রতিটা কোম্পানিতে ([[ServiceDigest]])।
 */
final class ServiceDigestCommand extends Command
{
    protected $signature = 'service:digest {--date= : which day (Y-m-d); today if left out}';

    protected $description = 'Text the owner the day in service: in, out, revenue, profit, open, late, ready, come-backs';

    public function handle(): int
    {
        $day = Carbon::parse((string) ($this->option('date') ?: Carbon::today()->toDateString()));
        $n = 0;
        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$n, $day): void {
                if ((bool) app(\App\Core\Services\SettingsService::class)->get('service.enabled', false)) {
                    $n += app(ServiceDigest::class)->send($day);
                }
            });
        }
        $this->info("sent: {$n}");

        return self::SUCCESS;
    }
}
