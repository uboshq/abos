<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Pos\Services\EfdLink;
use Illuminate\Console\Command;

/**
 * ⭐ EFD/SDC — যে বিল যন্ত্রে যেতে পারেনি, তাকে আবার পাঠানো ([[EfdLink::retryDue()]]; ১৭ ডিসেম্বর ২০২৬)।
 */
final class EfdRetry extends Command
{
    protected $signature = 'pos:efd-retry';

    protected $description = 'Retry bills that failed to reach the NBR EFD/SDC device';

    public function handle(): int
    {
        if (! class_exists(EfdLink::class)) {
            return self::SUCCESS;
        }

        $tried = 0;
        foreach (Company::query()->pluck('id') as $companyId) {
            $tried += (int) CompanyContext::forCompany((int) $companyId, fn () => app(EfdLink::class)->retryDue());
        }
        $this->info('EFD retries: '.$tried);

        return self::SUCCESS;
    }
}
