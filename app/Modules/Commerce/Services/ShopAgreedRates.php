<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\OrderLinePricedElsewhere;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Sales\Support\SalesOrderStatus;

/**
 * ⭐ দোকানের রাখা দর — বিলের দাম-নিয়মে মান দাম (CO, 20 Dec 2026; [[OrderLinePricedElsewhere]])।
 *
 * ⓘ দোকান নিজের দর তালিকায় বেচে; অর্ডার বসার মুহূর্তে আদেশের প্রতিটা সারির দর অর্ডারে রাখা হয় ([[snapshot()]])।
 *   বিলের সারি চালান → আদেশের এই সারি পর্যন্ত বাঁধা হলে Sales জিজ্ঞেস করে; উত্তর দোকানের দর, কেবল যখন:
 *   আদেশটা অনলাইনের, এই কোম্পানির একটা দোকানের অর্ডারে বাঁধা, আর সারির দর রাখা দরের হুবহু সমান (একই ক্রম আর পণ্য)।
 * ⛔ আদেশে কেউ হাতে দর বদলালে (বা নতুন সারি) null — নিয়ম আগের মতোই থামায়। কমার্স বন্ধ থাকলে null।
 */
final class ShopAgreedRates implements OrderLinePricedElsewhere
{
    /** @return array<string, string> "line_no:product_id" => দর */
    public static function snapshot(SalesOrder $order): array
    {
        $rates = [];
        foreach (SalesOrderLine::query()->where('sales_order_id', $order->id)->orderBy('line_no')->get(['line_no', 'product_id', 'rate']) as $line) {
            $rates[self::key($line)] = bcadd((string) $line->rate, '0', 4);
        }

        return $rates;
    }

    public function agreedRate(int $salesOrderLineId): ?string
    {
        $module = app(ModuleRegistry::class)->get('commerce');
        if ($module === null || ! app(MenuSwitches::class)->moduleIsOn(app(SettingsService::class), $module)) {
            return null;
        }

        $line = SalesOrderLine::query()->find($salesOrderLineId);
        if ($line === null) {
            return null;
        }

        $source = SalesOrder::query()->whereKey($line->sales_order_id)->value('source');
        if ($source !== SalesOrderStatus::SOURCE_ONLINE) {
            return null;
        }

        $placed = OnlineOrder::query()->where('sales_order_id', $line->sales_order_id)->first(['id', 'placed_rates'])?->placed_rates;
        $agreed = is_array($placed) ? ($placed[self::key($line)] ?? null) : null;
        $rate = bcadd((string) $line->rate, '0', 4);

        return is_string($agreed) && bccomp($agreed, $rate, 4) === 0 ? $rate : null;
    }

    private static function key(SalesOrderLine $line): string
    {
        return (int) $line->line_no.':'.(int) $line->product_id;
    }
}
