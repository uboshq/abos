<?php

declare(strict_types=1);

namespace App\Modules\Service\Dashboard;

use App\Core\Contracts\ProvidesDashboard;
use App\Core\Engines\Dashboard\Breakdown;
use App\Core\Engines\Dashboard\DashboardDefinition;
use App\Core\Engines\Dashboard\DateRange;
use App\Core\Engines\Dashboard\Series;
use App\Core\Engines\Dashboard\Stat;
use App\Core\Engines\Dashboard\Tile;
use App\Core\Support\Money;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\ServiceReports;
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
                new Tile(label: __('service::menu.reports'), href: route('service.report.index'), permission: 'service.report.view', icon: 'reports'),
                new Tile(label: __('service::menu.serial_lookup'), href: route('inventory.serial.index'), permission: 'inventory.serial.view', icon: 'search'),
            ],
            stats: [
                new Stat(label: __('service::dashboard.open'), value: (string) (clone $open)->count(),
                    hint: __('service::dashboard.open_hint'), href: $list(), tone: Stat::WARN, permission: 'service.job.view'),
                new Stat(label: __('service::dashboard.overdue'), value: (string) JobCard::query()->late()->count(),
                    hint: __('service::dashboard.overdue_hint'), href: $list('late'), tone: Stat::WARN, permission: 'service.job.view'),
                new Stat(label: __('service::dashboard.ready'), value: (string) JobCard::query()->where('status', JobCard::READY)->count(),
                    hint: __('service::dashboard.ready_hint'), href: $list(JobCard::READY), permission: 'service.job.view'),
                new Stat(label: __('service::dashboard.today'), value: (string) JobCard::query()->whereDate('received_at', $today)->count(),
                    hint: __('service::dashboard.today_hint'), href: route('service.job.index'), permission: 'service.job.view'),
            ],
            panels: self::panels(),
        );
    }

    /**
     * ⭐ সার্ভিসের রিপোর্ট চার্টে (১৯ ডিসেম্বর ২০২৬) — টেকনিশিয়ানের কাজ, গড় মেরামতের সময়, আবার-ফেরত, যন্ত্রাংশের খরচ,
     *   খোলা কাজ কোন ধাপে। ⓘ হিসাব একটাই — রিপোর্টের পাতার [[ServiceReports]]; হেডারের শাখা মানে। রিপোর্টের চাবি ছাড়া চার্ট নেই।
     *
     * @return list<Series|Breakdown>
     */
    private static function panels(): array
    {
        if (! (auth()->user()?->can('service.report.view') ?? false)) {
            return [];
        }

        $reports = app(ServiceReports::class);
        $to = Carbon::today()->endOfDay();
        $from = $to->copy()->subDays(29)->startOfDay();
        $range = DateRange::label($from, $to);
        $panels = [];

        $techs = $reports->technicians($from, $to);
        if ($techs->isNotEmpty()) {
            $panels[] = new Breakdown(label: __('service::dashboard.tech_done'), hint: __('service::dashboard.tech_done_hint'), chart: 'hbars', range: $range,
                parts: $techs->take(10)->map(fn ($t) => ['label' => $t['technician'], 'value' => (string) $t['done']])->values()->all());
        }

        $weeks = $reports->weekly();
        $label = fn ($w) => $w['from']->format('d/m');
        $panels[] = new Series(label: __('service::dashboard.repair_time'), chart: 'bars', range: DateRange::label($weeks[0]['from'], $to),
            firstLabel: __('service::dashboard.avg_hours'), secondLabel: __('service::dashboard.median_hours'),
            points: array_map(fn ($w) => ['label' => $label($w), 'first' => (string) $w['avg_hours'], 'second' => (string) $w['median_hours']], $weeks));
        $panels[] = new Series(label: __('service::dashboard.comebacks'), chart: 'line', range: DateRange::label($weeks[0]['from'], $to),
            firstLabel: __('service::dashboard.delivered'), secondLabel: __('service::dashboard.came_back'),
            points: array_map(fn ($w) => ['label' => $label($w), 'first' => (string) $w['delivered'], 'second' => (string) $w['comebacks']], $weeks));

        // ⭐ ফাঁক ৭৬ — দোকানের কাজের KPI (%), আর যন্ত্রের ধরন ধরে গড় মেরামতের ঘণ্টা
        $kpis = $reports->benchKpis($from, $to);
        $panels[] = new Breakdown(label: __('service::dashboard.kpis'), hint: __('service::dashboard.kpis_hint'), chart: 'columns', range: $range,
            parts: array_map(fn (string $k): array => ['label' => __('service::field.kpi_is.'.$k), 'value' => $kpis[$k] === null ? '—' : $kpis[$k].'%'],
                ['first_time_fix', 'promise_kept', 'stages_on_time']));
        if ($kpis['by_device']->isNotEmpty()) {
            $panels[] = new Breakdown(label: __('service::dashboard.hours_by_device'), hint: __('service::dashboard.hours_by_device_hint'), chart: 'hbars', range: $range,
                parts: $kpis['by_device']->map(fn ($d) => ['label' => __('service::field.device_type_is.'.$d['device_type']), 'value' => (string) $d['avg_hours']])->all());
        }

        $money = $reports->money($from, $to);
        $panels[] = new Breakdown(label: __('service::dashboard.money'), hint: __('service::dashboard.money_hint'), chart: 'columns', range: $range, parts: [
            ['label' => __('service::dashboard.paid_revenue'), 'value' => Money::format($money['paid_revenue'])],
            ['label' => __('service::dashboard.parts_cost'), 'value' => Money::format($money['parts_cost'])],
            ['label' => __('service::dashboard.claims_settled'), 'value' => Money::format($money['claims_settled'])],
        ]);

        $open = $reports->openByStage();
        if ($open->isNotEmpty()) {
            $panels[] = new Breakdown(label: __('service::dashboard.open_by_stage'), hint: __('service::dashboard.open_by_stage_hint'), chart: 'funnel',
                parts: $open->map(fn ($r) => ['label' => __('service::field.state_is.'.$r['state']), 'value' => (string) $r['total'],
                    'href' => route('service.job.index', ['state' => $r['state']])])->values()->all());
        }

        return $panels;
    }
}
