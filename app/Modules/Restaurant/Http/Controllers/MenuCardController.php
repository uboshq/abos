<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Http\Controllers;

use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Modules\Inventory\Models\Product;
use App\Modules\Restaurant\Http\Lists\RestaurantListFilters;
use App\Modules\Restaurant\Models\MenuCard;
use App\Modules\Restaurant\Models\MenuCardItem;
use App\Modules\Restaurant\Services\RestaurantBranch;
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
    /** Blank dish rows on a card page, and the most one page asks for. */
    public const ADD_ROWS = 5;

    public const MAX_ADD_ROWS = 50;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:restaurant.view'),
            new Middleware('can:restaurant.card.manage', only: ['create', 'store', 'edit', 'update', 'toggle', 'addItem', 'editItem', 'updateItem', 'removeItem']),
            new Middleware('can:restaurant.order.manage', only: ['availability']),
        ];
    }

    /** The house-rules list (CO, 19 Dec 2026): filter bar, search, sort, row "Action" menu, pages; new and edit open their own form. */
    public function index(Request $request): View
    {
        $q = trim(PhoneInput::text($request, 'q', ''));
        $list = MenuCard::query()->inReach()->with('branch')->withCount('items')
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('code', 'like', '%'.$q.'%')
                ->orWhere('name_en', 'like', '%'.$q.'%')->orWhere('name_bn', 'like', '%'.$q.'%')));
        ListSort::apply($list, $request, RestaurantListFilters::CARD_SORTS);
        $filters = RestaurantListFilters::cards();
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at'));
        $filters->apply($list, $request);
        $rows = $list->paginate(PerPage::of())->withQueryString();
        $now = now();

        return view('restaurant::cards.index', [
            'menu' => $this->menu->forUser($request->user()),
            'rows' => $rows,
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'sortOptions' => ListSort::labels(array_keys(RestaurantListFilters::CARD_SORTS)),
            'q' => $q,
            'openNow' => $rows->getCollection()->filter(fn (MenuCard $c) => $c->isOpenAt($now))->pluck('id')->all(),
            'canManage' => (bool) $request->user()?->can('restaurant.card.manage'),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new MenuCard(['channel' => 'all', 'days' => '1234567', 'sort' => 0, 'is_active' => true]));
    }

    public function edit(Request $request, int $card): View
    {
        return $this->form($request, MenuCard::query()->inReach()->findOrFail($card));
    }

    public function toggle(int $card): RedirectResponse
    {
        $row = MenuCard::query()->inReach()->findOrFail($card);
        $row->update(['is_active' => ! $row->is_active]);

        return back()->with('status', __('restaurant::cards.saved'));
    }

    public function show(Request $request, int $card): View
    {
        $row = MenuCard::query()->inReach()->findOrFail($card);
        $q = trim(PhoneInput::text($request, 'q', ''));
        // ⓘ the card's dishes as a house list (CO, 19 Dec 2026): section and "available" facets, search on the product, sort, pages
        $list = MenuCardItem::query()->where('menu_card_id', $row->id)->with('product')
            ->when($q !== '', fn ($w) => $w->whereHas('product', fn ($p) => $p->where(fn ($x) => $x->where('code', 'like', '%'.$q.'%')
                ->orWhere('name_en', 'like', '%'.$q.'%')->orWhere('name_bn', 'like', '%'.$q.'%'))));
        ListSort::apply($list, $request, RestaurantListFilters::ITEM_SORTS);
        $sections = MenuCardItem::query()->where('menu_card_id', $row->id)->whereNotNull('section')->distinct()->orderBy('section')->pluck('section')->all();
        $filters = RestaurantListFilters::cardItems($sections);
        $whole = clone $list;
        $filters->apply($list, $request);

        return view('restaurant::cards.show', [
            'menu' => $this->menu->forUser($request->user()),
            'card' => $row,
            'items' => $list->paginate(PerPage::of())->withQueryString(),
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'sortOptions' => ListSort::labels(array_keys(RestaurantListFilters::ITEM_SORTS)),
            'q' => $q,
            'products' => Product::query()->active()->orderBy('code')->limit(800)->get(['id', 'code', 'name_en', 'name_bn', 'sale_price']),
            // ⓘ blank dish rows to fill - "more rows" asks for 5 more each time (no script; the page itself grows)
            'blankRows' => min(self::MAX_ADD_ROWS, max(self::ADD_ROWS, (int) $request->query('rows', 0), count((array) $request->old('items', [])))),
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

        return redirect()->route('restaurant.card.show', $row->id)->with('status', __('restaurant::cards.saved'));
    }

    /**
     * Dishes onto a card - one (`product`) or many at once (`items[n][product|section|price]`, blank rows skipped).
     * All rows are checked first; one bad row adds nothing and names its own row.
     */
    public function addItem(Request $request, int $card): RedirectResponse
    {
        $row = MenuCard::query()->inReach()->findOrFail($card);
        $many = $request->has('items');
        $rows = $many
            ? array_filter((array) $request->input('items', []), fn ($r) => is_array($r) && filled($r['product'] ?? null))
            : [0 => ['product' => $request->input('product'), 'section' => $request->input('section'), 'price' => $request->input('price')]];
        if ($rows === []) {
            throw ValidationException::withMessages(['items' => __('restaurant::cards.no_rows')]);
        }

        $key = fn (int|string $n, string $f) => $many ? 'items.'.$n.'.'.$f : $f;
        $rules = [];
        foreach (array_keys($rows) as $n) {
            $rules[$key($n, 'product')] = ['required', 'string', 'max:80'];
            $rules[$key($n, 'section')] = ['nullable', 'string', 'max:40'];
            $rules[$key($n, 'price')] = ['nullable', 'numeric', 'min:0', 'max:99999999'];
        }
        $request->validate($rules);

        $already = MenuCardItem::query()->where('menu_card_id', $row->id)->pluck('product_id')->all();
        $picked = [];
        $errors = [];
        foreach ($rows as $n => $r) {
            $code = trim(explode(' · ', (string) $r['product'])[0]);
            $product = Product::query()->where('code', $code)->first();
            if ($product === null) {
                $errors[$key($n, 'product')] = __('restaurant::cards.no_product');
            } elseif (in_array($product->id, $already, true) || in_array($product->id, $picked, true)) {
                $errors[$key($n, 'product')] = __('restaurant::cards.already_on');
            } else {
                $picked[$n] = $product->id;
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $sort = (int) MenuCardItem::query()->where('menu_card_id', $row->id)->max('sort');
        foreach ($rows as $n => $r) {
            MenuCardItem::query()->create(['company_id' => CompanyContext::id(), 'menu_card_id' => $row->id, 'product_id' => $picked[$n],
                'section' => filled($r['section'] ?? null) ? trim((string) $r['section']) : null,
                'price' => filled($r['price'] ?? null) ? (string) $r['price'] : null, 'is_available' => true, 'sort' => ++$sort]);
        }

        return redirect()->route('restaurant.card.show', $row->id)
            ->with('status', trans_choice('restaurant::cards.items_added', count($rows), ['count' => count($rows)]));
    }

    public function editItem(Request $request, int $item): View
    {
        $row = MenuCardItem::query()->whereHas('card', fn ($q) => $q->inReach())->with(['product', 'card'])->findOrFail($item);

        return view('restaurant::cards.item-form', ['menu' => $this->menu->forUser($request->user()), 'item' => $row]);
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

    private function form(Request $request, MenuCard $card): View
    {
        return view('restaurant::cards.form', [
            'menu' => $this->menu->forUser($request->user()),
            'card' => $card,
            'branches' => RestaurantBranch::reachable(),
            'channels' => MenuCard::CHANNELS,
        ]);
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
