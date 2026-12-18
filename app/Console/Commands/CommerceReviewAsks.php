<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Commerce\Services\ReviewAsks;
use Illuminate\Console\Command;

/**
 * ⭐ গ্যাপ ১৭ — হাতে পাওয়ার কয়েক দিন পরে ক্রেতাকে একবার রিভিউ চাওয়া ([[ReviewAsks::runDue()]]); কমার্স বন্ধ কোম্পানি বাদ।
 */
final class CommerceReviewAsks extends Command
{
    protected $signature = 'commerce:review-asks';

    protected $description = 'Ask web buyers once for a review a few days after hand-over (commerce on only)';

    public function handle(ModuleRegistry $modules, MenuSwitches $switches): int
    {
        $sent = 0;
        $module = $modules->get('commerce');

        if ($module === null) {
            return self::SUCCESS;
        }

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($switches, $module, &$sent): void {
                if ($switches->moduleIsOn(app(SettingsService::class), $module)) {
                    $sent += app(ReviewAsks::class)->runDue();
                }
            });
        }

        $this->info("sent: {$sent}");

        return self::SUCCESS;
    }
}
