<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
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
        $kind = in_array($request->query('kind'), [RestOrder::DELIVERY, RestOrder::TAKEAWAY], true) ? PhoneInput::text($request, 'kind') : '';
        $done = $request->boolean('done');

        $q = trim(PhoneInput::text($request, 'q', ''));
        $finished = [DeliveryDesk::DELIVERED, DeliveryDesk::COLLECTED];
        // ⭐ ABOS-এর তালিকার ছাঁচ — গোনা ছাঁকনি ([[Panel::of()]]); চাবি আগের মতোই (`done`, `kind`), "চলছে" ডিফল্ট
        $set = new \App\Core\ListFilter\FilterSet([
            \App\Modules\Restaurant\Support\RestaurantLists::choice('done', __('restaurant::delivery.state'), ['0' => __('restaurant::delivery.running'), '1' => __('restaurant::delivery.done_today')], 'delivery_state', 'violet', '●',
                fn ($w, string $v) => $v === '1' ? $w->whereIn('delivery_state', $finished)->whereDate('delivered_at', today())
                    : $w->where(fn ($x) => $x->whereNull('delivery_state')->orWhereNotIn('delivery_state', $finished)), '0'),
            \App\Modules\Restaurant\Support\RestaurantLists::choice('kind', __('restaurant::orders.kind'), [RestOrder::DELIVERY => __('restaurant::orders.kind_delivery'), RestOrder::TAKEAWAY => __('restaurant::orders.kind_takeaway')], 'kind', 'blue', '🛵'),
            \App\Modules\Restaurant\Support\RestaurantLists::choice('step', __('restaurant::delivery.step'), collect(DeliveryDesk::STEPS)->flatten()->unique()->values()->mapWithKeys(fn ($s) => [$s => __('restaurant::delivery.step_'.$s)])->all(), 'delivery_state', 'amber', '→'),
        ]);
        $base = fn () => RestOrder::query()->where('branch_id', RestaurantBranch::current() ?? 0)
            ->whereIn('kind', [RestOrder::DELIVERY, RestOrder::TAKEAWAY])->where('status', '!=', RestOrder::CANCELLED)
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('order_no', 'like', '%'.$q.'%')->orWhere('guest_name', 'like', '%'.$q.'%')->orWhere('guest_phone', 'like', '%'.$q.'%')));
        $query = $base()->with(['lines', 'invoice']);
        $set->apply($query, $request);
        $sort = \App\Modules\Restaurant\Support\RestaurantLists::sort($query, $request, ['oldest' => fn ($w) => $w->orderBy('id'), 'recent' => fn ($w) => $w->orderByDesc('id')]);
        $grand = RestOrder::grandOf($query);
        $orders = $query->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        return view('restaurant::delivery.index', [
            'menu' => $this->menu->forUser($request->user()),
            'orders' => $orders,
            'grand' => $grand,
            'sort' => $sort,
            'filters' => \App\Core\ListFilter\Panel::of($set, $base, $request),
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
