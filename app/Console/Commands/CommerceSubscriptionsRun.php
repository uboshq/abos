<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Commerce\Services\Subscriptions;
use Illuminate\Console\Command;

/**
 * ⭐ D5ঙ — সাবস্ক্রিপশনের আজকের অর্ডার বসানো, কোম্পানি ধরে ([[Subscriptions::runDue()]]); কমার্স বন্ধ কোম্পানি বাদ।
 * ⓘ দুবার চললেও এক দিনে এক অর্ডার — সারির তালা আর `last_run_on`।
 */
final class CommerceSubscriptionsRun extends Command
{
    protected $signature = 'commerce:subscriptions';

    protected $description = 'Place today\'s orders for every active web subscription (commerce on only); three misses in a row pause it';

    public function handle(ModuleRegistry $modules, MenuSwitches $switches): int
    {
        $placed = 0;
        $failed = 0;
        $module = $modules->get('commerce');

        if ($module === null) {
            return self::SUCCESS;
        }

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($switches, $module, &$placed, &$failed): void {
                if (! $switches->moduleIsOn(app(SettingsService::class), $module)) {
                    return;
                }

                [$p, $f] = app(Subscriptions::class)->runDue();
                $placed += $p;
                $failed += $f;
            });
        }

        $this->info("placed: {$placed}, missed: {$failed}");

        return self::SUCCESS;
    }
}
