<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Services\JobWorkflow;
use Illuminate\Console\Command;

/**
 * ⭐ সার্ভিসের ফাঁক ১৯৫ — আটকের শেষ দিন এলে কাজ নিজে ছাড়া পায়, প্রতিটা কোম্পানিতে ([[JobWorkflow::resumeHolds()]])।
 */
final class ServiceHoldResume extends Command
{
    protected $signature = 'service:hold-resume';

    protected $description = 'Release held repair jobs whose hold-until day has come, and tell the technician';

    public function handle(): int
    {
        $n = 0;
        foreach (Company::query()->where('is_active', true)->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$n): void {
                $n += app(JobWorkflow::class)->resumeHolds();
            });
        }
        $this->info("resumed: {$n}");

        return self::SUCCESS;
    }
}
