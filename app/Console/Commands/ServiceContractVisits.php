<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Services\ContractVisits;
use Illuminate\Console\Command;

/**
 * ⭐ সার্ভিসের ফাঁক ৮৫ — চুক্তির নিয়মিত রক্ষণাবেক্ষণ, প্রতিটা কোম্পানিতে ([[ContractVisits]])।
 */
final class ServiceContractVisits extends Command
{
    protected $signature = 'service:contract-visits';

    protected $description = 'Open a job for each contract maintenance visit that is due, skip visits of ended contracts, and close visits whose job was handed over';

    public function handle(): int
    {
        $total = ['opened' => 0, 'skipped' => 0, 'done' => 0, 'failed' => 0];
        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$total): void {
                foreach (app(ContractVisits::class)->run() as $k => $n) {
                    $total[$k] += $n;
                }
            });
        }
        $this->info("opened: {$total['opened']}, skipped: {$total['skipped']}, done: {$total['done']}, failed: {$total['failed']}");

        return self::SUCCESS;
    }
}
