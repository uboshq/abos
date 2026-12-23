<?php

declare(strict_types=1);

namespace App\Modules\Production\Dashboard;

use App\Core\Contracts\ProvidesDashboard;
use App\Core\Dashboard\Viz\Card;
use App\Core\Dashboard\Viz\Svg;
use App\Core\Engines\Dashboard\DashboardDefinition;
use App\Core\Engines\Dashboard\Stat;
use App\Core\Engines\Dashboard\Tile;
use App\Core\Support\Money;
use App\Modules\Inventory\Models\Product;
use App\Modules\Production\Http\Controllers\ProductionOrderController;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\Downtime;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Models\ProductionOrderTime;
use App\Modules\Production\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * ⭐ উৎপাদনের ড্যাশবোর্ড — সাধারণ (প্রোডাকশন স্যুট ধাপ ২, ২২ ডিসেম্বর ২০২৬): কত আদেশ পরিকল্পিত, কত চলছে, আজ কত শেষ, চলতি কাজে কত টাকা।
 * ⭐ গ্রাফের বোর্ড (২৪ ডিসেম্বর ২০২৬; EveryOwnLookBoardOpensOnFullRowsTest — নিজের রূপে প্রথম পর্দায় অন্তত আটটা): আদেশের অবস্থা, রোজ কত বন্ধ,
 *   কোন মাল কত বানানো, কাজের জায়গায় কত ঘণ্টা, কোথায় মেশিন বন্ধ ছিল, কোন আদেশে কত টাকা আটকে, রোজ কত নতুন আদেশ — সব আসল সারি থেকে,
 *   দর্শকের শাখার দেয়াল মেনে (আদেশ ধরে)। ⛔ টাকার গ্রাফ কেবল `inventory.cost.view` চাবিতে, উপরের সংখ্যার মতোই।
 */
final class ProductionDashboard implements ProvidesDashboard
{
    /** কত দিন পিছনে — বানানো মাল, ঘণ্টা আর বন্ধ থাকা */
    private const DAYS = 30;

    /** দিনের দুই গ্রাফে কত দিন */
    private const DAILY = 14;

    public static function dashboard(): DashboardDefinition
    {
        $list = fn (string $stage) => route('production.order.index', ['stage' => [$stage]]);
        $running = ProductionOrderController::STAGES['running'];

        // ⛔ wip() = কাঁচামাল + রূপান্তরের খরচ − গ্রহণ — তিন ঘরই পড়তে হয়; আগে conversion_cost না পড়ায় চালু আদেশে bcadd('') ভাঙত
        $wip = ProductionOrder::query()->whereIn('status', $running)->get(['material_cost', 'conversion_cost', 'received_cost'])
            ->reduce(fn (string $sum, ProductionOrder $o) => bcadd($sum, $o->wip(), 4), '0');

        return new DashboardDefinition(
            title: __('production::dashboard.title'),
            subtitle: __('production::dashboard.subtitle'),
            tiles: [
                new Tile(label: __('production::action.new_order'), href: route('production.order.create'), permission: 'production.order.manage', icon: 'plus'),
                new Tile(label: __('production::menu.orders'), href: route('production.order.index'), permission: 'production.view', icon: 'list'),
                new Tile(label: __('production::action.new_bom'), href: route('production.bom.create'), permission: 'production.bom.manage', icon: 'plus'),
                new Tile(label: __('production::menu.boms'), href: route('production.bom.index'), permission: 'production.view', icon: 'book'),
                new Tile(label: __('production::menu.mrp'), href: route('production.mrp.index'), permission: 'production.view', icon: 'swap'),
            ],
            stats: [
                new Stat(label: __('production::dashboard.planned'), value: (string) ProductionOrder::query()->where('status', ProductionOrder::PLANNED)->count(),
                    hint: __('production::dashboard.planned_hint'), href: $list('planned')),
                new Stat(label: __('production::dashboard.running'), value: (string) ProductionOrder::query()->whereIn('status', $running)->count(),
                    hint: __('production::dashboard.running_hint'), href: $list('running'), tone: Stat::WARN),
                new Stat(label: __('production::dashboard.closed_today'), value: (string) ProductionOrder::query()
                    ->where('status', ProductionOrder::CLOSED)->where('closed_at', '>=', Carbon::today())->count(),
                    hint: __('production::dashboard.closed_today_hint'), href: $list('closed')),
                new Stat(label: __('production::dashboard.wip'), value: '৳'.Money::format($wip),
                    hint: __('production::dashboard.wip_hint'), href: $list('running'), permission: 'inventory.cost.view'),
                new Stat(label: __('production::dashboard.boms'), value: (string) Bom::query()->where('is_active', true)->count(),
                    hint: __('production::dashboard.boms_hint'), href: route('production.bom.index')),
            ],
            sections: [Card::board(fn (): array => self::charts())],
        );
    }

    /**
     * ⭐ আটটা গ্রাফ — সাধারণ রূপে চারটা করে দুই ভরা সারি (TheModuleDashboardFillsItsRowsTest); নিজের রূপে উপরের পাঁচ সংখ্যা দুইটা "এক নজরে" কার্ড হয়, প্রথম পর্দায় আট ([[DashboardDefinition::forPage()]])।
     * ⓘ প্রতিটা যোগ = তার উৎসের পাতা: অবস্থার যোগ = বাতিল ছাড়া সব আদেশ; বানানো মাল = বন্ধ আদেশের made_qty; ঘণ্টা = সময়ের খাতা।
     *
     * @return list<array<string, mixed>>
     */
    private static function charts(): array
    {
        $t = fn (string $key, array $r = []): string => (string) __('production::dashboard.'.$key, $r);
        $today = CarbonImmutable::today();
        $since = $today->subDays(self::DAYS);
        $money = auth()->user()?->can('inventory.cost.view') === true;
        $qty = fn ($v): string => Money::quantity((string) $v);
        $hours = fn (string $minutes): string => bcdiv($minutes, '60', 1);
        $report = fn (string $slug): string => route('production.report.show', ['slug' => $slug]);

        // ১ আদেশের অবস্থা — বাতিল ছাড়া
        $colours = [ProductionOrder::PLANNED => Svg::PALETTE[0], ProductionOrder::RELEASED => Svg::STATUS[1], ProductionOrder::IN_PROGRESS => Svg::STATUS[2],
            ProductionOrder::DONE => Svg::PALETTE[3], ProductionOrder::CLOSED => Svg::STATUS[0]];
        $byStatus = ProductionOrder::query()->whereIn('status', array_keys($colours))
            ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        $parts = [];
        foreach ($colours as $status => $colour) {
            $n = (int) ($byStatus[$status] ?? 0);
            $parts[] = [(string) __('production::field.status_'.$status), $n, $colour, (string) $n];
        }
        $orders = array_sum(array_column($parts, 1));

        // ২ আর ৭ দিনের ঘর — শেষ চোদ্দ দিন
        $days = [];
        for ($d = $today->subDays(self::DAILY - 1); $d->lessThanOrEqualTo($today); $d = $d->addDay()) {
            $days[$d->toDateString()] = 0;
        }
        $daily = function (string $column, array $statuses) use ($days, $today): array {
            $counts = ProductionOrder::query()->whereIn('status', $statuses)
                ->where($column, '>=', $today->subDays(self::DAILY - 1))
                ->selectRaw("DATE({$column}) as d, COUNT(*) as n")->groupBy('d')->pluck('n', 'd');
            foreach ($counts as $day => $n) {
                if (array_key_exists((string) $day, $days)) {
                    $days[(string) $day] = (int) $n;
                }
            }

            return $days;
        };
        $closedDaily = $daily('closed_at', [ProductionOrder::CLOSED]);
        $openedDaily = $daily('created_at', ProductionOrder::STATUSES);
        $dayLabels = array_map(fn (string $d) => CarbonImmutable::parse($d)->format('d/m'), array_keys($days));

        // ৩ কোন মাল কত বানানো — শেষ তিরিশ দিনে বন্ধ আদেশ
        $made = ProductionOrder::query()->where('status', ProductionOrder::CLOSED)->where('closed_at', '>=', $since)
            ->selectRaw('product_id, SUM(made_qty) as made')->groupBy('product_id')->orderByDesc('made')->limit(8)->pluck('made', 'product_id');
        $names = Product::query()->whereKey($made->keys()->all())->get()->keyBy('id');
        $madeRows = $made->map(fn ($v, $id) => [Str::limit($names->get($id)?->name() ?? '—', 12), (string) $v])->values()->all();

        // ৪ আর ৫ কাজের জায়গা ধরে — ঘণ্টা (সময়ের খাতা, দর্শকের দেয়ালের আদেশ) আর বন্ধ থাকা
        $centres = WorkCenter::query()->get()->keyBy('id');
        $centreName = fn ($id): string => Str::limit($centres->get($id)?->name() ?? '—', 12);
        $minutes = ProductionOrderTime::query()->whereHas('order')->where('logged_on', '>=', $since)
            ->selectRaw('work_center_id, SUM(minutes) as m')->groupBy('work_center_id')->orderByDesc('m')->limit(8)->pluck('m', 'work_center_id');
        $down = [];
        foreach (Downtime::query()->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $since))->get(['work_center_id', 'starts_at', 'ends_at']) as $stop) {
            $from = $stop->starts_at->greaterThan($since) ? $stop->starts_at : $since;
            $to = $stop->ends_at ?? now();
            $down[$stop->work_center_id] = ($down[$stop->work_center_id] ?? 0) + max(0, (int) $from->diffInMinutes($to));
        }
        arsort($down);
        $down = array_slice($down, 0, 8, true);

        // ৮ আদেশের ধরন — বানানো, আবার-কাজ, ভেঙে ফেরত (বাতিল ছাড়া, শেষ তিরিশ দিনে খোলা)
        $kindColours = [ProductionOrder::KIND_MAKE => Svg::PALETTE[0], ProductionOrder::KIND_REWORK => Svg::STATUS[2], ProductionOrder::KIND_UNBUILD => Svg::PALETTE[8]];
        $byKind = ProductionOrder::query()->where('status', '!=', ProductionOrder::CANCELLED)->where('created_at', '>=', $since)
            ->selectRaw('kind, COUNT(*) as n')->groupBy('kind')->pluck('n', 'kind');
        $kindParts = [];
        foreach ($kindColours as $kind => $colour) {
            $n = (int) ($byKind[$kind] ?? 0);
            $kindParts[] = [(string) __('production::field.kind_'.$kind), $n, $colour, (string) $n];
        }
        $kinds = array_sum(array_column($kindParts, 1));

        // ৬ কোন চালু আদেশে কত টাকা আটকে (চলতি কাজ)
        $stuck = $money ? ProductionOrder::query()->whereIn('status', ProductionOrderController::STAGES['running'])
            ->get(['id', 'document_no', 'material_cost', 'conversion_cost', 'received_cost'])
            ->map(fn (ProductionOrder $o) => [(string) $o->document_no, $o->wip()])
            ->filter(fn (array $r) => bccomp($r[1], '0', 4) > 0)->sort(fn (array $a, array $b) => bccomp($b[1], $a[1], 4))->take(8)->values()->all() : [];

        return [
            Card::make($t('viz_status'), 'donut', $orders === 0 ? [] : ['c' => (string) $orders, 'cs' => $t('viz_orders'), 'p' => $parts],
                value: $orders > 0 ? (string) $orders : '', sub: $t('viz_status_sub'), href: route('production.order.index'), colour: Svg::STATUS[0]),
            Card::make($t('viz_closed_daily'), 'bars', array_sum($closedDaily) === 0 ? [] : ['v' => array_values($closedDaily), 'l' => $dayLabels, 'color' => Svg::PALETTE[1]],
                value: (string) array_sum($closedDaily), sub: $t('viz_closed_daily_sub', ['days' => self::DAILY]), href: $report('goods-out'), colour: Svg::PALETTE[1]),
            Card::make($t('viz_made'), 'hbars', $madeRows === [] ? [] : [
                'v' => array_column($madeRows, 1), 'l' => array_column($madeRows, 0), 'top' => array_map($qty, array_column($madeRows, 1)),
            ], sub: $t('viz_made_sub', ['days' => self::DAYS]), href: $report('goods-out'), colour: Svg::PALETTE[2]),
            Card::make($t('viz_hours'), 'hbars', $minutes->isEmpty() ? [] : [
                'v' => $minutes->values()->map(fn ($m) => (string) $m)->all(), 'l' => $minutes->keys()->map($centreName)->all(),
                'top' => $minutes->values()->map(fn ($m) => $hours((string) $m).' h')->all(),
            ], sub: $t('viz_hours_sub', ['days' => self::DAYS]), href: $report('work-center-hours'), colour: Svg::PALETTE[4]),
            Card::make($t('viz_down'), 'hbars', $down === [] ? [] : [
                'v' => array_map('strval', array_values($down)), 'l' => array_map($centreName, array_keys($down)),
                'top' => array_map(fn (int $m) => $hours((string) $m).' h', array_values($down)),
            ], sub: $t('viz_down_sub', ['days' => self::DAYS]), href: route('production.maintenance.index'), colour: Svg::STATUS[3]),
            Card::make($t('viz_wip'), 'hbars', $stuck === [] ? [] : [
                'v' => array_column($stuck, 1), 'l' => array_column($stuck, 0), 'top' => array_map(fn (string $v) => '৳'.Money::format($v), array_column($stuck, 1)),
            ], sub: $t('viz_wip_sub'), href: route('production.order.index', ['stage' => ['running']]), colour: Svg::PALETTE[5]),
            Card::make($t('viz_opened_daily'), 'line', array_sum($openedDaily) === 0 ? [] : ['v' => array_values($openedDaily), 'l' => $dayLabels, 'color' => Svg::PALETTE[6]],
                value: (string) array_sum($openedDaily), sub: $t('viz_opened_daily_sub', ['days' => self::DAILY]), href: route('production.order.index'), colour: Svg::PALETTE[6]),
            Card::make($t('viz_kind'), 'donut', $kinds === 0 ? [] : ['c' => (string) $kinds, 'cs' => $t('viz_orders'), 'p' => $kindParts],
                value: $kinds > 0 ? (string) $kinds : '', sub: $t('viz_kind_sub', ['days' => self::DAYS]), href: route('production.order.index'), colour: Svg::PALETTE[0]),
        ];
    }
}
