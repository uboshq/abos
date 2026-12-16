<?php

declare(strict_types=1);

namespace App\Modules\Service\Dashboard;

use App\Core\Contracts\ProvidesDashboard;
use App\Core\Engines\Dashboard\DashboardDefinition;
use App\Core\Engines\Dashboard\Tile;

/**
 * সার্ভিস ম্যানেজমেন্টের ড্যাশবোর্ড — ধাপ S1: ভিত।
 *
 * ⓘ টাকার সংখ্যা এখানে নয় — বিল বিক্রয়ের, নগদ কাউন্টারের। এই পর্দার প্রশ্ন সময়ের: কোন যন্ত্র কোন ধাপে, কতদিন ধরে।
 * ⓘ জব কার্ড আসার সাথে (S2) খোলা কাজ, প্রস্তুত, আটকে থাকা আর SLA পেরোনোর সংখ্যা এখানে বসবে।
 */
final class ServiceDashboard implements ProvidesDashboard
{
    public static function dashboard(): DashboardDefinition
    {
        return new DashboardDefinition(
            title: __('service::dashboard.title'),
            subtitle: __('service::dashboard.subtitle'),
            tiles: [
                new Tile(
                    label: __('service::menu.serial_lookup'),
                    href: route('inventory.serial.index'),
                    permission: 'inventory.serial.view',
                    icon: 'list',
                ),
            ],
        );
    }
}
