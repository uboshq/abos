<?php

declare(strict_types=1);

namespace App\Modules\Production\Dashboard;

use App\Core\Contracts\ProvidesDashboard;
use App\Core\Engines\Dashboard\DashboardDefinition;
use App\Core\Engines\Dashboard\Stat;
use App\Core\Engines\Dashboard\Tile;
use App\Core\Support\Money;
use App\Modules\Production\Http\Controllers\ProductionOrderController;
use App\Modules\Production\Models\Bom;
use App\Modules\Production\Models\ProductionOrder;
use Illuminate\Support\Carbon;

/**
 * ⭐ উৎপাদনের ড্যাশবোর্ড — সাধারণ (প্রোডাকশন স্যুট ধাপ ২, ২২ ডিসেম্বর ২০২৬): কত আদেশ পরিকল্পিত, কত চলছে, আজ কত শেষ, চলতি কাজে কত টাকা।
 * ⓘ চার্ট আর খরচের পার্থক্যের রিপোর্ট ধাপ ৪-এ (খরচের হিসাব) — তখন রিপোর্ট সেন্টারে।
 */
final class ProductionDashboard implements ProvidesDashboard
{
    public static function dashboard(): DashboardDefinition
    {
        $list = fn (string $stage) => route('production.order.index', ['stage' => [$stage]]);
        $running = ProductionOrderController::STAGES['running'];

        $wip = ProductionOrder::query()->whereIn('status', $running)->get(['material_cost', 'received_cost'])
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
        );
    }
}
