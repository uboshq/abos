<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Commerce\Services\Wishlists;
use Illuminate\Console\Command;

/**
 * ⭐ D5ঝ — পছন্দের তালিকার পণ্য তাকে ফিরলে ক্রেতাকে একবার SMS ([[Wishlists::runBackInStock()]]); কমার্স বন্ধ কোম্পানি বাদ।
 */
final class CommerceBackInStock extends Command
{
    protected $signature = 'commerce:back-in-stock';

    protected $description = 'Tell web buyers when a wishlisted item is back on the shelf or its price falls to a new low (commerce on only)';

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
                    $sent += app(Wishlists::class)->runBackInStock();
                    // ⭐ গ্যাপ ৪৭ — একই সকালে দাম কমার খবর ([[Wishlists::runPriceDrops()]])
                    $sent += app(Wishlists::class)->runPriceDrops();
                }
            });
        }

        $this->info("sent: {$sent}");

        return self::SUCCESS;
    }
}
