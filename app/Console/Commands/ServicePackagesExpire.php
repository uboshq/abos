<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Services\PackageDesk;
use Illuminate\Console\Command;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৯ — মেয়াদ পেরোনো প্যাকেজের বাকি দায় অন্যান্য আয়ে ([[PackageDesk::expireDue()]])।
 * ⓘ সার্ভিসের পর্দা বন্ধ থাকলেও চলে — খাতার দায় পর্দার সুইচে ঝুলে থাকে না।
 */
final class ServicePackagesExpire extends Command
{
    protected $signature = 'service:packages-expire';

    protected $description = 'Close prepaid service packages past their end date: what is left of the advance becomes other income';

    public function handle(): int
    {
        $closed = 0;
        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$closed): void {
                $closed += app(PackageDesk::class)->expireDue();
            });
        }
        $this->info("closed: {$closed}");

        return self::SUCCESS;
    }
}
