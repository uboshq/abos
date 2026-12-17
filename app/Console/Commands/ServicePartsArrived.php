<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Services\JobParts;
use Illuminate\Console\Command;

/**
 * ⭐ সার্ভিসের ফাঁক ৮৩ — বিশেষ অর্ডারের মাল মজুদে এলে কাজ নিজে মেরামতে আর গ্রাহককে SMS, প্রতিটা কোম্পানিতে ([[JobParts::arrived()]])।
 */
final class ServicePartsArrived extends Command
{
    protected $signature = 'service:parts-arrived';

    protected $description = 'Move a job waiting on its special-order parts into repair once they are in stock, and tell the customer';

    public function handle(): int
    {
        $n = 0;
        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$n): void {
                $n += app(JobParts::class)->arrived();
            });
        }
        $this->info("arrived: {$n}");

        return self::SUCCESS;
    }
}
