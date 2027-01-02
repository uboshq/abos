<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\FlashSale;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Services\FlashSales;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ D5চ (24 Dec 2026) — ফ্ল্যাশ সেল: তালিকা (অবস্থা, কতটা বিক্রি), খসড়া, সইয়ে পাঠানো, থামানো ([[FlashSales]])।
 */
final class FlashSaleController extends Controller implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly FlashSales $sales) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.flash.manage', except: ['index']),
        ];
    }

    public function index(Request $request): View
    {
        return view('commerce::flash.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => FlashSale::query()->with(['storefront', 'lines.product'])->whereIn('storefront_id', Storefront::viewedIds())->latest('id')
                ->tap(Standard::on(dates: 'created_at', picks: ['status' => [__('core.list_filter.status'), 'status', 'commerce::flash.phase.']], of: ['storefront_id'], by: 'created_by', find: ['name', 'storefront', 'lines.product']))->paginate(30),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new FlashSale(['starts_at' => now()->addHour()->startOfHour(), 'ends_at' => now()->addHours(3)->startOfHour()]));
    }

    public function edit(Request $request, FlashSale $flashSale): View
    {
        return $this->form($request, $flashSale->load('lines'));
    }

    public function store(Request $request): RedirectResponse
    {
        [$shop, $data, $lines] = $this->validated($request);
        $sale = $this->sales->save($shop, null, $data, $lines);

        return redirect()->route('commerce.flash.edit', $sale)->with('saved', __('commerce::flash.saved'));
    }

    public function update(Request $request, FlashSale $flashSale): RedirectResponse
    {
        [$shop, $data, $lines] = $this->validated($request);
        abort_if((int) $shop->id !== (int) $flashSale->storefront_id, 422);
        $this->sales->save($shop, $flashSale, $data, $lines);

        return back()->with('saved', __('commerce::flash.saved'));
    }

    public function submit(FlashSale $flashSale): RedirectResponse
    {
        $sale = $this->sales->submit($flashSale);

        return redirect()->route('commerce.flash.index')->with('saved', __($sale->status === FlashSale::PENDING ? 'commerce::flash.sent' : 'commerce::flash.approved_now'));
    }

    public function stop(FlashSale $flashSale): RedirectResponse
    {
        $this->sales->stop($flashSale);

        return back()->with('saved', __('commerce::flash.stopped'));
    }

    private function form(Request $request, FlashSale $sale): View
    {
        $shops = Storefront::query()->orderBy('code')->get();
        $productIds = StorefrontProduct::query()->where('published', true)->pluck('product_id')->unique();

        return view('commerce::flash.form', [
            'menu' => $this->menu->forUser($request->user()),
            'sale' => $sale,
            'shops' => $shops->mapWithKeys(fn (Storefront $s) => [$s->id => $s->code.' — '.$s->name()])->all(),
            'products' => Product::query()->whereIn('id', $productIds)->where('is_active', true)->orderBy('name_en')->limit(500)->get(['id', 'code', 'name_en'])
                ->mapWithKeys(fn (Product $p) => [$p->id => $p->code.' — '.$p->name_en])->all(),
        ]);
    }

    /** @return array{0: Storefront, 1: array{name: string, starts_at: string, ends_at: string}, 2: list<array{product_id: int, price: string, units_cap: ?string, per_buyer: ?string}>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'storefront_id' => ['required', 'integer', Rule::exists('commerce_storefronts', 'id')->where('company_id', \App\Core\Support\CompanyContext::id())],
            'name' => ['required', 'string', 'max:120'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at', 'before_or_equal:'.now()->addDays(31)->toDateTimeString()],
            'lines' => ['required', 'array', 'min:1', 'max:50'],
            'lines.*.product_id' => ['nullable', 'integer'],
            'lines.*.price' => ['nullable', 'numeric', 'gt:0', 'max:99999999'],
            'lines.*.units_cap' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
            'lines.*.per_buyer' => ['nullable', 'numeric', 'gt:0', 'max:1000'],
        ]);

        $lines = [];

        foreach ($data['lines'] as $l) {
            if (empty($l['product_id']) || ! isset($l['price']) || $l['price'] === '') {
                continue;
            }

            $lines[(int) $l['product_id']] = ['product_id' => (int) $l['product_id'], 'price' => (string) $l['price'],
                'units_cap' => isset($l['units_cap']) && $l['units_cap'] !== '' ? (string) $l['units_cap'] : null,
                'per_buyer' => isset($l['per_buyer']) && $l['per_buyer'] !== '' ? (string) $l['per_buyer'] : null];
        }

        return [Storefront::query()->findOrFail($data['storefront_id']),
            ['name' => $data['name'], 'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at']], array_values($lines)];
    }
}
