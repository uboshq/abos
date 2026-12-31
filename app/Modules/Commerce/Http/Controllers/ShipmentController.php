<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Concerns\GrandTotals;
use App\Core\Engines\Print\PrintEngine;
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
use Illuminate\Http\Response;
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

    public const MAX_LABELS = 100;

    /** ⓘ কুরিয়ারের পার্সেলের চলতি দুই স্টিকার ([[PaperSize::LABEL_SIZES]]) */
    public const LABEL_PAPERS = ['label-100x150', 'label-100x100'];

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
            // ⭐ আগের বুকিংয়ের উত্তর হারিয়েছিল — কর্মী কুরিয়ারের পোর্টালে দেখেছেন, পার্সেলটা নেই
            'not_there' => ['nullable', 'boolean'],
        ]);

        $account = CourierAccount::query()->findOrFail($data['courier_id']);
        $zone = isset($data['zone_id']) ? DeliveryZone::query()->findOrFail($data['zone_id']) : null;
        $shipment = $this->shipments->book($order, $account, $zone, (int) $data['weight_grams'], $data['note'] ?? null, $request->boolean('not_there'));

        return back()->with('saved', __('commerce::shipment.booked', ['courier' => __('commerce::shipment.courier.'.$shipment->courier), 'no' => $shipment->consignment_id]));
    }

    /** ⭐ কুরিয়ারের পোর্টালে আছে এমন পার্সেল — নম্বর লিখে অর্ডারের সাথে জোড়া; কুরিয়ারকে আবার ডাকা নয় ([[Shipments::recordBooked()]]) */
    public function record(Request $request, OnlineOrder $order): RedirectResponse
    {
        $data = $request->validate(['courier_id' => ['required', 'integer'], 'tracking' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/']]);
        $shipment = $this->shipments->recordBooked($order, CourierAccount::query()->findOrFail($data['courier_id']), $data['tracking']);

        return back()->with('saved', __('commerce::shipment.booked', ['courier' => __('commerce::shipment.courier.'.$shipment->courier), 'no' => $shipment->consignment_id]));
    }

    public function cancel(Shipment $shipment): RedirectResponse
    {
        $this->shipments->cancel($shipment);

        return back()->with('saved', __('commerce::shipment.cancelled'));
    }

    /** ⭐ কুরিয়ারের দিকে বাতিল হওয়া পার্সেলের মাল আবার আমাদের কাছে — অর্ডার আবার পাঠানোর জন্য তৈরি */
    public function takeBack(Shipment $shipment): RedirectResponse
    {
        $this->shipments->takeBack($shipment);

        return back()->with('saved', __('commerce::shipment.taken_back'));
    }

    /**
     * ⭐ পার্সেলের গায়ের লেবেল — এক পার্সেল এক স্টিকার: পার্সেল নম্বরের বারকোড, প্রাপক, ফোন, ঠিকানা, কত টাকা তুলবে।
     * ⛔ বাতিল পার্সেলের লেবেল ছাপা হয় না; কেবল দেখা শাখার পার্সেল।
     */
    public function labels(Request $request, PrintEngine $print): Response
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX_LABELS],
            'ids.*' => ['required', 'string', 'uuid', 'distinct'],
            'paper' => ['nullable', Rule::in(self::LABEL_PAPERS)],
        ]);

        $rows = Shipment::query()->whereIn('online_order_id', OnlineOrder::viewedIds())->whereIn('public_id', $data['ids'])
            ->where('status', '!=', ShipmentStatus::CANCELLED->value)->with(['order.salesOrder', 'order.storefront'])->orderBy('id')->get();
        abort_if($rows->isEmpty(), 404);

        $pdf = $print->render(template: 'commerce::shipment.labels', data: ['title' => __('commerce::shipment.labels'), 'rows' => $rows],
            paper: $data['paper'] ?? self::LABEL_PAPERS[0]);

        return response($pdf, 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="parcel-labels-'.now()->format('Ymd-Hi').'.pdf"']);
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
