<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Commerce\Services\Shipments;
use App\Modules\Sales\Services\ChallanParcels;
use Illuminate\Console\Command;

/** ⭐ চলতি পার্সেলের ধাপ কুরিয়ারের সার্ভার থেকে, নিজে থেকে ([[Shipments::refreshDue()]]) — webhook হারালেও COD খাতায় ওঠে */
final class CommerceParcelsRefresh extends Command
{
    protected $signature = 'commerce:parcels-refresh';

    protected $description = 'Ask the couriers where the open parcels are, so a lost webhook never hides a delivery or its COD money';

    public function handle(ModuleRegistry $modules, MenuSwitches $switches): int
    {
        $module = $modules->get('commerce');
        $asked = 0;
        $moved = 0;

        if ($module === null) {
            return self::SUCCESS;
        }

        foreach (Company::query()->where('is_active', true)->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($switches, $module, &$asked, &$moved): void {
                if ($switches->moduleIsOn(app(SettingsService::class), $module)) {
                    // ⓘ দোকানের পার্সেল, তারপর সাধারণ চালানের ([[ChallanParcels]])
                    foreach ([Shipments::class, ChallanParcels::class] as $parcels) {
                        [$a, $m] = app($parcels)->refreshDue();
                        $asked += $a;
                        $moved += $m;
                    }
                }
            });
        }

        $this->info("asked: {$asked}, moved: {$moved}");

        return self::SUCCESS;
    }
}
