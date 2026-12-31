<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Contracts\SalesOffers;
use App\Core\ListFilter\Columns;
use App\Core\ListFilter\ListSort;
use App\Core\ListFilter\Panel;
use App\Core\ListFilter\Standard;
use App\Core\Services\MenuBuilder;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\PerPage;
use App\Core\Support\PhoneInput;
use App\Models\Branch;
use App\Modules\Commerce\Models\Cart;
use App\Modules\Commerce\Models\SocialChannel;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Services\BuyerCancels;
use App\Modules\Commerce\Services\OrderLimits;
use App\Modules\Commerce\Services\Storefronts;
use App\Modules\Commerce\Services\TimeSlots;
use App\Modules\Commerce\Services\UnpaidOrderCancels;
use App\Modules\Commerce\Support\ShopPriceLists;
use App\Modules\Commerce\Support\ShopRobots;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\Currency;
use App\Modules\MasterData\Models\PriceList;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * অনলাইন দোকানের তালিকা আর ফর্ম — ডিজিটাল কমার্স D1 (নমুনার পর্দা ২ ও ৩, মালিকের "ok", ১৬ ডিসেম্বর ২০২৬)।
 *
 * ⓘ চালু/বন্ধ আর ঠিকানা/গুদামের নিয়ম কন্ট্রোলারে নয়, [[Storefronts]]-এ — এখানে কেবল ফর্ম আর উত্তর।
 * ⛔ দাম আসে দোকানের দামের তালিকা থেকে, মজুদ দোকানের গুদামগুলো থেকে ([[ShopShelf]]) — এখানে নতুন দাম বা মজুদ নেই।
 */
final class ShopController implements HasMiddleware
{
    public function __construct(private readonly MenuBuilder $menu, private readonly Storefronts $shops) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.shop.manage', except: ['index', 'edit']),
        ];
    }

    public function index(Request $request): View
    {
        $list = Storefront::query()->with(['domains' => fn ($q) => $q->where('is_primary', true)])->withCount(['warehouses', 'products'])->inViewedBranch()
            ->when(trim(PhoneInput::text($request, 'q')) ?: null, fn ($query, $term) => $query->where(
                fn ($w) => $w->where('code', 'like', "%{$term}%")->orWhere('name_en', 'like', "%{$term}%")->orWhere('name_bn', 'like', "%{$term}%")
            ))
            ->tap(fn ($q) => ListSort::apply($q, $request, ['name_az' => ['name_en', 'asc'], 'code' => ['code', 'asc'], 'newest' => ['id', 'desc']]));

        $filters = Columns::set([
            Columns::is('status', __('commerce::shop.field.status'), 'status', collect(StorefrontStatus::cases())
                ->mapWithKeys(fn (StorefrontStatus $s) => [$s->value => __('commerce::shop.status.'.$s->value)])->all()),
        ]);
        $whole = clone $list;
        $filters = $filters->plus(Standard::facets(clone $whole, dates: 'created_at', branch: 'branch_id', by: 'created_by'));
        $filters->apply($list, $request);

        return view('commerce::shop.index', [
            'menu' => $this->menu->forUser($request->user()),
            'filters' => Panel::of($filters, fn () => clone $whole, $request),
            'shops' => $list->paginate(PerPage::of())->withQueryString(),
            'q' => $request->query('q'),
        ]);
    }

    public function create(Request $request): View
    {
        return $this->form($request, new Storefront([
            'status' => StorefrontStatus::DRAFT, 'default_locale' => 'bn', 'currency' => 'BDT', 'show_sold_out' => true, 'noindex' => true,
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $shop = new Storefront(['status' => StorefrontStatus::DRAFT, 'noindex' => true, 'created_by' => $request->user()->id]);
        $shop->fill($this->validated($request, null))->save();

        return redirect()->route('commerce.shop.edit', $shop)->with('saved', __('commerce::shop.saved', ['name' => $shop->name()]));
    }

    public function edit(Request $request, Storefront $shop): View
    {
        return $this->form($request, $shop->load(['domains', 'warehouses']));
    }

    public function update(Request $request, Storefront $shop): RedirectResponse
    {
        $shop->fill($this->validated($request, $shop))->save();

        return redirect()->route('commerce.shop.edit', $shop)->with('saved', __('commerce::shop.saved', ['name' => $shop->name()]));
    }

    public function addDomain(Request $request, Storefront $shop): RedirectResponse
    {
        $data = $request->validate(['host' => ['required', 'string', 'max:253'], 'primary' => ['sometimes', 'boolean']]);
        $this->shops->addDomain($shop, $data['host'], $request->boolean('primary'));

        return back()->with('saved', __('commerce::shop.domain_added'));
    }

    public function addWarehouse(Request $request, Storefront $shop): RedirectResponse
    {
        $data = $request->validate(['warehouse_id' => ['required', 'integer']]);
        $this->shops->addWarehouse($shop, Warehouse::query()->findOrFail($data['warehouse_id']));

        return back()->with('saved', __('commerce::shop.warehouse_added'));
    }

    public function goLive(Storefront $shop): RedirectResponse
    {
        $this->shops->goLive($shop);

        return back()->with('saved', __('commerce::shop.now_live', ['name' => $shop->name()]));
    }

    public function close(Storefront $shop): RedirectResponse
    {
        $this->shops->close($shop);

        return back()->with('saved', __('commerce::shop.now_closed', ['name' => $shop->name()]));
    }

    /**
     * ⭐ D6গ — Meta (Facebook + Instagram) বা TikTok সংযোগ: পিক্সেল আইডি, সার্ভারের চাবি (ফাঁকা রাখলে আগেরটাই), পরীক্ষার কোড, চালু/বন্ধ।
     * ⛔ চাবি কেবল encrypted ঘরে; পাতায় ফেরত দেখানো হয় না।
     */
    public function saveSocial(Request $request, Storefront $shop, string $kind): RedirectResponse
    {
        abort_unless(in_array($kind, SocialChannel::KINDS, true), 404);
        $row = SocialChannel::query()->where('storefront_id', $shop->id)->where('kind', $kind)->first();

        $data = $request->validate([
            // Gap 85: a GA4 measurement ID looks like G-XXXXXXX
            'pixel_id' => ['required', 'string', 'max:40', $kind === 'ga4' ? 'regex:/^G-[A-Z0-9]{4,20}$/' : 'regex:/^[A-Za-z0-9_-]+$/'],
            'access_token' => [$row === null ? 'required' : 'nullable', 'string', 'max:1000'],
            'test_code' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/'],
        ]);

        $fill = ['pixel_id' => $data['pixel_id'], 'test_code' => $data['test_code'] ?? null, 'is_active' => $request->boolean('is_active')];

        if (filled($data['access_token'] ?? null)) {
            $fill['access_token'] = trim((string) $data['access_token']);
        }

        if ($row === null) {
            SocialChannel::query()->create([...$fill, 'company_id' => CompanyContext::id(), 'storefront_id' => $shop->id, 'kind' => $kind]);
        } else {
            $row->fill($fill)->save();
        }

        return back()->with('saved', __('commerce::social.saved'));
    }

    /** ⭐ D6খ — ফিডের নতুন চাবি; আগের ঠিকানা সঙ্গে সঙ্গে বন্ধ */
    public function feedToken(Storefront $shop): RedirectResponse
    {
        $shop->forceFill(['feed_token' => Str::random(40)])->save();

        return back()->with('saved', __('commerce::shop.feed.made'));
    }

    /** ⭐ গ্যাপ ৬ — হেডলেস API-র নতুন চাবি: একবারই দেখানো, রাখা কেবল sha256 আর শেষ ৪ অক্ষর; পুরনো চাবি সাথে সাথে বন্ধ */
    public function apiKey(Request $request, Storefront $shop): RedirectResponse
    {
        abort_unless(Storefront::viewedIds()->whereKey($shop->id)->exists(), 404);
        $key = 'sfk_'.Str::random(40);
        $shop->forceFill(['api_key_hash' => hash('sha256', $key), 'api_key_hint' => substr($key, -4)])->save();

        return back()->with('saved', __('commerce::shop.api.made'))->with('api_key', $key);
    }

    /** ⭐ গ্যাপ ৬ — API বন্ধ (চাবি মোছা) */
    public function apiKeyOff(Storefront $shop): RedirectResponse
    {
        abort_unless(Storefront::viewedIds()->whereKey($shop->id)->exists(), 404);
        $shop->forceFill(['api_key_hash' => null, 'api_key_hint' => null])->save();

        return back()->with('saved', __('commerce::shop.api.off'));
    }

    /**
     * ⭐ E6 — "1, 24, 72" → [1, 24, 72]: প্রতিটা আগের ধাপের কত ঘণ্টা পরে; সর্বোচ্চ [[Cart::MAX_STEPS]]টা, মোট [[Cart::MAX_STEP_HOURS]] ঘণ্টা।
     *
     * @return list<int>|null ফাঁকা = আগের নিয়ম
     */
    private function cartSteps(string $text): ?array
    {
        $parts = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $text) ?: []), fn (string $p) => $p !== ''));

        if ($parts === []) {
            return null;
        }

        foreach ($parts as $part) {
            if (! ctype_digit($part) || (int) $part < 1) {
                throw ValidationException::withMessages(['cart_steps' => __('commerce::shop.refuse.cart_steps')]);
            }
        }

        $hours = array_map('intval', $parts);

        if (count($hours) > Cart::MAX_STEPS || array_sum($hours) > Cart::MAX_STEP_HOURS) {
            throw ValidationException::withMessages(['cart_steps' => __('commerce::shop.refuse.cart_steps')]);
        }

        return $hours;
    }

    /**
     * ⛔ E6 — শেষ ধাপের কুপন কেবল সই-করা চালু কুপন; আগে বাছা কোড না বদলালে থাকে (পাঠানোর আগে আবার যাচাই হয়)।
     *
     * @param  list<int>|null  $steps
     */
    private function cartCoupon(?string $code, ?array $steps, ?Storefront $shop): ?string
    {
        if (blank($code)) {
            return null;
        }

        $code = (string) $code;

        if ($steps === null) {
            throw ValidationException::withMessages(['cart_coupon' => __('commerce::shop.refuse.cart_coupon_steps')]);
        }

        if ($shop?->exists && $shop->cart_coupon === $code) {
            return $code;
        }

        $found = app(SalesOffers::class)->shareableCoupons($code, 1)[0] ?? null;

        if ($found === null) {
            throw ValidationException::withMessages(['cart_coupon' => __('commerce::shop.refuse.cart_coupon')]);
        }

        return $found['code'];
    }

    private function form(Request $request, Storefront $shop): View
    {
        $name = fn ($m) => $m->code.' · '.(app()->getLocale() === 'bn' && filled($m->name_bn) ? $m->name_bn : $m->name_en);

        return view('commerce::shop.form', [
            'menu' => $this->menu->forUser($request->user()),
            'shop' => $shop,
            'priceLists' => PriceList::query()->where('is_active', true)->orderBy('code')->get()->mapWithKeys(fn ($p) => [$p->id => $name($p)])->all(),
            'branches' => Branch::query()->orderBy('code')->get()->mapWithKeys(fn ($b) => [$b->id => $name($b)])->all(),
            // ⓘ কেবল দোকানের শাখার (বা শাখা-ছাড়া) গুদাম — সেবাও আবার যাচাই করে ([[Storefronts::addWarehouse()]])
            'warehouses' => Warehouse::query()
                ->when($shop->branch_id, fn ($q, $branch) => $q->where(fn ($w) => $w->whereNull('branch_id')->orWhere('branch_id', $branch)))
                ->whereNotIn('id', $shop->exists ? $shop->warehouses->pluck('warehouse_id') : [])
                ->orderBy('code')->get()->mapWithKeys(fn ($w) => [$w->id => $name($w)])->all(),
            // ⭐ D6গ — Meta/TikTok সংযোগ (চাবি কখনো পাতায় নয়)
            'socials' => $shop->exists ? SocialChannel::query()->where('storefront_id', $shop->id)->get()->keyBy('kind') : collect(),
            // ⭐ D6 — দেখানোর মুদ্রার পছন্দ
            'currencies' => (bool) app(SettingsService::class)->get('master_data.multi_currency_enabled')
                ? Currency::query()->where('is_active', true)->where('is_default', false)->orderBy('code')->pluck('code')->all() : [],
            // ⭐ E6 — শেষ ধাপের কুপন: কেবল Promotion-এর সই-করা চালু কুপন (আগে বাছা কোডটাও দেখায়, পাঠানোর আগে আবার যাচাই)
            'coupons' => collect(app(SalesOffers::class)->shareableCoupons())->mapWithKeys(fn (array $c) => [$c['code'] => $c['code'].' · '.$c['name']])
                ->when(filled($shop->cart_coupon), fn ($c) => $c->union([(string) $shop->cart_coupon => (string) $shop->cart_coupon]))->all(),
            'warehouseNames' => Warehouse::query()->whereIn('id', $shop->exists ? $shop->warehouses->pluck('warehouse_id') : [])
                ->get()->mapWithKeys(fn ($w) => [$w->id => $name($w)])->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Storefront $shop): array
    {
        $company = CompanyContext::id();

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('commerce_storefronts', 'code')->where('company_id', $company)->ignore($shop?->id)],
            'name_en' => ['required', 'string', 'max:255'],
            'name_bn' => ['nullable', 'string', 'max:255'],
            'branch_id' => ['nullable', 'integer', Rule::exists('branches', 'id')->where('company_id', $company)->whereNull('deleted_at')],
            'price_list_id' => ['nullable', 'integer', Rule::exists('mdm_price_lists', 'id')->where('company_id', $company)->whereNull('deleted_at')],
            'default_locale' => ['required', Rule::in(['bn', 'en'])],
            'currency' => ['required', Rule::in(['BDT'])],
            'low_stock_below' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'show_sold_out' => ['sometimes', 'boolean'],
            // ⭐ D6 কনসেন্ট
            'ads_consent' => ['sometimes', 'boolean'],
            'phone_code_required' => ['sometimes', 'boolean'],
            'pickup_code_required' => ['sometimes', 'boolean'],
            'zones_only' => ['sometimes', 'boolean'],
            'buyers_only' => ['sometimes', 'boolean'],
            'buyer_address_edit' => ['sometimes', 'boolean'],
            'price_drop_sms' => ['sometimes', 'boolean'],
            'order_sms' => ['sometimes', 'boolean'],
            'cart_reminders' => ['sometimes', 'boolean'],
            'feed_in_stock_only' => ['sometimes', 'boolean'],
            'sign_in_google' => ['sometimes', 'boolean'],
            'sign_in_microsoft' => ['sometimes', 'boolean'],
            // ⭐ D5গ — B2B দোকান
            'trade_open' => ['sometimes', 'boolean'],
            'trade_price_list_id' => ['nullable', 'integer', Rule::exists('mdm_price_lists', 'id')->where('company_id', $company)->whereNull('deleted_at')],
            'trade_min_order' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'min_order' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'cod_max' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            // ⭐ গ্যাপ ৬১ — এর বেশি COD-তে ফোনের কোড; 0 = বন্ধ
            'cod_otp_over' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            // ⭐ D5ছ — রেফারাল
            'referral_on' => ['sometimes', 'boolean'],
            'referral_reward' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'referral_percent' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'referral_min_order' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            // ⭐ D6 — দেখানোর মুদ্রা (মাস্টার ডেটার চালু, মূল নয় এমন)
            'show_currencies' => ['nullable', 'array', 'max:10'],
            'show_currencies.*' => ['string', Rule::in(Currency::query()->where('is_active', true)->where('is_default', false)->pluck('code')->all())],
            // ⭐ E4 — সময়-ঘর
            'slots_on' => ['sometimes', 'boolean'],
            'ask_bin' => ['sometimes', 'boolean'],
            'prices_ex_vat' => ['sometimes', 'boolean'],
            'slot_windows' => ['nullable', 'string', 'max:300'],
            'slot_days' => ['nullable', 'integer', 'between:1,'.TimeSlots::MAX_DAYS],
            'slot_capacity' => ['nullable', 'integer', 'between:0,10000'],
            'slot_lead_minutes' => ['nullable', 'integer', 'between:0,2880'],
            // ⭐ E6 — কার্টের ধাপ আর শেষ ধাপের কুপন
            'cart_steps' => ['nullable', 'string', 'max:60'],
            'cart_coupon' => ['nullable', 'string', 'max:40'],
            // ⭐ E7 — মোড়কের পণ্য: এই দোকানে প্রকাশিত পণ্যই ([[GiftOptions]]); নতুন দোকানে এখনো কিছু নয়
            // ⭐ E10 — পিকআপের বাড়তি কথা (ঠিকানা আর ফোন শাখার নিজের ঘরে)
            'pickup_hours' => ['nullable', 'string', 'max:120'],
            'pickup_note' => ['nullable', 'string', 'max:300'],
            // ⭐ গ্যাপ ২৫ — দোকানের robots.txt; চেনা নির্দেশ ছাড়া সব বাদ ([[ShopRobots::clean()]])
            'robots_txt' => ['nullable', 'string', 'max:5000'],
            // ⭐ গ্যাপ ৩০ — খালি = বন্ধ
            'unpaid_cancel_hours' => ['nullable', 'integer', 'between:1,'.UnpaidOrderCancels::MAX_HOURS],
            // ⭐ গ্যাপ ৪০ — শর্তের পাতা: এই দোকানের নিজের পাতা কেবল (নতুন দোকানে পাতা নেই — আগে দোকান, তারপর পাতা, তারপর এখানে)
            'terms_slug' => ['nullable', 'string', 'max:120', Rule::exists('commerce_content_pages', 'slug')->where('company_id', CompanyContext::id())->where('storefront_id', $shop?->id ?? 0)],
            'buyer_cancel_minutes' => ['nullable', 'integer', 'between:1,'.BuyerCancels::MAX_MINUTES],
            // ⭐ গ্যাপ ৫১ — দিনে সর্বোচ্চ অর্ডার; খালি = সীমা নেই
            'max_orders_per_day' => ['nullable', 'integer', 'between:1,'.OrderLimits::MAX_PER_DAY],
            'pickup_lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:pickup_lng'],
            'pickup_lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:pickup_lat'],
            'gift_wrap_product_id' => ['nullable', 'integer', Rule::exists('commerce_storefront_products', 'product_id')->where('company_id', CompanyContext::id())->where('storefront_id', $shop?->id ?? 0)->where('published', true)],
        ]);

        // ⛔ a shop's list never reprices the counter — a GENERAL list is refused (CO, 22 Dec 2026; [[ShopPriceLists]])
        ShopPriceLists::assertNotGeneral(isset($data['price_list_id']) ? (int) $data['price_list_id'] : null, 'price_list_id');
        ShopPriceLists::assertNotGeneral(isset($data['trade_price_list_id']) ? (int) $data['trade_price_list_id'] : null, 'trade_price_list_id');

        $robots = ShopRobots::clean((string) ($data['robots_txt'] ?? ''));
        $data['robots_txt'] = $robots === '' ? null : $robots;

        $data['cart_steps'] = $this->cartSteps((string) ($data['cart_steps'] ?? ''));
        $data['cart_coupon'] = $this->cartCoupon($data['cart_coupon'] ?? null, $data['cart_steps'], $shop);

        $data['slot_windows'] = app(TimeSlots::class)->parse((string) ($data['slot_windows'] ?? ''));
        $data['slot_days'] = (int) ($data['slot_days'] ?? 3);
        $data['slot_capacity'] = (int) ($data['slot_capacity'] ?? 0);
        $data['slot_lead_minutes'] = (int) ($data['slot_lead_minutes'] ?? 120);

        $data['show_currencies'] = array_values(array_unique($data['show_currencies'] ?? []));

        $data['trade_min_order'] = (string) ($data['trade_min_order'] ?? '0');
        $data['min_order'] = (string) ($data['min_order'] ?? '0');
        $data['cod_max'] = (string) ($data['cod_max'] ?? '0');
        $data['cod_otp_over'] = (string) ($data['cod_otp_over'] ?? '0');

        foreach (['referral_reward', 'referral_percent', 'referral_min_order'] as $num) {
            $data[$num] = (string) ($data[$num] ?? '0');
        }

        foreach (['show_sold_out', 'phone_code_required', 'pickup_code_required', 'zones_only', 'buyers_only', 'buyer_address_edit', 'price_drop_sms', 'order_sms', 'cart_reminders', 'feed_in_stock_only', 'sign_in_google', 'sign_in_microsoft', 'trade_open', 'referral_on', 'ads_consent', 'slots_on', 'prices_ex_vat', 'ask_bin'] as $flag) {
            $data[$flag] = $request->boolean($flag);
        }

        // ⓘ E4 — সুইচ চালু অথচ কোনো ঘর নেই — চেকআউট আটকে যেত
        if ($data['slots_on'] && $data['slot_windows'] === []) {
            throw ValidationException::withMessages(['slot_windows' => __('commerce::shop.refuse.slot_none')]);
        }

        // ⛔ দোকান কোনো এক শাখার (ঘরটা খাতায় বাধ্যতামূলক) — না দিলে এখনকার শাখা, তাও না থাকলে ফেরানো (আগে খাতা 500 দিত)
        if (! $shop?->exists || array_key_exists('branch_id', $data)) {
            $data['branch_id'] = $data['branch_id'] ?? $shop?->branch_id ?? CompanyContext::branchId();

            if ($data['branch_id'] === null) {
                throw ValidationException::withMessages(['branch_id' => __('validation.required', ['attribute' => 'branch'])]);
            }
        }

        // ⭐ গ্যাপ ৩০-এর রিভিউ — সুইচ চালুর মুহূর্ত থেকে গোনা; চালু থাকা অবস্থায় ঘণ্টা বদলালে মুহূর্ত একই; বন্ধ করলে মোছে
        if (array_key_exists('unpaid_cancel_hours', $data)) {
            $data['unpaid_cancel_since'] = $data['unpaid_cancel_hours'] === null ? null
                : ($shop?->unpaid_cancel_hours !== null && $shop?->unpaid_cancel_since !== null ? $shop->unpaid_cancel_since : now());
        }

        // ⛔ চালু দোকানের শাখা বদলানো যায় না — গুদামগুলো সেই শাখার ধরে যোগ হয়েছিল
        if ($shop?->exists && $shop->status === StorefrontStatus::LIVE) {
            unset($data['branch_id']);
        }

        return $data;
    }
}
