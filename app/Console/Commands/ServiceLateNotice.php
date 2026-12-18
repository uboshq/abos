<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Services\LateNotice;
use Illuminate\Console\Command;

/**
 * ⭐ সার্ভিসের ফাঁক ১৯৩ — কথার দিন পেরোনো কাজের গ্রাহককে দেরির SMS, প্রতিটা কোম্পানিতে ([[LateNotice]])।
 */
final class ServiceLateNotice extends Command
{
    protected $signature = 'service:late-notice';

    protected $description = 'Tell the customer once when a repair is past its promised day and not ready yet';

    public function handle(): int
    {
        $n = 0;
        foreach (Company::query()->where('is_active', true)->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$n): void {
                $n += app(LateNotice::class)->run();
            });
        }
        $this->info("told: {$n}");

        return self::SUCCESS;
    }
}
