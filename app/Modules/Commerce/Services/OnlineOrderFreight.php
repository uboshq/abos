<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\SalesOrderFreight;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Modules\Commerce\Models\OnlineOrder;

/**
 * ⓘ অনলাইন অর্ডারের জোনের ডেলিভারি চার্জ — বিক্রয় আদেশ থেকে বিল হলে Sales জিজ্ঞেস করে ([[SalesOrderFreight]])।
 * ⛔ কোম্পানিতে কমার্স বন্ধ থাকলে শূন্য — বিল আগের মতোই (CO, 17 Dec 2026)।
 */
final class OnlineOrderFreight implements SalesOrderFreight
{
    public function chargeFor(int $salesOrderId): string
    {
        $module = app(ModuleRegistry::class)->get('commerce');

        if ($module === null || ! app(MenuSwitches::class)->moduleIsOn(app(SettingsService::class), $module)) {
            return '0';
        }

        $charge = OnlineOrder::query()->where('sales_order_id', $salesOrderId)->value('delivery_charge');

        return $charge === null ? '0' : (string) $charge;
    }
}
