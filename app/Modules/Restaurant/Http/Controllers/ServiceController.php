<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Modules\Restaurant\Services\RestaurantBranch;
use App\Modules\Restaurant\Models\DiningTable;
use App\Modules\Restaurant\Models\KitchenTicket;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Models\RestOrderLine;
use App\Modules\Restaurant\Services\FloorBoard;
use App\Modules\Restaurant\Services\KitchenTicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ রেস্টুরেন্ট › সার্ভিস — ওয়েটারের পর্দা (মালিক, ১৭ ডিসেম্বর ২০২৬; [[FloorBoard]])।
 * ⓘ মেঝে: কোন টেবিলে কে বসে, কতক্ষণ, কত টাকা, কোনটা বিলে; ডান দিকে: রান্নাঘরে তৈরি খাবার, টেবিলে নিয়ে "পরিবেশন হলো"।
 * ⛔ দেখা `restaurant.view`; "পরিবেশন হলো" `restaurant.order.manage`।
 */
final class ServiceController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:restaurant.view'),
            new Middleware('can:restaurant.order.manage', only: ['served']),
        ];
    }

    public function index(Request $request, FloorBoard $floor): View
    {
        $branchId = RestaurantBranch::current() ?? 0;
        $ready = KitchenTicket::query()->with('product')->where('branch_id', $branchId)
            ->where('source_type', RestOrder::KITCHEN_SOURCE)->where('state', KitchenTicket::READY)->orderBy('ready_at')->get();
        $lineOrder = RestOrderLine::query()->whereIn('id', $ready->pluck('source_id'))->with('order.table')->get()->keyBy('id');

        return view('restaurant::service.index', [
            'menu' => $this->menu->forUser($request->user()),
            'tables' => DiningTable::query()->where('branch_id', $branchId)->where('is_active', true)->orderBy('area')->orderBy('sort')->orderBy('code')->get(),
            'states' => $floor->statesFor($branchId),
            'live' => $floor->liveOrders($branchId),
            'ready' => $ready,
            'lineOrder' => $lineOrder,
            'away' => RestOrder::query()->with('lines')->where('branch_id', $branchId)->whereNull('table_id')
                ->whereIn('status', RestOrder::LIVE)->latest('id')->limit(30)->get(),
            'canManage' => (bool) $request->user()?->can('restaurant.order.manage'),
            'alertMin' => max(0, (int) app(\App\Core\Services\SettingsService::class)->get('restaurant.table_alert_minutes', 90)),
        ]);
    }

    public function served(int $ticket, KitchenTicketService $kitchen): RedirectResponse
    {
        $row = KitchenTicket::query()->inViewedBranch()->where('source_type', RestOrder::KITCHEN_SOURCE)->findOrFail($ticket);
        try {
            $kitchen->advance($row, KitchenTicket::SERVED);
        } catch (\RuntimeException $e) {
            throw \Illuminate\Validation\ValidationException::withMessages(['ticket' => $e->getMessage()]);
        }

        return back()->with('status', __('restaurant::service.served'));
    }
}
