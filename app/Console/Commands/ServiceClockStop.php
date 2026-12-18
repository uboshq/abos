<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Services\JobWorkflow;
use Illuminate\Console\Command;

/**
 * ⭐ সার্ভিসের ফাঁক ২০০ — দিনের শেষে ভুলে চলা কাজের ঘড়ি থামে, প্রতিটা কোম্পানিতে ([[JobWorkflow::autoStopClocks()]])।
 */
final class ServiceClockStop extends Command
{
    protected $signature = 'service:clock-stop';

    protected $description = 'Stop work clocks left running past the end-of-day time (setting service.clock.auto_stop_at)';

    public function handle(): int
    {
        $n = 0;
        foreach (Company::query()->where('is_active', true)->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$n): void {
                $n += app(JobWorkflow::class)->autoStopClocks();
            });
        }
        $this->info("stopped: {$n}");

        return self::SUCCESS;
    }
}
