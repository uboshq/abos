<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\DocumentStatus;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Sales\Models\DeliveryState;
use App\Modules\Sales\Models\Shipment;
use App\Modules\Sales\Services\DeliveryStage;
use App\Modules\Sales\Services\DeliveryStageService;
use App\Modules\Sales\Services\TripPacking;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * লোডিং শিট — ট্রিপ ধরে, কোন গাড়িতে কোন চালানের কোন মাল উঠছে (মালিকের "Delivery Processing" নকশা,
 * ২৮ সেপ্টেম্বর ২০২৬, রাত)।
 *
 * ⓘ ট্রিপই শিট: নতুন কাগজ নয়, ট্রিপের খাতার ([[Shipment]]) গুদাম-মুখী রূপ — মাল তোলার লোক
 * দেখেন কী তুলবেন, ছাপা হাতে নেন, আর তোলা শেষে "লোডিং নিশ্চিত" চাপেন।
 * ⭐ "লোডিং নিশ্চিত" ট্রিপের চালানগুলোকে "প্যাক হয়েছে" ধাপে নেয় ([[DeliveryStage::PACKED]]) — কেবল
 * যেগুলো এখনো বরাদ্দ বা তোলার ধাপে; যা আগেই প্যাক, তা যেমন আছে। ⛔ রওনা হয়ে যাওয়া ট্রিপে নয়।
 */
class LoadingSheetController extends Controller implements HasMiddleware
{
    /** যে ধাপ থেকে "লোডিং নিশ্চিত" প্যাকে নেয়। */
    public const LOADABLE = TripPacking::LOADABLE;

    public function __construct(
        private readonly DeliveryStageService $stages,
        private readonly MenuBuilder $menu,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:sales.shipment.view', only: ['index', 'show']),
            // ⓘ ধাপ বদলানো ডেলিভারির চাবির কাজ — ঠিক যেমন চালানের পাতায়
            new Middleware('can:sales.delivery.update', only: ['confirm']),
        ];
    }

    public function index(Request $request): View
    {
        // ⓘ গুদামের কাজ খোলা ট্রিপে — যেগুলো এখনো বেরোয়নি; বেরোনোগুলো ডিসপ্যাচ রেজিস্টারে
        // ⭐ সব তালিকার একই ছাঁকনি আর কাজের খোঁজা (মালিকের অডিট, ২৫ নভেম্বর ২০২৬; [[Columns]])
        $base = fn () => Shipment::query()->where('status', DocumentStatus::DRAFT)
            ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($q, $term) => $q->where(
                fn ($w) => $w->where('document_no', 'like', "%{$term}%")->orWhere('vehicle_no', 'like', "%{$term}%")->orWhere('driver_name', 'like', "%{$term}%")));
        $filters = Columns::set([
            Columns::between(__('core.table.date'), 'trx_date'),
            Columns::is('vehicle', __('sales::field.vehicle_no'), 'vehicle_no', Shipment::query()->where('status', DocumentStatus::DRAFT)->distinct()->pluck('vehicle_no')->filter()->mapWithKeys(fn ($v) => [$v => $v])->all()),
        ]);
        $trips = $base();
        $filters = $filters->plus(Standard::facets($base(), picks: ['status' => [__('core.list_filter.status'), 'status', 'core.status.']], branch: 'branch_id', of: ['warehouse_id'], by: 'created_by'));
        $filters->apply($trips, $request);
        $trips = $trips->withCount('lines')
            // ⭐ পুরো বারের সাজানো ([[ListSort]], ২৭ নভেম্বর ২০২৬) — প্রথমটা আগের ক্রম
            ->tap(fn ($q) => ListSort::apply($q, $request, ['newest' => ['trx_date', 'desc'], 'oldest' => ['trx_date', 'asc']]))
            ->paginate(PerPage::of())
            ->withQueryString();

        return view('sales::loading.index', [
            'menu' => $this->menu->forUser($request->user()),
            'trips' => $trips,
            'filters' => Panel::of($filters, $base, $request),
        ]);
    }

    public function show(Request $request, Shipment $shipment): View
    {
        $shipment->load(['lines.challan.customer.location.parent', 'lines.challan.customer.branch', 'lines.challan.lines.product.unit', 'lines.challan.lines.batch']);

        $stages = DeliveryState::query()
            ->whereIn('delivery_challan_id', $shipment->lines->pluck('delivery_challan_id'))
            ->pluck('stage', 'delivery_challan_id');

        return view('sales::loading.show', [
            'menu' => $this->menu->forUser($request->user()),
            'trip' => $shipment,
            'stages' => $stages,
            'totals' => self::productTotals($shipment),
        ]);
    }

    /**
     * ⭐ লোডিং নিশ্চিত — ট্রিপের চালানগুলো "প্যাক হয়েছে"-তে, একসাথে (একটা আটকালে কোনোটাই নয়)।
     */
    public function confirm(Request $request, Shipment $shipment): RedirectResponse
    {
        // ⓘ ফোনের লোডিং শিটের একই সেবা ([[TripPacking]])
        $moved = app(TripPacking::class)->pack($shipment);

        return redirect()
            ->route('sales.loading_sheet.show', $shipment)
            ->with('saved', __('sales::loading.confirmed', ['count' => $moved, 'no' => $shipment->document_no]));
    }

    /**
     * পণ্য ধরে যোগফল — গাড়িতে কোন পণ্য মোট কত (পরিমাণ + ফ্রি), সব চালান মিলিয়ে।
     *
     * ⭐ লট ধরে ভাগ — ধাপ ৪ (মালিক, ৬ অক্টোবর ২০২৬: "পণ্য ধরে কত তুলতে হবে"): তোলার লোককে কোন লট থেকে কত, সেটাও
     * জানতে হয়; `lots` = লট → পরিমাণ (+ফ্রি), লট-ছাড়া মাল লটের ঘরে নেই। পর্দা, ছাপা আর ফোন — তিনটাই এটা পড়ে।
     *
     * ⓘ `for` = কার জন্য — "দোকান (চালান)" → পরিমাণ (+ফ্রি); ছাপায় নামের নিচে।
     *
     * @return list<array{product: string, unit: string, qty: string, free: string, lots: array<string, string>, for: array<string, string>}>
     */
    public static function productTotals(Shipment $shipment): array
    {
        $totals = [];

        foreach ($shipment->lines as $tripLine) {
            foreach ($tripLine->challan?->lines ?? [] as $line) {
                $key = (int) $line->product_id;
                $totals[$key] ??= [
                    'product' => (string) $line->product?->name(),
                    'unit' => (string) ($line->product?->unit?->name() ?? ''),
                    'qty' => '0',
                    'free' => '0',
                    'lots' => [],
                    'for' => [],
                ];
                $totals[$key]['qty'] = bcadd($totals[$key]['qty'], (string) $line->delivered_qty, 4);
                $totals[$key]['free'] = bcadd($totals[$key]['free'], (string) ($line->free_qty ?? '0'), 4);

                // ⭐ "নাম · পয়েন্ট · শাখা" — মালিক, ১৯ অক্টোবর ২০২৬ (স্থায়ী নিয়ম); জায়গা উপরে একবারে তোলা
                $who = trim(($tripLine->challan?->customer?->nameWithPoint() ?? '').' ('.($tripLine->challan?->document_no ?? '').')');
                $totals[$key]['for'][$who] = bcadd($totals[$key]['for'][$who] ?? '0',
                    bcadd((string) $line->delivered_qty, (string) ($line->free_qty ?? '0'), 4), 4);

                $lot = (string) ($line->batch?->batch_no ?? '');
                if ($lot !== '') {
                    $totals[$key]['lots'][$lot] = bcadd($totals[$key]['lots'][$lot] ?? '0',
                        bcadd((string) $line->delivered_qty, (string) ($line->free_qty ?? '0'), 4), 4);
                }
            }
        }

        return array_values($totals);
    }
}
