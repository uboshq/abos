<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\ProductUnit;
use App\Modules\SalesIntel\Models\Distributor;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\Outlet;
use App\Modules\SalesIntel\Models\SalesRoute;
use App\Modules\SalesIntel\Models\TeamMember;
use App\Modules\SalesIntel\Services\EntryRules;
use App\Modules\SalesIntel\Services\EntryService;
use App\Modules\SalesIntel\Services\ProductRates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * সেকেন্ডারি (IMS) আর প্রাইমারি এন্ট্রির পর্দা — নমুনা v2-এর পর্দা ২ ও ৩ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ পর্দা কার্টন + পিস নেয়, পাঠায় পিসে (`lines[i][qty]` …); কার্টনের মাপ পণ্যের সবচেয়ে বড় একক ([[ProductUnit]] factor)।
 * ⓘ কোন পথ খোলা (পণ্য ধরে / মোট টাকায়) তা মালিকের সুইচ ঠিক করে ([[EntryRules::modesFor()]]); বন্ধ পথের ট্যাব নিষ্ক্রিয়।
 * ⛔ সার্ভারই আবার হিসাব করে ([[EntryCalculator]]) — পর্দার যোগফল কেবল দেখানোর জন্য।
 */
final class EntryController implements HasMiddleware
{
    /** পণ্যের সারির পর্দা — সেকেন্ডারি, প্রাইমারি (নমুনা v2), ডেলিভারি আর ফেরত (নমুনা v3); আদায়ের নিজের পর্দা ([[CollectionController]]) */
    public const SCREEN_KINDS = ['secondary', 'primary', 'delivery', 'return'];

    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly EntryRules $rules,
        private readonly EntryService $entries,
    ) {}

    public static function middleware(): array
    {
        return [new Middleware('can:sales_intel.entry.create')];
    }

    public function create(Request $request, string $kind): View
    {
        abort_unless(in_array($kind, self::SCREEN_KINDS, true), 404);

        return $this->form($request, $kind, null);
    }

    public function edit(Request $request, Entry $entry): View
    {
        abort_unless(in_array($entry->kind, self::SCREEN_KINDS, true), 404);
        abort_unless((int) $entry->getAttribute('created_by') === (int) $request->user()?->id || $request->user()?->can('sales_intel.entry.approve'), 403);

        return $this->form($request, $entry->kind, $entry->load('lines'));
    }

    public function store(Request $request, string $kind): RedirectResponse
    {
        abort_unless(in_array($kind, self::SCREEN_KINDS, true), 404);

        return $this->keep($request, $kind, null);
    }

    public function update(Request $request, Entry $entry): RedirectResponse
    {
        abort_unless((int) $entry->getAttribute('created_by') === (int) $request->user()?->id, 403);

        return $this->keep($request, $entry->kind, $entry);
    }

    private function keep(Request $request, string $kind, ?Entry $entry): RedirectResponse
    {
        // ⛔ কোনো অঙ্ক মাইনাস নয় — ফোনের পথ ([[EntryPayload]]) আগে থেকেই min:0; ওয়েবের পাতায় ছিল না (চূড়ান্ত নিরীক্ষা, ২৪ ডিসেম্বর ২০২৬)
        $request->validate([
            'mode' => ['required', 'in:product,value'],
            'entry_date' => ['required', 'date'],
            'distributor_id' => ['required', 'integer'],
            'sr_member_id' => ['nullable', 'integer'],
            'route_id' => ['nullable', 'integer'],
            'reference' => ['nullable', 'string', 'max:64'],
            'note' => ['nullable', 'string', 'max:1000'],
            'outlet_count' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'gross' => ['nullable', 'numeric', 'min:0'],
            'return' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'lines' => ['array', 'max:300'],
            'lines.*.product_id' => ['required', 'integer'],
            'lines.*.qty' => ['required', 'numeric', 'min:0'],
            'lines.*.qty_returned' => ['nullable', 'numeric', 'min:0'],
            'lines.*.qty_free' => ['nullable', 'numeric', 'min:0'],
            'lines.*.rate' => ['required', 'numeric', 'min:0'],
            'lines.*.qty_reached' => ['nullable', 'numeric', 'min:0'],
            'lines.*.reason' => ['nullable', 'string', 'max:12'],
            'outlet_id' => ['nullable', 'integer'],
        ]);

        // ⛔ ডিস্ট্রিবিউটর, SR আর রুট এই কোম্পানির — কোম্পানির ছাঁকা মডেল দিয়ে খোঁজা (অন্য কোম্পানির id মানে 404)
        $distributor = Distributor::query()->where('is_active', true)->findOrFail($request->integer('distributor_id'));
        $sr = $request->filled('sr_member_id') ? TeamMember::query()->where('position', 'sr')->findOrFail($request->integer('sr_member_id')) : null;
        $route = $request->filled('route_id') ? SalesRoute::query()->where('distributor_id', $distributor->id)->findOrFail($request->integer('route_id')) : null;
        // ⛔ দোকান একই ডিস্ট্রিবিউটরের — অন্যের দোকানে ডেলিভারি/ফেরত নয়
        $outlet = $request->filled('outlet_id') ? Outlet::query()->where('distributor_id', $distributor->id)->findOrFail($request->integer('outlet_id')) : null;
        $lines = collect($request->input('lines', []))
            ->filter(fn ($l) => is_array($l) && is_numeric($l['qty'] ?? null) && bccomp((string) $l['qty'], '0', 3) > 0)
            ->map(fn (array $l) => [
                'product_id' => Product::query()->findOrFail((int) $l['product_id'])->id,
                'qty' => (string) $l['qty'], 'qty_returned' => (string) ($l['qty_returned'] ?? '0'),
                'qty_free' => (string) ($l['qty_free'] ?? '0'), 'rate' => (string) $l['rate'],
                'qty_reached' => isset($l['qty_reached']) ? (string) $l['qty_reached'] : null, 'reason' => $l['reason'] ?? null,
            ])->values()->all();

        $saved = $this->entries->save([
            'kind' => $kind,
            'mode' => PhoneInput::posted($request, 'mode'),
            'entry_date' => PhoneInput::posted($request, 'entry_date'),
            'distributor_id' => $distributor->id,
            'sr_member_id' => $sr?->id,
            'route_id' => $route?->id,
            'outlet_id' => $outlet?->id,
            'source' => $kind === 'primary' ? 'office' : 'sr',
            'reference' => $request->input('reference'),
            'note' => $request->input('note'),
            'outlet_count' => $request->filled('outlet_count') ? $request->integer('outlet_count') : null,
            'gross' => $request->input('gross'),
            'return' => $request->input('return'),
            'discount' => $request->input('discount'),
            'lines' => $lines,
        ], $request->user(), $entry);

        if ($request->boolean('submit')) {
            $this->entries->submit($saved, $request->user());

            return redirect()->route('sales_intel.entries.create', $kind)->with('saved', __('sales_intel::message.entry_submitted'));
        }

        return redirect()->route('sales_intel.entries.edit', $saved)->with('saved', __('sales_intel::message.entry_drafted'));
    }

    private function form(Request $request, string $kind, ?Entry $entry): View
    {
        $products = Product::query()->orderBy('code')->get(['id', 'code', 'name_en', 'name_bn', 'sale_price', 'purchase_price']);
        $cartons = ProductUnit::query()->whereIn('product_id', $products->pluck('id'))->where('factor', '>', 1)
            ->get(['product_id', 'factor'])->groupBy('product_id')->map(fn ($units) => (string) $units->max('factor'));
        $rates = app(ProductRates::class)->forMany($kind, $products, $entry?->entry_date?->toDateString());

        return view('sales_intel::entry.form', [
            'menu' => $this->menu->forUser($request->user()),
            'kind' => $kind,
            'entry' => $entry,
            'modes' => $this->rules->modesFor($kind),
            'distributors' => Distributor::query()->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn (Distributor $d) => [$d->id => $d->code.' · '.$d->name])->all(),
            'srs' => TeamMember::query()->where('position', 'sr')->where('is_active', true)->orderBy('name')->get()->mapWithKeys(fn (TeamMember $m) => [$m->id => $m->name.' ('.$m->code.')'])->all(),
            'routes' => SalesRoute::query()->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn (SalesRoute $r) => [$r->id => $r->code.' · '.$r->name])->all(),
            'outlets' => Outlet::query()->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn (Outlet $o) => [$o->id => $o->code.' · '.$o->name])->all(),
            'products' => $products->map(fn (Product $p) => [
                'id' => $p->id, 'code' => $p->code, 'name' => $p->name_bn ?: $p->name_en,
                // ⓘ প্রাইমারি = ডিস্ট্রিবিউটর দর (DP), বাকি = দোকানের দর (TP) — পণ্য ও SKU-র দামের তালিকা থেকে, আজকের; না থাকলে ইনভেন্টরির দর
                'rate' => $rates[$p->id],
                'carton' => $cartons->get($p->id, '1'),
            ])->values()->all(),
        ]);
    }
}
