<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Modules\Restaurant\Services\RestaurantBranch;
use App\Modules\Restaurant\Models\RestOrder;
use App\Modules\Restaurant\Services\DeliveryDesk;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ রেস্টুরেন্ট › ডেলিভারি ও নিয়ে যাওয়া (মালিক, ১৭ ডিসেম্বর ২০২৬; [[DeliveryDesk]])।
 * ⛔ দেখা `restaurant.view`; ধাপ এগোনো `restaurant.delivery.manage`। নতুন অর্ডার খোলে অর্ডারের পাতায়।
 */
final class DeliveryController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly DeliveryDesk $desk) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:restaurant.view'),
            new Middleware('can:restaurant.delivery.manage', only: ['advance']),
        ];
    }

    public function index(Request $request): View
    {
        $kind = in_array($request->query('kind'), [RestOrder::DELIVERY, RestOrder::TAKEAWAY], true) ? (string) $request->query('kind') : '';
        $done = $request->boolean('done');

        $orders = RestOrder::query()->with(['lines', 'invoice'])->where('branch_id', RestaurantBranch::current() ?? 0)
            ->whereIn('kind', $kind !== '' ? [$kind] : [RestOrder::DELIVERY, RestOrder::TAKEAWAY])
            ->where('status', '!=', RestOrder::CANCELLED)
            ->when(! $done, fn ($q) => $q->whereNotIn('delivery_state', [DeliveryDesk::DELIVERED, DeliveryDesk::COLLECTED]))
            ->when($done, fn ($q) => $q->whereIn('delivery_state', [DeliveryDesk::DELIVERED, DeliveryDesk::COLLECTED])->whereDate('delivered_at', today()))
            ->orderBy('id')->get();

        return view('restaurant::delivery.index', [
            'menu' => $this->menu->forUser($request->user()),
            'orders' => $orders,
            'desk' => $this->desk,
            'kind' => $kind,
            'done' => $done,
            'canManage' => (bool) $request->user()?->can('restaurant.delivery.manage'),
            'canOrder' => (bool) $request->user()?->can('restaurant.order.manage'),
        ]);
    }

    public function advance(Request $request, int $order): RedirectResponse
    {
        $row = RestOrder::query()->inViewedBranch()->whereIn('kind', [RestOrder::DELIVERY, RestOrder::TAKEAWAY])->findOrFail($order);
        $data = $request->validate([
            'rider_name' => ['nullable', 'string', 'max:80'],
            'rider_phone' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+\-\s]+$/'],
        ]);
        $this->desk->advance($row, $data['rider_name'] ?? null, $data['rider_phone'] ?? null);

        return back()->with('status', __('restaurant::delivery.step_'.$row->delivery_state).' · '.$row->order_no);
    }
}
