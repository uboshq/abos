<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Modules\Restaurant\Services\RestaurantBranch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Restaurant\Models\MenuCard;
use App\Modules\Restaurant\Models\MenuCardItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ রেস্টুরেন্ট › মেনু ব্যবস্থাপনা (১৭ ডিসেম্বর ২০২৬) — কার্ড (দিন, সময়, পথ) আর তার পদ (অংশ, দাম, আজ শেষ)।
 * ⓘ পদ মানে মজুদের পণ্য — রেসিপি, দাম আর বিল একই পণ্য ধরে চলে; নতুন দামের নিয়ম নয়, কেবল কার্ডের দাম।
 * ⛔ দেখা `restaurant.view`; বদল `restaurant.card.manage`; "আজ শেষ" সার্ভিসের লোকও চাপেন (`restaurant.order.manage`)।
 */
final class MenuCardController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:restaurant.view'),
            new Middleware('can:restaurant.card.manage', only: ['store', 'update', 'addItem', 'updateItem', 'removeItem']),
            new Middleware('can:restaurant.order.manage', only: ['availability']),
        ];
    }

    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $branches = RestaurantBranch::reachable();
        // ⭐ ABOS-এর তালিকার ছাঁচ — শাখা, পথ, চালু ধরে গোনা ছাঁকনি ([[Panel::of()]]); নাগালের দেয়াল (`inReach`) base-এ
        $set = new \App\Core\ListFilter\FilterSet([
            \App\Modules\Restaurant\Support\RestaurantLists::choice('branch', __('restaurant::cards.branch'), ['all' => __('restaurant::cards.all_branches')] + $branches->mapWithKeys(fn ($b) => [(string) $b->id => $b->name()])->all(),
                'branch_id', 'teal', '🏬', fn ($w, string $v) => $v === 'all' ? $w->whereNull('branch_id') : $w->where('branch_id', (int) $v)),
            \App\Modules\Restaurant\Support\RestaurantLists::choice('channel', __('restaurant::cards.channel'), collect(MenuCard::CHANNELS)->mapWithKeys(fn ($c) => [$c => __('restaurant::cards.channel_'.$c)])->all(), 'channel', 'blue', '◆'),
            \App\Modules\Restaurant\Support\RestaurantLists::yesNo('active', __('restaurant::cards.active'), 'is_active'),
        ]);
        $base = fn () => MenuCard::query()->inReach()
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('code', 'like', '%'.$q.'%')->orWhere('name_en', 'like', '%'.$q.'%')->orWhere('name_bn', 'like', '%'.$q.'%')));
        $query = $base()->withCount('items');
        $set->apply($query, $request);
        $sort = \App\Modules\Restaurant\Support\RestaurantLists::sort($query, $request, ['code' => fn ($w) => $w->orderBy('sort')->orderBy('code'), 'name' => fn ($w) => $w->orderBy('name_en'), 'recent' => fn ($w) => $w->orderByDesc('id')]);
        $cards = $query->paginate(\App\Core\Support\PerPage::of())->withQueryString();
        $now = now();

        return view('restaurant::cards.index', [
            'menu' => $this->menu->forUser($request->user()),
            'cards' => $cards,
            'sort' => $sort,
            'filters' => \App\Core\ListFilter\Panel::of($set, $base, $request),
            'openNow' => $cards->getCollection()->filter(fn (MenuCard $c) => $c->isOpenAt($now))->pluck('id')->all(),
            'branches' => $branches,
            'channels' => MenuCard::CHANNELS,
            'canManage' => (bool) $request->user()?->can('restaurant.card.manage'),
        ]);
    }

    public function show(Request $request, int $card): View
    {
        $row = MenuCard::query()->inReach()->findOrFail($card);

        $q = trim((string) $request->query('q', ''));
        $sections = MenuCardItem::query()->where('menu_card_id', $row->id)->whereNotNull('section')->distinct()->orderBy('section')->pluck('section')->all();
        // ⭐ কার্ডের পদ — ABOS-এর তালিকার ছাঁচ: অংশ আর "পাওয়া যায়" ধরে গোনা ছাঁকনি ([[Panel::of()]])
        $set = new \App\Core\ListFilter\FilterSet([
            \App\Modules\Restaurant\Support\RestaurantLists::choice('section', __('restaurant::cards.section'), array_combine($sections, $sections) ?: [], 'section', 'teal', '▦'),
            \App\Modules\Restaurant\Support\RestaurantLists::yesNo('available', __('restaurant::cards.available'), 'is_available'),
        ]);
        $base = fn () => MenuCardItem::query()->where('menu_card_id', $row->id)
            ->when($q !== '', fn ($w) => $w->whereHas('product', fn ($p) => $p->where('code', 'like', '%'.$q.'%')->orWhere('name_en', 'like', '%'.$q.'%')->orWhere('name_bn', 'like', '%'.$q.'%')));
        $items = $base()->with('product');
        $set->apply($items, $request);
        $sort = \App\Modules\Restaurant\Support\RestaurantLists::sort($items, $request, ['code' => fn ($w) => $w->orderBy('section')->orderBy('sort')->orderBy('id'), 'recent' => fn ($w) => $w->orderByDesc('id')]);

        return view('restaurant::cards.show', [
            'menu' => $this->menu->forUser($request->user()),
            'card' => $row,
            'sort' => $sort,
            'filters' => \App\Core\ListFilter\Panel::of($set, $base, $request),
            'items' => $items->paginate(\App\Core\Support\PerPage::of())->withQueryString(),
            'products' => Product::query()->active()->orderBy('code')->limit(800)->get(['id', 'code', 'name_en', 'name_bn', 'sale_price']),
            'canManage' => (bool) $request->user()?->can('restaurant.card.manage'),
            'canServe' => (bool) $request->user()?->can('restaurant.order.manage'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $card = MenuCard::query()->create($this->validated($request, null) + ['company_id' => CompanyContext::id(), 'is_active' => true]);

        return redirect()->route('restaurant.card.show', $card->id)->with('status', __('restaurant::cards.saved'));
    }

    public function update(Request $request, int $card): RedirectResponse
    {
        $row = MenuCard::query()->inReach()->findOrFail($card);
        $row->update($this->validated($request, $row) + ['is_active' => $request->boolean('is_active')]);

        return redirect()->route('restaurant.card.index')->with('status', __('restaurant::cards.saved'));
    }

    public function addItem(Request $request, int $card): RedirectResponse
    {
        $row = MenuCard::query()->inReach()->findOrFail($card);
        $data = $request->validate([
            'product' => ['required', 'string', 'max:80'],
            'section' => ['nullable', 'string', 'max:40'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ]);

        $code = trim(explode(' · ', (string) $data['product'])[0]);
        $product = Product::query()->where('code', $code)->first();
        if ($product === null) {
            throw ValidationException::withMessages(['product' => __('restaurant::cards.no_product')]);
        }
        if (MenuCardItem::query()->where('menu_card_id', $row->id)->where('product_id', $product->id)->exists()) {
            throw ValidationException::withMessages(['product' => __('restaurant::cards.already_on')]);
        }

        MenuCardItem::query()->create(['company_id' => CompanyContext::id(), 'menu_card_id' => $row->id, 'product_id' => $product->id,
            'section' => filled($data['section'] ?? null) ? trim((string) $data['section']) : null,
            'price' => filled($data['price'] ?? null) ? (string) $data['price'] : null, 'is_available' => true,
            'sort' => (int) MenuCardItem::query()->where('menu_card_id', $row->id)->max('sort') + 1]);

        return redirect()->route('restaurant.card.show', $row->id)->with('status', __('restaurant::cards.item_added'));
    }

    public function updateItem(Request $request, int $item): RedirectResponse
    {
        $row = MenuCardItem::query()->whereHas('card', fn ($q) => $q->inReach())->findOrFail($item);
        $data = $request->validate([
            'section' => ['nullable', 'string', 'max:40'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);
        $row->update(['section' => filled($data['section'] ?? null) ? trim((string) $data['section']) : null,
            'price' => filled($data['price'] ?? null) ? (string) $data['price'] : null, 'sort' => (int) ($data['sort'] ?? $row->sort)]);

        return redirect()->route('restaurant.card.show', $row->menu_card_id)->with('status', __('restaurant::cards.saved'));
    }

    public function removeItem(int $item): RedirectResponse
    {
        $row = MenuCardItem::query()->whereHas('card', fn ($q) => $q->inReach())->findOrFail($item);
        $cardId = $row->menu_card_id;
        $row->delete();

        return redirect()->route('restaurant.card.show', $cardId)->with('status', __('restaurant::cards.item_removed'));
    }

    /** ⭐ "আজ শেষ" (86) — আবার চাপলে ফেরে। */
    public function availability(int $item): RedirectResponse
    {
        $row = MenuCardItem::query()->whereHas('card', fn ($q) => $q->inReach())->findOrFail($item);
        $row->update(['is_available' => ! $row->is_available]);

        return back()->with('status', __($row->is_available ? 'restaurant::cards.back_on' : 'restaurant::cards.sold_out'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?MenuCard $row): array
    {
        $companyId = CompanyContext::id();
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('rest_menu_cards', 'code')->where('company_id', $companyId)->ignore($row?->id)],
            'name_bn' => ['nullable', 'string', 'max:80'],
            'name_en' => ['required', 'string', 'max:80'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('company_id', $companyId),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (filled($value) && ! RestaurantBranch::allowed((int) $value)) {
                        $fail(__('restaurant::orders.no_branch'));
                    }
                }],
            'channel' => ['required', Rule::in(MenuCard::CHANNELS)],
            'days' => ['required', 'array', 'min:1'],
            'days.*' => ['integer', 'between:1,7'],
            'starts_at' => ['nullable', 'date_format:H:i', 'required_with:ends_at'],
            'ends_at' => ['nullable', 'date_format:H:i', 'required_with:starts_at', 'different:starts_at'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $days = array_unique(array_map('intval', $data['days']));
        sort($days);

        return ['code' => strtoupper(trim((string) $data['code'])), 'name_bn' => $data['name_bn'] ?? null, 'name_en' => (string) $data['name_en'],
            'branch_id' => isset($data['branch_id']) ? (int) $data['branch_id'] : null, 'channel' => (string) $data['channel'],
            'days' => implode('', $days), 'starts_at' => $data['starts_at'] ?? null, 'ends_at' => $data['ends_at'] ?? null,
            'sort' => (int) ($data['sort'] ?? 0)];
    }
}
