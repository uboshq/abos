<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Accounts\Services\YearEndService;
use Illuminate\Console\Command;

/**
 * ⭐ পরের অর্থবছর সময়মতো খোলা — পুরনোটা বন্ধ হোক বা না হোক (৩০ ডিসেম্বর ২০২৬)।
 *
 * ⛔ আগে নতুন বছর খুলত কেবল পুরনোটা বন্ধ করলে, আর বন্ধ করতে নিরীক্ষা শেষ হতে হয়: নতুন বছরের প্রথম সকালে তাই কোনো বিলই কাটা
 * যেত না। ⓘ খাতায় কোনো দাখিলা বসে না, কেবল বছর আর তার নম্বর সিরিজ তৈরি হয় ([[YearEndService::rollForward()]])।
 */
final class YearRoll extends Command
{
    protected $signature = 'accounts:year-roll';

    protected $description = 'Open the next financial year a few days before it starts, and mark the year of today as the current one';

    public function handle(YearEndService $years): int
    {
        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($years, $companyId): void {
                try {
                    foreach ($years->rollForward() as $opened) {
                        $this->info("company {$companyId}: opened {$opened->name}");
                    }
                } catch (\Throwable $e) {
                    // ⓘ এক কোম্পানির ভুল বাকিদের থামায় না
                    report($e);
                    $this->warn("company {$companyId}: ".$e->getMessage());
                }
            });
        }

        return self::SUCCESS;
    }
}
