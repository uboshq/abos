<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Commerce\Services\Marketplaces;
use Illuminate\Console\Command;

/**
 * ⭐ D6ঘ — Daraz-এর নতুন অর্ডার টানা আর সব জোড়ায় মজুদ/দাম পাঠানো ([[Marketplaces::syncAll()]]); কমার্স বন্ধ কোম্পানি বাদ।
 */
final class CommerceMarketplaceSync extends Command
{
    protected $signature = 'commerce:marketplace-sync';

    protected $description = 'Pull new Daraz orders and push stock and prices to Daraz, Shopify and WooCommerce (commerce on only)';

    public function handle(ModuleRegistry $modules, MenuSwitches $switches): int
    {
        $done = 0;
        $module = $modules->get('commerce');

        if ($module === null) {
            return self::SUCCESS;
        }

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($switches, $module, &$done): void {
                if ($switches->moduleIsOn(app(SettingsService::class), $module)) {
                    $done += app(Marketplaces::class)->syncAll();
                }
            });
        }

        $this->info("links: {$done}");

        return self::SUCCESS;
    }
}
