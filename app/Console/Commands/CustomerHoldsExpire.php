<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Sales\Services\CustomerHolds;
use Illuminate\Console\Command;

/**
 * ⭐ দিন পেরোনো "মজুদ ধরে রাখা" মুক্ত — প্রতিটা কোম্পানিতে আলাদা ([[CustomerHolds::releaseExpired()]]; মালিক, MRG, ২০ ডিসেম্বর ২০২৬)।
 * ⓘ কাউকে কিছু পাঠায় না; কেবল মজুদের খাতায় আটকানো ফেরে আর সারিটা "মেয়াদ শেষ" হয়।
 */
final class CustomerHoldsExpire extends Command
{
    protected $signature = 'sales:customer-holds-expire';

    protected $description = 'Release stock kept for a customer once its keep-until day has passed, company by company';

    public function handle(): int
    {
        $n = 0;
        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$n): void {
                $n += app(CustomerHolds::class)->releaseExpired();
            });
        }
        $this->info("released: {$n}");

        return self::SUCCESS;
    }
}
