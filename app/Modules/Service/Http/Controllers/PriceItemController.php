<?php

declare(strict_types=1);

namespace App\Modules\Service\Http\Controllers;

use App\Core\Concerns\AuthorizesResource;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\Actor;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Inventory\Models\Product;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\PriceItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ S5 — সেবার দামের তালিকা (পরিকল্পনার অংশ ১০): মডেল ধরে কাজ, মজুরি, যন্ত্রাংশ, সময়, মেরামতের ওয়ারেন্টি আর ধাপ (SOP)।
 * ⓘ রোগনির্ণয়ের প্রস্তাবে এখান থেকে বেছে নেওয়া যায় ([[JobActionController::quote()]]) — প্রতিটা কাউন্টারে একই দাম।
 */
class PriceItemController extends Controller implements HasMiddleware
{
    use AuthorizesResource;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return static::resourcePermissions(PriceItem::class, 'item');
    }

    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        $items = PriceItem::query()->with('part')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('name', 'like', "%{$q}%")->orWhere('model', 'like', "%{$q}%")
                ->orWhere('brand', 'like', "%{$q}%")->orWhere('fault', 'like', "%{$q}%")))
            ->orderByDesc('is_active')->orderBy('brand')->orderBy('model')->orderBy('name')
            ->tap(Standard::on(dates: 'created_at', active: 'is_active', by: 'created_by'))
            ->paginate(PerPage::of())->withQueryString();

        return view('service::price.index', ['menu' => $this->menu->forUser($request->user()), 'items' => $items]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new PriceItem(['is_active' => true]));
    }

    public function store(Request $request): RedirectResponse
    {
        PriceItem::query()->create([...$this->validated($request), 'created_by' => Actor::userId()]);

        return redirect()->route('service.price.index')->with('saved', __('service::message.price_saved'));
    }

    public function edit(Request $request, PriceItem $item): View
    {
        return $this->form($request, $item);
    }

    public function update(Request $request, PriceItem $item): RedirectResponse
    {
        $item->update($this->validated($request));

        return redirect()->route('service.price.index')->with('saved', __('service::message.price_saved'));
    }

    private function form(Request $request, PriceItem $item): View
    {
        return view('service::price.form', ['menu' => $this->menu->forUser($request->user()), 'item' => $item->loadMissing('part')]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'device_type' => ['nullable', Rule::in(JobCard::DEVICE_TYPES)],
            'brand' => ['nullable', 'string', 'max:60'],
            'model' => ['nullable', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:160'],
            'fault' => ['nullable', 'string', 'max:160'],
            'labour_price' => ['required', 'numeric', 'min:0', 'max:9999999'],
            'part_code' => ['nullable', 'string', 'max:60'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:6000'],
            'commission' => ['nullable', 'numeric', 'min:0', 'lte:labour_price'], // ⭐ ফাঁক ৮৪ — মজুরির বেশি নয়
            'warranty_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'steps' => ['nullable', 'string', 'max:4000'],
            'kit' => ['nullable', 'string', 'max:2000'], // ⭐ ফাঁক ৯৪ — প্রতি লাইনে "কোড সংখ্যা"
            'is_active' => ['nullable', 'boolean'],
        ]);

        // ⓘ যন্ত্রাংশ মজুদের পণ্য, কোড বা বারকোডে; ⛔ সেবা পণ্য যন্ত্রাংশ নয়
        $partId = null;
        $code = trim((string) ($data['part_code'] ?? ''));
        if ($code !== '') {
            $part = Product::query()->where('code', $code)->orWhere('barcode', $code)->first();
            if ($part === null || $part->isService()) {
                throw ValidationException::withMessages(['part_code' => __('service::validation.part_unknown', ['code' => $code])]);
            }
            $partId = $part->id;
        }
        unset($data['part_code']);

        // ⭐ ফাঁক ৯৪ — কিট: প্রতি লাইনে "কোড সংখ্যা" (সংখ্যা না দিলে ১); অচেনা বা সেবা-পণ্য হলে কোন লাইন তা বলে থামা
        $kit = [];
        foreach (preg_split('/\R+/', trim((string) ($data['kit'] ?? ''))) ?: [] as $n => $row) {
            $row = trim($row);
            if ($row === '') {
                continue;
            }
            $bits = preg_split('/\s+/', $row) ?: [];
            $qty = count($bits) > 1 && is_numeric(end($bits)) ? (string) array_pop($bits) : '1';
            $kitCode = implode(' ', $bits);
            $product = Product::query()->where('code', $kitCode)->orWhere('barcode', $kitCode)->first();
            if ($product === null || $product->isService() || bccomp($qty, '0', 4) <= 0 || bccomp($qty, '999', 4) > 0) {
                throw ValidationException::withMessages(['kit' => __('service::validation.kit_line_bad', ['line' => $n + 1, 'code' => $kitCode])]);
            }
            $kit[] = ['product_id' => $product->id, 'qty' => bcadd($qty, '0', 4)];
        }
        $data['kit'] = $kit === [] ? null : array_slice($kit, 0, 20);

        foreach (['brand', 'model', 'fault', 'steps'] as $k) {
            $data[$k] = isset($data[$k]) && trim((string) $data[$k]) !== '' ? trim((string) $data[$k]) : null;
        }

        return [...$data, 'part_product_id' => $partId, 'is_active' => $request->boolean('is_active')];
    }
}
