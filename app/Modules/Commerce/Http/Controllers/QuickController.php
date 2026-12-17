<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\Hub;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Rider;
use App\Modules\Commerce\Models\RiderRun;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontWarehouse;
use App\Modules\Commerce\Services\QuickCommerce;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ D7 (29 Dec 2026) — কুইক কমার্স: তোলার সারি আর রাইডার (commerce.order.manage), হাব/রাইডার/পাওনা (commerce.quick.manage)।
 */
final class QuickController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly QuickCommerce $quick) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.order.manage', only: ['pickStart', 'pickDone', 'dispatch', 'step']),
            new Middleware('can:commerce.quick.manage', only: ['setup', 'saveHub', 'saveRider', 'pay', 'settle']),
        ];
    }

    public function index(Request $request): View
    {
        $hubId = $request->integer('hub') ?: null;
        $hubs = Hub::query()->whereIn('id', $this->quick->hubIds())->orderBy('name')->get();

        return view('commerce::quick.index', [
            'menu' => $this->menu->forUser($request->user()),
            'hubs' => $hubs,
            'hubId' => $hubId,
            'queue' => $this->quick->queue($hubId),
            'road' => $this->quick->onTheRoad($hubId),
            'riders' => Rider::query()->where('is_active', true)->orderBy('name')->get(),
            'load' => $hubs->mapWithKeys(fn (Hub $h) => [$h->id => $this->quick->openCount($h)])->all(),
        ]);
    }

    public function pickStart(Request $request, OnlineOrder $order): RedirectResponse
    {
        $this->quick->startPick($order, (int) $request->user()->id);

        return back()->with('saved', __('commerce::quick.saved.picking'));
    }

    public function pickDone(Request $request, OnlineOrder $order): RedirectResponse
    {
        $this->quick->donePick($order, (int) $request->user()->id);

        return back()->with('saved', __('commerce::quick.saved.picked'));
    }

    public function dispatch(Request $request, OnlineOrder $order): RedirectResponse
    {
        $data = $request->validate(['rider_id' => ['required', 'integer']]);
        $rider = Rider::query()->find($data['rider_id']) ?? throw ValidationException::withMessages(['rider_id' => __('commerce::quick.refuse.rider_not_here')]);
        $this->quick->dispatch($order, $rider, (int) $request->user()->id);

        return back()->with('saved', __('commerce::quick.saved.dispatched', ['rider' => $rider->name]));
    }

    public function step(Request $request, RiderRun $run): RedirectResponse
    {
        $data = $request->validate([
            'to' => ['required', Rule::in([RiderRun::OUT, RiderRun::DELIVERED, RiderRun::FAILED])],
            'note' => ['nullable', 'string', 'max:255'],
        ]);
        // ⛔ উপরে বাছা শাখার হাবের যাত্রা কেবল
        abort_unless(in_array((int) $run->order?->hub_id, $this->quick->hubIds(), true), 404);
        $this->quick->step($run, $data['to'], $data['note'] ?? null);

        return back()->with('saved', __('commerce::quick.saved.step.'.$data['to']));
    }

    public function setup(Request $request): View
    {
        $shops = Storefront::query()->when(CompanyContext::branchId(), fn ($q, $b) => $q->where('branch_id', $b))->orderBy('code')->get();

        return view('commerce::quick.setup', [
            'menu' => $this->menu->forUser($request->user()),
            'shops' => $shops,
            'warehouses' => StorefrontWarehouse::query()->with('warehouse')->whereIn('storefront_id', $shops->pluck('id'))->get()
                ->mapWithKeys(fn (StorefrontWarehouse $w) => [$w->warehouse_id => (string) ($w->warehouse?->code.' · '.$w->warehouse?->name_en)])->all(),
            'hubs' => Hub::query()->with(['storefront', 'warehouse'])->whereIn('storefront_id', $shops->pluck('id'))->orderBy('name')->get(),
            'riders' => Rider::query()->with('hub')->orderBy('name')->get(),
        ]);
    }

    public function saveHub(Request $request, ?Hub $hub = null): RedirectResponse
    {
        abort_if($hub !== null && ! in_array((int) $hub->id, $this->quick->hubIds(), true), 404);
        $data = $request->validate([
            'storefront_id' => ['required', 'integer'],
            'warehouse_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:80'],
            'areas' => ['required', 'string', 'max:4000'],
            'promise_minutes' => ['required', 'integer', 'between:5,240'],
            'opens_at' => ['nullable', 'date_format:H:i', 'required_with:closes_at'],
            'closes_at' => ['nullable', 'date_format:H:i', 'required_with:opens_at', 'different:opens_at'],
            'max_open' => ['nullable', 'integer', 'between:0,1000'],
        ]);

        $shop = Storefront::query()->when(CompanyContext::branchId(), fn ($q, $b) => $q->where('branch_id', $b))->find($data['storefront_id']);

        // ⛔ হাবের গুদাম দোকানের নিজের গুদামের একটা — নইলে দোকানের মজুদের হিসাব ভাঙে
        if ($shop === null || ! $shop->warehouses()->where('warehouse_id', $data['warehouse_id'])->exists()) {
            throw ValidationException::withMessages(['warehouse_id' => __('commerce::quick.refuse.not_shop_warehouse')]);
        }

        $taken = Hub::query()->where('storefront_id', $shop->id)->where('warehouse_id', $data['warehouse_id'])->when($hub, fn ($q) => $q->whereKeyNot($hub->id))->exists();

        if ($taken) {
            throw ValidationException::withMessages(['warehouse_id' => __('commerce::quick.refuse.hub_taken')]);
        }

        $areas = collect(preg_split('/[,\n]+/u', $data['areas']) ?: [])->map(fn ($a) => trim(preg_replace('/\s+/u', ' ', $a) ?? ''))
            ->filter(fn ($a) => $a !== '' && mb_strlen($a) <= 80)->unique(fn ($a) => Hub::key($a))->values()->take(200)->all();

        if ($areas === []) {
            throw ValidationException::withMessages(['areas' => __('commerce::quick.refuse.no_areas')]);
        }

        $values = [
            'storefront_id' => $shop->id,
            'warehouse_id' => (int) $data['warehouse_id'],
            'name' => $data['name'],
            'areas' => $areas,
            'promise_minutes' => (int) $data['promise_minutes'],
            'opens_at' => $data['opens_at'] ?? null,
            'closes_at' => $data['closes_at'] ?? null,
            'max_open' => (int) ($data['max_open'] ?? 0),
            'is_active' => $request->boolean('is_active'),
        ];

        $hub === null ? Hub::query()->create($values + ['company_id' => CompanyContext::id()]) : $hub->update($values);

        return back()->with('saved', __('commerce::quick.saved.hub'));
    }

    public function saveRider(Request $request, ?Rider $rider = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'regex:/^(?:\+?88)?01[3-9]\d{8}$/', Rule::unique('commerce_riders', 'phone')
                ->where('company_id', CompanyContext::id())->ignore($rider?->id)],
            'hub_id' => ['nullable', 'integer', Rule::in($this->quick->hubIds())],
            'pay_per_drop' => ['required', 'numeric', 'min:0', 'max:100000'],
        ]);

        $values = ['hub_id' => $data['hub_id'] ?? null, 'name' => $data['name'], 'phone' => $data['phone'],
            'pay_per_drop' => (string) $data['pay_per_drop'], 'is_active' => $request->boolean('is_active')];

        $rider === null ? Rider::query()->create($values + ['company_id' => CompanyContext::id()]) : $rider->update($values);

        return back()->with('saved', __('commerce::quick.saved.rider'));
    }

    public function pay(Request $request): View
    {
        return view('commerce::quick.pay', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $this->quick->paySheet(),
            'riders' => Rider::query()->get()->keyBy('id'),
            'recent' => RiderRun::query()->with(['rider', 'order.salesOrder'])->whereNotNull('settled_at')->latest('settled_at')->limit(50)->get(),
        ]);
    }

    public function settle(Request $request, Rider $rider): RedirectResponse
    {
        $data = $request->validate(['ref' => ['required', 'string', 'max:60']]);
        $n = $this->quick->settle($rider, $data['ref'], (int) $request->user()->id);

        return back()->with('saved', __('commerce::quick.saved.settled', ['n' => $n, 'rider' => $rider->name]));
    }
}
