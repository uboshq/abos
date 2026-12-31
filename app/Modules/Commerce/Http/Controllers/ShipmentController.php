<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Services\Shipments;
use App\Modules\Commerce\Support\ShipmentStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * কুরিয়ারের পার্সেল — D4 (20 Dec 2026)। দেখা `commerce.view`; বুক, "দেখো", তোলা টাকা `commerce.shipment.manage`।
 */
final class ShipmentController extends Controller implements HasMiddleware
{
    use GrandTotals;

    public function __construct(private readonly MenuBuilder $menu, private readonly Shipments $shipments) {}

    public static function middleware(): array
    {
        return [new Middleware('can:commerce.shipment.manage', except: ['index'])];
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'courier' => ['nullable', Rule::in(CourierAccount::COURIERS)],
            'status' => ['nullable', Rule::in(array_column(ShipmentStatus::cases(), 'value'))],
            'q' => ['nullable', 'string', 'max:80'],
        ]);

        $list = Shipment::query()->whereIn('online_order_id', OnlineOrder::viewedIds())
            ->when($filters['courier'] ?? null, fn ($q, $v) => $q->where('courier', $v))
            ->when($filters['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($filters['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('consignment_id', 'like', '%'.$v.'%')->orWhere('tracking_code', 'like', '%'.$v.'%')))

            ->tap(Standard::on(dates: 'created_at', by: 'created_by'));

        // ⭐ সর্বমোট — ছাঁকা তালিকার COD (বাতিল পার্সেল বাদ) আর উঠে আসা টাকা ([[GrandTotals]]; ba1 লাল, CO 20 Dec 2026)
        $grand = $this->grandTotals(clone $list, [
            'cod' => "CASE WHEN t.status <> '".ShipmentStatus::CANCELLED->value."' THEN t.cod_amount ELSE 0 END",
            'collected' => 'COALESCE(t.collected, 0)',
        ]);
        $rows = $list->with('order.salesOrder')->latest('id')->paginate(\App\Core\Support\PerPage::of())->withQueryString();

        // ⓘ কুরিয়ারের কাছে পড়ে থাকা COD — পৌঁছেছে, টাকা উঠেছে, কিন্তু settlement-এ এখনো মেলেনি (রসিদ আছে কিনা দেখে)
        $owed = Shipment::query()->whereIn('online_order_id', OnlineOrder::viewedIds())->whereIn('status', [ShipmentStatus::DELIVERED->value, ShipmentStatus::PARTIAL->value])
            ->selectRaw('courier, COUNT(*) as n, COALESCE(SUM(collected), 0) as collected, COALESCE(SUM(courier_fee), 0) as fees, SUM(CASE WHEN cod_voucher_id IS NULL AND collected > 0 THEN 1 ELSE 0 END) as not_booked')
            ->groupBy('courier')->get();

        return view('commerce::shipment.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'grand' => $grand,
            'owed' => $owed,
            'filters' => $filters,
        ]);
    }

    public function book(Request $request, OnlineOrder $order): RedirectResponse
    {
        $data = $request->validate([
            'courier_id' => ['required', 'integer'],
            'zone_id' => ['nullable', 'integer'],
            'weight_grams' => ['required', 'integer', 'min:1', 'max:100000'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        $account = CourierAccount::query()->findOrFail($data['courier_id']);
        $zone = isset($data['zone_id']) ? DeliveryZone::query()->findOrFail($data['zone_id']) : null;
        $shipment = $this->shipments->book($order, $account, $zone, (int) $data['weight_grams'], $data['note'] ?? null);

        return back()->with('saved', __('commerce::shipment.booked', ['courier' => __('commerce::shipment.courier.'.$shipment->courier), 'no' => $shipment->consignment_id]));
    }

    public function refresh(Shipment $shipment): RedirectResponse
    {
        $fresh = $this->shipments->refresh($shipment);

        return back()->with('saved', __('commerce::shipment.checked', ['status' => __('commerce::shipment.status.'.$fresh->status->value)]));
    }

    public function collected(Request $request, Shipment $shipment): RedirectResponse
    {
        $data = $request->validate(['collected' => ['required', 'numeric', 'gt:0', 'max:99999999']]);
        $this->shipments->recordCollected($shipment, (string) $data['collected']);

        return back()->with('saved', __('commerce::shipment.collected_saved'));
    }

    /** ⓘ টাকা উঠেছে কিন্তু খাতায় ওঠেনি — আবার চেষ্টা; একবারই বসে */
    public function bookCod(Shipment $shipment): RedirectResponse
    {
        $voucher = $this->shipments->bookCod($shipment);

        return back()->with('saved', $voucher !== null
            ? __('commerce::payment.booked', ['no' => $voucher->document_no])
            : __('commerce::payment.not_booked', ['why' => (string) $shipment->fresh()?->books_note]));
    }
}
