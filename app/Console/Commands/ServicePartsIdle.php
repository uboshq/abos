<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Services\JobParts;
use Illuminate\Console\Command;

/**
 * ⭐ সার্ভিসের ফাঁক ১২৮ — অলস কাজের ধরা যন্ত্রাংশ তাকে ফেরানো, প্রতিটা কোম্পানিতে ([[JobParts::releaseIdle()]])।
 */
final class ServicePartsIdle extends Command
{
    protected $signature = 'service:parts-idle';

    protected $description = 'Put back on the shelf the parts held by a job that has sat on hold or waiting for parts too long';

    public function handle(): int
    {
        $n = 0;
        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$n): void {
                $n += app(JobParts::class)->releaseIdle();
            });
        }
        $this->info("released: {$n}");

        return self::SUCCESS;
    }
}
