<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Services\SlaWatch;
use Illuminate\Console\Command;

/**
 * ⭐ সার্ভিসের ফাঁক ৫ — SLA-র আগাম সতর্ক, পেরোনোর খবর আর ওপরে পাঠানো, প্রতিটা কোম্পানিতে ([[SlaWatch]])।
 */
final class ServiceSlaDue extends Command
{
    protected $signature = 'service:sla-due';

    protected $description = 'Warn before a repair stage runs out of time, tell when it has, and escalate when it stays over';

    public function handle(): int
    {
        $total = ['warned' => 0, 'breached' => 0, 'escalated' => 0];
        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$total): void {
                foreach (app(SlaWatch::class)->run() as $k => $n) {
                    $total[$k] += $n;
                }
            });
        }
        $this->info("warned: {$total['warned']}, breached: {$total['breached']}, escalated: {$total['escalated']}");

        return self::SUCCESS;
    }
}
