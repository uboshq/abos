<?php

declare(strict_types=1);

namespace App\Modules\Service\Dashboard;

use App\Core\Contracts\ProvidesDashboard;
use App\Core\Engines\Dashboard\DashboardDefinition;
use App\Core\Engines\Dashboard\Stat;
use App\Core\Engines\Dashboard\Tile;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Carbon;

/**
 * সার্ভিস ম্যানেজমেন্টের ড্যাশবোর্ড।
 *
 * ⓘ টাকার সংখ্যা এখানে নয় — বিল বিক্রয়ের, নগদ কাউন্টারের। এই পর্দার প্রশ্ন সময়ের: কতগুলো যন্ত্র দোকানে, কোনগুলোর
 *   ফেরতের দিন পেরিয়েছে, কোনগুলো প্রস্তুত হয়ে পড়ে আছে। ⓘ ধাপ ধরে ভাগ আর SLA আসবে কাজের বোর্ডের সাথে (S3)।
 */
final class ServiceDashboard implements ProvidesDashboard
{
    public static function dashboard(): DashboardDefinition
    {
        $today = Carbon::today()->toDateString();
        $open = JobCard::query()->whereIn('status', JobCard::OPEN_STATES);

        $list = fn (string $state = 'open') => route('service.job.index', ['state' => $state]);

        return new DashboardDefinition(
            title: __('service::dashboard.title'),
            subtitle: __('service::dashboard.subtitle'),
            tiles: [
                new Tile(label: __('service::menu.new_job'), href: route('service.job.create'), permission: 'service.job.create', icon: 'plus'),
                new Tile(label: __('service::menu.jobs'), href: route('service.job.index'), permission: 'service.job.view', icon: 'list'),
                new Tile(label: __('service::menu.serial_lookup'), href: route('inventory.serial.index'), permission: 'inventory.serial.view', icon: 'search'),
            ],
            stats: [
                new Stat(label: __('service::dashboard.open'), value: (string) (clone $open)->count(),
                    hint: __('service::dashboard.open_hint'), href: $list(), tone: Stat::WARN, permission: 'service.job.view'),
                new Stat(label: __('service::dashboard.overdue'), value: (string) (clone $open)->where('status', '!=', JobCard::READY)
                    ->whereNotNull('promised_on')->where('promised_on', '<', $today)->count(),
                    hint: __('service::dashboard.overdue_hint'), href: $list('open'), tone: Stat::WARN, permission: 'service.job.view'),
                new Stat(label: __('service::dashboard.ready'), value: (string) JobCard::query()->where('status', JobCard::READY)->count(),
                    hint: __('service::dashboard.ready_hint'), href: $list(JobCard::READY), permission: 'service.job.view'),
                new Stat(label: __('service::dashboard.today'), value: (string) JobCard::query()->whereDate('received_at', $today)->count(),
                    hint: __('service::dashboard.today_hint'), href: route('service.job.index'), permission: 'service.job.view'),
            ],
        );
    }
}
