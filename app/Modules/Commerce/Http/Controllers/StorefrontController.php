<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Contracts\ConsentRecorder;
use App\Core\Support\Money;
use App\Core\Support\PhoneInput;
use App\Core\Support\PlainNumber;
use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Modules\Commerce\Models\BuyerAddress;
use App\Modules\Commerce\Models\Cart;
use App\Modules\Commerce\Models\ContentPage;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Models\OrderGiftCard;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Models\ProductPage;
use App\Modules\Commerce\Models\Review;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Models\Subscription;
use App\Modules\Commerce\Services\BoughtTogether;
use App\Modules\Commerce\Services\Bundles;
use App\Modules\Commerce\Services\BuyerAddressFix;
use App\Modules\Commerce\Services\BuyerBin;
use App\Modules\Commerce\Services\BuyerCancels;
use App\Modules\Commerce\Services\BuyerLogins;
use App\Modules\Commerce\Services\BuyerParcels;
use App\Modules\Commerce\Services\CartReminders;
use App\Modules\Commerce\Services\CodBlocks;
use App\Modules\Commerce\Services\DeliveryCheck;
use App\Modules\Commerce\Services\Experiments;
use App\Modules\Commerce\Services\GiftOptions;
use App\Modules\Commerce\Services\GiftRegistry;
use App\Modules\Commerce\Services\ListingPhotos;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\OnlinePayments;
use App\Modules\Commerce\Services\OnlineReturns;
use App\Modules\Commerce\Services\OrderGiftCards;
use App\Modules\Commerce\Services\OrderLimits;
use App\Modules\Commerce\Services\ProductPages;
use App\Modules\Commerce\Services\Questions;
use App\Modules\Commerce\Services\QuoteRequests;
use App\Modules\Commerce\Services\Recommendations;
use App\Modules\Commerce\Services\Referrals;
use App\Modules\Commerce\Services\RelatedPicks;
use App\Modules\Commerce\Services\Reviews;
use App\Modules\Commerce\Services\SearchWords;
use App\Modules\Commerce\Services\ShopCurrencies;
use App\Modules\Commerce\Services\ShopPauses;
use App\Modules\Commerce\Services\ShopReports;
use App\Modules\Commerce\Services\ShopShelf;
use App\Modules\Commerce\Services\SocialEvents;
use App\Modules\Commerce\Services\Subscriptions;
use App\Modules\Commerce\Services\TimeSlots;
use App\Modules\Commerce\Services\TradeBuyers;
use App\Modules\Commerce\Services\TradeMembers;
use App\Modules\Commerce\Services\WebBuyers;
use App\Modules\Commerce\Services\Wishlists;
use App\Modules\Commerce\Support\Fulfilment;
use App\Modules\Commerce\Support\ShelfState;
use App\Modules\Commerce\Support\StorefrontStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * খোলা দোকান — ক্রেতার এক পাতার চেকআউট আর পেমেন্ট লিংক (D2-২, 18 Dec 2026)।
 *
 * ⓘ লগইন নেই; দোকান আর কোম্পানি দরজা থেকে ([[OpensTheShopDoor]])। ক্রেতা ফোনে চেনা হন ([[WebBuyers]])।
 * ⛔ এক ইঞ্জিন: অর্ডার [[OnlineOrders::place()]] দিয়ে, channel = web — দাম, মজুদ, ভ্যাট আর মাল ধরা সব বিক্রয়ের নিজের নিয়মে।
 * ⛔ হার-সীমা রুটে (`throttle:commerce-checkout`); লুকোনো ফাঁদের ঘর (`website`) ভরা থাকলে কিছুই লেখা হয় না।
 */
final class StorefrontController extends Controller
{
    /** ⭐ সাম্প্রতিক দেখা পণ্যের সেশন-চাবি (দোকানপ্রতি) আর কয়টা রাখা */
    private const VIEWED = 'commerce.viewed.';

    private const VIEWED_KEEP = 8;

    /** ⭐ গ্যাপ ৯ — তুলনার সেশন-চাবি আর কয়টা পর্যন্ত */
    private const COMPARE = 'commerce.compare.';

    public const COMPARE_MAX = 4;

    /** ⭐ গ্যাপ ৮ — ক্রেতার বাছা ক্রম (picks = সুপারিশ আগে, আগের মতো) */
    public const SORTS = ['picks', 'price_low', 'price_high', 'name', 'newest'];

    /** Gap 79: products per page on the browse page */
    public const BROWSE_PER_PAGE = 24;

    /** ⭐ গ্যাপ ৪৬ — ক্রেতার ঠিকানা বদলের নিয়ম, চেকআউটের মতোই ([[BuyerAddressFix]]) */
    public const ADDRESS_RULES = [
        'ship_address' => ['required', 'string', 'min:5', 'max:500'],
        'ship_phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s]{9,20}$/'],
    ];

    public function __construct(
        private readonly ShopShelf $shelf,
        private readonly OnlineOrders $orders,
        private readonly WebBuyers $buyers,
        private readonly OnlinePayments $payments,
        private readonly BuyerLogins $logins,
        private readonly TradeBuyers $tradeBuyers,
        private readonly OnlineReturns $returns,
    ) {}

    public function show(Request $request): View
    {
        $shop = $this->shop($request);
        // ⭐ D5খ — লগইন করা ক্রেতা; D5গ — প্রাতিষ্ঠানিক হলে পাইকারি দাম আর বাকিতে অর্ডার
        $buyer = $this->logins->current($request, $shop);
        $trade = $this->tradeBuyers->isTrade($shop, $buyer);
        // ⭐ D5ছ — ?ref=… সেশনে মনে রাখা ([[Referrals::remember()]])
        app(Referrals::class)->remember($request, $shop);
        // ⭐ D6গ — utm_source / fbclid / ttclid
        app(SocialEvents::class)->remember($request, $shop);
        // ⭐ D6ঙ — লাইভ ভিউ আর কনভার্শনের জন্য ভিজিট (নাম/IP নয়)
        app(ShopReports::class)->seen($request, $shop);
        // ⭐ D6 A/B — চলা পরীক্ষা থাকলে এই ক্রেতার রূপ (উপরের বার্তা বা পণ্যের ক্রম)
        $ab = app(Experiments::class)->variantFor($request, $shop);
        // ⭐ D6 মাল্টি-কারেন্সি — ?cur=USD; দাম আন্দাজে, বিল টাকায়
        $currencies = app(ShopCurrencies::class);
        $currencies->remember($request, $shop);

        // ⭐ গ্যাপ ৮ — খোঁজা, ছাঁকা আর সাজানো (ঠিকানার ?q=&brand=&min=&max=&in_stock=1&sort=); কিট আর সুপারিশ পুরো তাক থেকেই
        $all = $this->onSale($shop, $trade, $buyer?->id);
        $find = $this->finding($request);

        return view('commerce::storefront.show', [
            'shop' => $shop,
            // ⭐ গ্যাপ ২০ — দোকান সাময়িক বন্ধ (বার্তা আর কবে খুলবে)
            'pause' => app(ShopPauses::class)->current($shop),
            'abBanner' => ($ab['value']['text'] ?? null) ?: null,
            // ⓘ ক্রেতা নিজে সাজালে সেটাই, নইলে A/B-র রূপ
            'abSort' => $find['sort'] ?? ($ab['value']['sort'] ?? 'picks'),
            'find' => $find,
            'brands' => collect($all)->map(fn (array $l) => $this->brandOf($l['product']))->filter()->unique()->sort()->values()->all(),
            // ⭐ গ্যাপ ১৬ — তাকে থাকা পণ্যের বিভাগগুলো (কোড → নাম)
            'categories' => collect($all)->map(fn (array $l) => $l['product']->categoryRow)->filter()->unique('id')
                ->sortBy('name_en')->mapWithKeys(fn ($c) => [(string) $c->code => app()->getLocale() === 'bn' && filled($c->name_bn) ? $c->name_bn : $c->name_en])->all(),
            'shelfCount' => count($all),
            'curOptions' => $currencies->options($shop),
            'cur' => $currencies->chosen($request, $shop),
            // ⭐ D6 কনসেন্ট — বিজ্ঞাপনের মাপের প্রশ্ন (দোকান চাইলে, এখনো উত্তর না দিলে) আর অফারের টিক (খাতা থাকলে)
            'adsAsk' => (bool) $shop->ads_consent && ! $request->session()->has(SocialEvents::ADS_SESSION.$shop->id),
            // ⓘ অফারের হ্যাঁ কেবল লগইন করা ক্রেতার নিজের নামে (ফোন মিলিয়ে অন্যের নামে "হ্যাঁ" নয় — abos-64)
            'offersAsk' => $buyer !== null && app(ConsentRecorder::class)->canRecord(),
            // ⭐ গ্যাপ ১৫ — খোঁজের সমার্থক শব্দ ([[SearchWords]])
            'lines' => $lines = $this->filtered($all, $find, app(SearchWords::class)->terms($shop, $find['q'])),
            // ⭐ সাম্প্রতিক দেখা — ক্রেতার নিজের সেশনে কেবল (কোনো খাতায় নয়)
            'viewedIds' => array_map('intval', (array) $request->session()->get(self::VIEWED.$shop->id, [])),
            // ⭐ গ্যাপ ৯ — তুলনার তালিকায় কী আছে
            'compared' => array_map('intval', (array) $request->session()->get(self::COMPARE.$shop->id, [])),
            // ⭐ D5ঝ — সুপারিশ (নিজের অর্ডার থেকে) আর ক্রেতার পছন্দের তালিকা
            'picks' => app(Recommendations::class)->pick($shop, $buyer, array_values(array_map(fn (array $l) => (int) $l['product']->id,
                array_filter($all, fn (array $l) => $l['state'] !== ShelfState::SOLD_OUT)))),
            'wished' => app(Wishlists::class)->idsFor($shop, $buyer),
            // ⭐ E1 — নিজের পাতা আছে এমন পণ্যের নাম সেই পাতায় যায়
            'pages' => app(ProductPages::class)->slugsFor($shop),
            // ⭐ E3 — কিট (উপাদানের তাকের দামের যোগফল; সব উপাদান বিক্রিতে থাকলে কেনা যায়)
            'kits' => app(Bundles::class)->shelf($shop, collect($all)->keyBy(fn (array $l) => (int) $l['product']->id)->all()),
            // ⭐ D6ক — প্রকাশিত রিভিউয়ের গড় আর সংখ্যা
            'ratings' => app(Reviews::class)->summary($shop, array_map(fn (array $l) => (int) $l['product']->id, $lines)),
            'fulfilments' => [Fulfilment::DELIVERY->value, Fulfilment::PICKUP->value],
            // ⓘ আগাম টাকার পথ কেবল চালু গেটওয়ে থাকলে
            'payModes' => $this->payModes($trade, $buyer?->id),
            'buyer' => $buyer,
            'trade' => $trade,
            // ⭐ E2 — দর চাওয়ার বোতাম কেবল বিক্রয়ের উদ্ধৃতি চালু থাকলে
            'quoteOpen' => $trade && app(QuoteRequests::class)->open(),
            // ⭐ E4 — সময়-ঘর (দোকানে চালু থাকলে)
            'slots' => app(TimeSlots::class)->offered($shop),
            // ⓘ নাম, ফোন আর মূল ঠিকানা আগে থেকে বসানো (বদলানো যায়)
            'savedAddress' => $buyer === null ? null : BuyerAddress::query()->where('customer_id', $buyer->id)
                ->orderByDesc('is_default')->orderBy('id')->first(),
            // ⭐ D5গ — আগের অর্ডার আবার: নিজের অর্ডারের পরিমাণ বসানো (দাম আজকের)
            'prefill' => $this->reorder($request, $shop, $buyer),
            // ⭐ D5জ — মনে করানোর লিংকে এলে "আর মনে করাবেন না"
            'remindCart' => $this->openCart($request, $shop),
            // ⭐ D4 — জোন আর চার্জ, এলাকার ঘরের নিচে দেখানোর জন্য (চার্জ অর্ডারে বসে সার্ভারের হিসাবে)
            'zones' => DeliveryZone::query()->where('is_active', true)->orderBy('name')->get(['name', 'areas', 'charge', 'days']),
            // ⭐ গ্যাপ ৪০ — শর্তের টিক কেবল প্রকাশিত পাতায়
            'termsOn' => $this->termsPage($shop) !== null,
        ]);
    }

    /** @return list<string> */
    private function payModes(bool $trade = false, ?int $customerId = null): array
    {
        $online = PaymentGateway::query()->where('is_active', true)->whereIn('gateway', OnlinePayments::DRIVERS)->exists();
        $modes = $online ? [OnlineOrder::PREPAID, OnlineOrder::COD] : [OnlineOrder::COD];

        // ⭐ গ্যাপ ২১ — লগইন করা ক্রেতার ক্যাশ অন ডেলিভারি বন্ধ থাকলে ঘরটা দেখায় না (অর্ডার বসার পথেও আবার দেখা)
        if (app(CodBlocks::class)->blocks($customerId)) {
            $modes = array_values(array_diff($modes, [OnlineOrder::COD]));
        }

        // ⭐ D5গ — প্রাতিষ্ঠানিক ক্রেতার বাকিতে অর্ডার (সীমা বিক্রয়ের নিজের নিয়মে)
        return $trade ? [OnlineOrder::ON_ACCOUNT, ...$modes] : $modes;
    }

    /** @return array<int, string> product_id => qty */
    private function reorder(Request $request, Storefront $shop, ?Customer $buyer): array
    {
        $id = (int) $request->query('reorder', '0');

        // ⭐ D5জ — মনে করানোর লিংক (?cart=…): সেই কার্টের পরিমাণ বসানো; খোলা কার্ট, এই দোকানের
        $cart = $this->openCart($request, $shop);

        if ($cart !== null) {
            $out = [];

            foreach ($cart->lines as $line) {
                $out[(int) $line['product_id']] = (string) $line['qty'];
            }

            return $out;
        }

        if ($buyer === null || $id <= 0) {
            return [];
        }

        // ⛔ কেবল নিজের, এই দোকানের অর্ডার — অন্যেরটা চুপচাপ খালি
        $order = OnlineOrder::query()->with('salesOrder.lines')->whereKey($id)->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->first();
        $out = [];

        foreach ($order?->salesOrder?->lines ?? [] as $line) {
            $out[(int) $line->product_id] = rtrim(rtrim((string) $line->ordered_qty, '0'), '.');
        }

        return $out;
    }

    /**
     * Gap 79: the shop's browse page — search (with the shop's synonyms), brand, category, colour/size, price band, in stock,
     * sort, 24 a page. The shelf is read in batches (one price query, one stock query per warehouse, eager brand/category);
     * only the page's own rows then get ratings, pictures and page links — one query each, whatever the page size.
     * Ordering stays on the shop page (one order form); each row links to its product page or its row there.
     */
    public function browse(Request $request): View
    {
        $shop = $this->shop($request);
        $buyer = $this->logins->current($request, $shop);
        $trade = $this->tradeBuyers->isTrade($shop, $buyer);
        $all = $this->onSale($shop, $trade, $buyer?->id);
        $find = $this->finding($request);
        $lines = $this->sorted($this->filtered($all, $find, app(SearchWords::class)->terms($shop, $find['q'])), $find['sort'] ?? 'name');

        $page = max(1, LengthAwarePaginator::resolveCurrentPage());
        $items = array_slice($lines, ($page - 1) * self::BROWSE_PER_PAGE, self::BROWSE_PER_PAGE);
        $ids = array_map(fn (array $l) => (int) $l['product']->id, $items);

        return view('commerce::storefront.browse', [
            'shop' => $shop,
            'find' => $find,
            'lines' => (new LengthAwarePaginator($items, count($lines), self::BROWSE_PER_PAGE, $page, ['path' => $request->url()]))->withQueryString(),
            'shelfCount' => count($all),
            'brands' => collect($all)->map(fn (array $l) => $this->brandOf($l['product']))->filter()->unique()->sort()->values()->all(),
            'categories' => collect($all)->map(fn (array $l) => $l['product']->categoryRow)->filter()->unique('id')
                ->sortBy('name_en')->mapWithKeys(fn ($c) => [(string) $c->code => app()->getLocale() === 'bn' && filled($c->name_bn) ? $c->name_bn : $c->name_en])->all(),
            'optionNames' => collect($all)->map(fn (array $l) => filled($l['product']->variant_label) ? trim((string) $l['product']->variant_label) : null)
                ->filter()->unique()->sort()->values()->all(),
            'ratings' => app(Reviews::class)->summary($shop, $ids),
            'pages' => app(ProductPages::class)->slugsFor($shop),
            'pics' => app(ListingPhotos::class)->firstOf($ids),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function sorted(array $lines, string $sort): array
    {
        $by = collect($lines);

        $by = match ($sort) {
            'price_low' => $by->sort(fn (array $a, array $b) => bccomp(Money::of($a['price']), Money::of($b['price']), 4) ?: (int) $a['product']->id <=> (int) $b['product']->id),
            'price_high' => $by->sort(fn (array $a, array $b) => bccomp(Money::of($b['price']), Money::of($a['price']), 4) ?: (int) $a['product']->id <=> (int) $b['product']->id),
            'newest' => $by->sortByDesc(fn (array $l) => (int) $l['product']->id),
            default => $by->sortBy(fn (array $l) => mb_strtolower((string) $l['product']->name_en)),
        };

        return $by->values()->all();
    }

    /** ⭐ D6ক — একটা পণ্যের প্রকাশিত রিভিউ (এই দোকানে প্রকাশিত পণ্য, নইলে 404) */
    public function reviews(Request $request, string $shop, int $product): View
    {
        $store = $this->shop($request);
        abort_unless(StorefrontProduct::query()->where('storefront_id', $store->id)->where('product_id', $product)->where('published', true)->exists(), 404);
        $item = Product::query()->findOrFail($product);

        return view('commerce::storefront.reviews', [
            'shop' => $store,
            'product' => $item,
            'summary' => app(Reviews::class)->summary($store, [$item->id])[$item->id] ?? null,
            'reviews' => Review::query()->with('customer')->where('storefront_id', $store->id)->where('product_id', $item->id)
                ->where('status', Review::PUBLISHED)->latest('id')->paginate(20),
        ]);
    }

    /**
     * ⭐ E1 — পণ্যের নিজের পাতা (`/store/{shop}/p/{slug}`): শিরোনাম, বিবরণ, দাম, মজুদের অবস্থা, রিভিউ, সার্চের তথ্য (JSON-LD)।
     * ⓘ পুরনো ঠিকানা হলে 301 এখনকারটায়; কেনা হয় দোকানের পাতার একই ঘর থেকে (কার্ট একটাই)।
     */
    public function product(Request $request, string $shop, string $slug): View|RedirectResponse
    {
        $store = $this->shop($request);
        $found = app(ProductPages::class)->find($store, $slug);

        if ($found['moved_to'] !== null) {
            return redirect()->route('commerce.storefront.product', [$store->public_id, $found['moved_to']], 301);
        }

        $page = $found['page'];
        abort_if($page === null, 404);
        $buyer = $this->logins->current($request, $store);
        $trade = $this->tradeBuyers->isTrade($store, $buyer);
        $shelf = collect($this->onSale($store, $trade, $buyer?->id))->keyBy(fn (array $l) => (int) $l['product']->id);
        $line = $shelf->get((int) $page->product_id);
        abort_if($line === null, 404);

        // ⭐ সাম্প্রতিক দেখা — ক্রেতার নিজের সেশনে কেবল (খাতায় কিছু লেখা হয় না); এটা বাদে আগের চারটা, তারপর এটা সামনে
        $seen = array_values(array_filter(array_map('intval', (array) $request->session()->get(self::VIEWED.$store->id, [])), fn (int $id) => $id !== (int) $page->product_id));
        $request->session()->put(self::VIEWED.$store->id, array_slice([(int) $page->product_id, ...$seen], 0, self::VIEWED_KEEP));
        $viewed = collect($seen)->map(fn (int $id) => $shelf->get($id))->filter()->take(4)->values()->all();

        // ⭐ গ্যাপ ৩৯ — কর্মীর বাছা "এগুলোও দেখুন": লেখার ক্রমে, কেবল এখন তাকে আছে আর বিক্রি শেষ নয় এমন
        $pickedIds = array_map('intval', (array) (StorefrontProduct::query()->where('storefront_id', $store->id)
            ->where('product_id', $page->product_id)->value('related') ?? []));
        $picked = collect($pickedIds)->map(fn (int $id) => $shelf->get($id))
            ->filter(fn (?array $l) => $l !== null && $l['state']->value !== 'sold_out')->take(RelatedPicks::MAX)->values()->all();

        // ⭐ একসাথে কেনা হয় — এই দোকানের অর্ডার থেকে, কেবল এখন কেনা যায় এমন, চারটা
        $together = collect(app(BoughtTogether::class)->with($store, (int) $page->product_id))
            ->map(fn (int $id) => $shelf->get($id))->filter(fn (?array $l) => $l !== null && $l['state']->value !== 'sold_out')->take(4)->values()->all();

        // ⭐ গ্যাপ ৭ — একই মডেলের অন্য রূপ (Inventory-র রঙ/রূপ, প্রতিটা আলাদা পণ্য, নিজের মজুদ আর দাম): এই দোকানের তাকে যা আছে
        $item = $line['product'];
        $model = $item->variant_of_id !== null ? (int) $item->variant_of_id
            : (Product::query()->where('variant_of_id', $item->id)->exists() ? (int) $item->id : null);
        $options = $model === null ? [] : $shelf->filter(fn (array $l) => (int) $l['product']->variant_of_id === $model)
            ->sortBy(fn (array $l) => (string) ($l['product']->variant_label ?? $l['product']->name_en))->values()->all();

        return view('commerce::storefront.product', [
            'shop' => $store,
            'page' => $page,
            'line' => $line,
            'options' => $options,
            // ⭐ গ্যাপ ১১ — বাড়তি ছবি (নথি-ইঞ্জিনে), তোলার ক্রমে
            'photos' => app(ListingPhotos::class)->of((int) $page->product_id)->pluck('id')->all(),
            // Gap 78: each option's own picture (its main image, else its first web photo)
            'optionPhotos' => app(ListingPhotos::class)->firstOf(array_map(fn (array $l) => (int) $l['product']->id, $options)),
            'compared' => array_map('intval', (array) $request->session()->get(self::COMPARE.$store->id, [])),
            'optionSlugs' => ProductPage::query()->whereIn('product_id', array_map(fn (array $l) => (int) $l['product']->id, $options))
                ->pluck('slug', 'product_id')->all(),
            'summary' => app(Reviews::class)->summary($store, [(int) $page->product_id])[(int) $page->product_id] ?? null,
            // ⭐ E8 — উত্তর পাওয়া প্রশ্ন সবার; নিজের অপেক্ষার প্রশ্ন কেবল নিজের
            'questions' => app(Questions::class)->shown($store, (int) $page->product_id),
            'waiting' => app(Questions::class)->waiting($store, $buyer, (int) $page->product_id),
            'buyer' => $buyer,
            'together' => $together,
            'picked' => $picked,
            'viewed' => $viewed,
            // ⭐ গ্যাপ ৪৮ — "আপনার এলাকায় ডেলিভারি" (কেবল দেখানো; ?area= থেকে)
            'deliveryCheck' => app(DeliveryCheck::class)->for($store, is_string($request->query('area')) ? $request->query('area') : null),
            'deliveryAreas' => app(DeliveryCheck::class)->areas($store),
            'togetherSlugs' => ProductPage::query()->whereIn('product_id', array_map(fn (array $l) => (int) $l['product']->id, [...$together, ...$viewed, ...$picked]))
                ->pluck('slug', 'product_id')->all(),
        ]);
    }

    /** ⭐ গ্যাপ ৯ — তুলনায় যোগ বা বাদ (ক্রেতার নিজের সেশনে, দোকানপ্রতি সর্বোচ্চ [[COMPARE_MAX]]টা; কেবল তাকে দেখানো পণ্য) */
    public function compareToggle(Request $request, string $shop, int $product): RedirectResponse
    {
        $store = $this->shop($request);
        $buyer = $this->logins->current($request, $store);
        $trade = $this->tradeBuyers->isTrade($store, $buyer);
        $onShelf = collect($this->onSale($store, $trade, $buyer?->id))->contains(fn (array $l) => (int) $l['product']->id === $product);
        abort_unless($onShelf, 404);

        $key = self::COMPARE.$store->id;
        $ids = array_values(array_map('intval', (array) $request->session()->get($key, [])));

        if (in_array($product, $ids, true)) {
            $request->session()->put($key, array_values(array_diff($ids, [$product])));

            return back()->with('saved', __('commerce::checkout.compare.removed'));
        }

        if (count($ids) >= self::COMPARE_MAX) {
            return back()->withErrors(['compare' => __('commerce::checkout.compare.full', ['max' => self::COMPARE_MAX])]);
        }

        $request->session()->put($key, [...$ids, $product]);

        return back()->with('saved', __('commerce::checkout.compare.added'));
    }

    /** ⭐ গ্যাপ ৯ — পাশাপাশি তুলনা: দাম (দেখানো), অবস্থা, ব্র্যান্ড, শ্রেণি, রূপ, ওষুধের তথ্য থাকলে, রিভিউর গড় */
    public function compare(Request $request): View
    {
        $store = $this->shop($request);
        $buyer = $this->logins->current($request, $store);
        $trade = $this->tradeBuyers->isTrade($store, $buyer);
        $shelf = collect($this->onSale($store, $trade, $buyer?->id))->keyBy(fn (array $l) => (int) $l['product']->id);
        // ⓘ তাক থেকে নামানো পণ্য চুপচাপ বাদ
        $lines = collect((array) $request->session()->get(self::COMPARE.$store->id, []))->map(fn ($id) => $shelf->get((int) $id))->filter()->values();
        $ids = $lines->map(fn (array $l) => (int) $l['product']->id)->all();
        $lines->each(fn (array $l) => $l['product']->loadMissing('categoryRow'));

        return view('commerce::storefront.compare', [
            'shop' => $store,
            'lines' => $lines->all(),
            'brands' => $lines->mapWithKeys(fn (array $l) => [(int) $l['product']->id => $this->brandOf($l['product'])])->all(),
            'ratings' => app(Reviews::class)->summary($store, $ids),
            'pages' => ProductPage::query()->whereIn('product_id', $ids)->pluck('slug', 'product_id')->all(),
        ]);
    }

    /** ⭐ দোকানের নিজের পাতা (প্রকাশিত, নইলে 404); সাজানো পণ্য দোকানের তাকের দামে, কেবল বিক্রিতে থাকা */
    public function page(Request $request, string $shop, string $slug): View
    {
        $store = $this->shop($request);
        $page = ContentPage::query()->where('storefront_id', $store->id)->where('slug', $slug)->where('is_published', true)->first();
        abort_if($page === null, 404);

        $wanted = array_map('intval', (array) ($page->products ?? []));
        $buyer = $this->logins->current($request, $store);
        $trade = $this->tradeBuyers->isTrade($store, $buyer);
        $byId = collect($this->onSale($store, $trade, $buyer?->id))->keyBy(fn (array $l) => (int) $l['product']->id);
        $items = array_values(array_filter(array_map(fn (int $id) => $byId->get($id), $wanted)));

        return view('commerce::storefront.page', [
            'shop' => $store,
            'page' => $page,
            'items' => $items,
            'slugs' => ProductPage::query()->whereIn('product_id', $wanted)->pluck('slug', 'product_id')->all(),
        ]);
    }

    /**
     * ⭐ E10 — পিকআপের পাতা: এই দোকানের শাখা (ঠিকানা, ফোন শাখার নিজের ঘর থেকে), খোলার সময়, ম্যাপের লিংক;
     * নিচে একই কোম্পানির অন্য চালু দোকান (প্রতিটার পিকআপ তার নিজের শাখায় — এক শাখার ক্রেতা অন্য শাখায় আলাদা)।
     */
    public function pickups(Request $request): View
    {
        $store = $this->shop($request);
        $branch = fn (?int $id) => $id === null ? null : Branch::query()->withoutGlobalScopes()->where('company_id', $store->company_id)->find($id);

        $others = Storefront::query()->where('status', StorefrontStatus::LIVE)->whereKeyNot($store->id)->orderBy('code')->limit(50)->get()
            ->map(fn (Storefront $s) => ['shop' => $s, 'branch' => $branch($s->branch_id)]);

        return view('commerce::storefront.pickups', [
            'shop' => $store,
            'branch' => $branch($store->branch_id),
            'others' => $others,
        ]);
    }

    /**
     * ⭐ E2 — প্রাতিষ্ঠানিক ক্রেতার দর চাওয়া: চেকআউটের একই ফর্ম (পরিমাণ + দ্রুত অর্ডার), আলাদা বোতাম (formaction)।
     * ⓘ শুরুর দর দোকানের পাইকারি দাম; উদ্ধৃতি খসড়া হয়ে বিক্রয়ে যায় ([[QuoteRequests::ask()]])।
     */
    public function quote(Request $request): RedirectResponse
    {
        $shop = $this->shop($request);
        // ⓘ বিক্রয় বা উদ্ধৃতির পর্দা বন্ধ — রুটও নেই
        abort_unless(app(QuoteRequests::class)->open(), 404);
        $buyer = $this->logins->current($request, $shop);

        if ($buyer === null || ! $this->tradeBuyers->isTrade($shop, $buyer)) {
            throw ValidationException::withMessages(['qty' => __('commerce::quote.refuse.trade_only')]);
        }

        $data = $request->validate([
            'qty' => ['nullable', 'array', 'max:50'],
            'qty.*' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'quick' => ['nullable', 'string', 'max:3000'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $wanted = [];

        foreach ($data['qty'] ?? [] as $productId => $qty) {
            $wanted[] = ['product_id' => (int) $productId, 'qty' => (string) $qty];
        }

        if (filled($data['quick'] ?? null)) {
            $wanted = [...$wanted, ...$this->quickLines($shop, (string) $data['quick'])];
        }

        // ⓘ কেবল এই দোকানে বিক্রিতে থাকা পণ্য, শুরুর দর পাইকারি তাকের দাম
        $prices = [];

        foreach ($this->onSale($shop, true, $buyer->id) as $line) {
            $prices[(int) $line['product']->id] = (string) $line['rate'];
        }

        $lines = [];

        foreach ($wanted as $w) {
            if (isset($prices[$w['product_id']])) {
                $lines[] = ['product_id' => $w['product_id'], 'qty' => $w['qty'], 'rate' => $prices[$w['product_id']]];
            }
        }

        app(QuoteRequests::class)->ask($shop, $buyer, $lines, $data['note'] ?? null, $request->ip());

        return redirect()->route('commerce.account.show', $shop->public_id)->with('saved', __('commerce::quote.asked'));
    }

    /** ⭐ D5জ — লিংকের খোলা কার্ট (এই দোকানের); নইলে null */
    private function openCart(Request $request, Storefront $shop): ?Cart
    {
        $token = PhoneInput::text($request, 'cart'); // ⛔ `?cart[]=x` — কার্ট নেই, ৫০০ নয় (অতিথির পাতার অডিট, ২৪ ডিসেম্বর ২০২৬)

        return strlen($token) === 40
            ? Cart::query()->where('token', $token)->where('storefront_id', $shop->id)->where('status', Cart::OPEN)->first()
            : null;
    }

    /** ⭐ D5জ — "আর মনে করাবেন না": লিংকের টোকেনেই, লগইন লাগে না; ⓘ GET-এ নয় (লিংক-আগাম-দেখা যন্ত্র থামিয়ে দিত) */
    /** ⭐ D6 কনসেন্ট — বিজ্ঞাপনের মাপে হ্যাঁ/না (এই সেশনে) */
    public function adsConsent(Request $request): RedirectResponse
    {
        $shop = $this->shop($request);
        $data = $request->validate(['answer' => ['required', Rule::in(['yes', 'no'])]]);
        $request->session()->put(SocialEvents::ADS_SESSION.$shop->id, $data['answer']);

        if ($data['answer'] === 'no') {
            // ⓘ আগে রাখা ক্লিকের চিহ্নও মুছে
            $request->session()->forget(SocialEvents::SESSION.$shop->id);
        }

        return redirect()->route('commerce.storefront.show', $shop->public_id);
    }

    /** ⓘ ঠিকানার মান জায়গা ধরে আসে — {shop} আগে, তাই এখানেও (আগে $token-এ দোকানের id আসত, কার্ট কখনো মিলত না) */
    public function stopCart(Request $request, string $shop, string $token): RedirectResponse
    {
        $store = $this->shop($request);
        $cart = Cart::query()->where('token', $token)->where('storefront_id', $store->id)->first();

        if ($cart !== null) {
            app(CartReminders::class)->stop($cart);
        }

        return redirect()->route('commerce.storefront.show', $store->public_id)->with('saved', __('commerce::cart.stopped'));
    }

    public function checkout(Request $request): RedirectResponse
    {
        $shop = $this->shop($request);
        $buyer = $this->logins->current($request, $shop);
        $trade = $this->tradeBuyers->isTrade($shop, $buyer);

        // ⭐ গ্যাপ ২০ — দোকান সাময়িক বন্ধ: অনলাইনে অর্ডার নয়
        if (app(ShopPauses::class)->current($shop) !== null) {
            throw ValidationException::withMessages(['pause' => __('commerce::shop_pause.refuse.closed')]);
        }

        // ⓘ যন্ত্রের ফর্ম-ভরা — মানুষ এই ঘর দেখেন না; চুপচাপ ফেরানো, কোনো সারি নয়
        if (filled($request->input('website'))) {
            return redirect()->route('commerce.storefront.show', $shop->public_id);
        }

        // ⭐ গ্যাপ ৪০ — দোকানের শর্তের পাতা (প্রকাশিত) একবার পড়া: টিকের নিয়ম আর অর্ডারে লেখা একই পাতা থেকে (রিভিউ)
        $terms = $this->termsPage($shop);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s]{9,20}$/'],
            'fulfilment' => ['required', Rule::in([Fulfilment::DELIVERY->value, Fulfilment::PICKUP->value])],
            'ship_address' => ['nullable', 'required_if:fulfilment,delivery', 'string', 'max:500'],
            'ship_area' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
            'pay_mode' => ['nullable', Rule::in($this->payModes($trade, $buyer?->id))],
            // ⭐ গ্যাপ ৪০ — দোকানের শর্তের পাতা থাকলে (প্রকাশিত) টিক বাধ্যতামূলক
            'accept_terms' => [$terms !== null ? 'accepted' : 'nullable'],
            'qty' => ['nullable', 'array', 'max:50'],
            'qty.*' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            // ⭐ D5গ — প্রাতিষ্ঠানিক ক্রেতার PO নম্বর আর দ্রুত অর্ডার (প্রতি লাইনে "কোড পরিমাণ")
            'buyer_ref' => ['nullable', 'string', 'max:60'],
            // ⭐ ক্রেতার BIN — দোকানে চালু থাকলে ঐচ্ছিক; নিয়ম নিচে, অঙ্ক বের করার পরে ([[BuyerBin]])
            'buyer_bin' => ['nullable', 'string', 'max:30'],
            'quick' => ['nullable', 'string', 'max:3000'],
            // ⭐ D5ঙ — লগইন করা ক্রেতা: এই অর্ডার নিয়মিত (দিন)
            'repeat_every' => ['nullable', 'integer', Rule::in(Subscription::EVERY)],
            // ⭐ D5জ — ক্রেতার নিজের টিক: অর্ডার না হলে মনে করানো (শুরুতে খালি)
            'remind' => ['nullable', 'boolean'],
            'offers_sms' => ['nullable', 'boolean'],
            'offers_email' => ['nullable', 'boolean'],
            // ⭐ E3 — কিটের সংখ্যা (কিট আইডি => কতটা)
            'kit' => ['nullable', 'array', 'max:20'],
            'kit.*' => ['nullable', 'integer', 'min:0', 'max:'.Bundles::MAX_KITS],
            // ⭐ E4 — "তারিখ|ঘর"; চালু দোকানে বাধ্যতামূলক, যাচাই লেনদেনের ভেতরে ([[TimeSlots::take()]])
            'slot' => [Rule::requiredIf((bool) $shop->slots_on), 'nullable', 'string', 'max:30'],
            // ⭐ গ্যাপ ৬১ — বড় COD-র ফোনের কোড
            'phone_code' => ['nullable', 'string', 'max:10'],
            // ⭐ গ্যাপ ৭০ — চেকআউটে কুপন
            'coupon' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9\-_]+$/'],
            // ⭐ গ্যাপ ৭১ — পয়েন্ট খরচ (কেবল লগইন করা ক্রেতা; যাচাই [[OrderPoints]])
            'points' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
        ]);

        // ⭐ গ্যাপ ৬১ — লগইন করা ক্রেতা (ফোন কোডে ঢোকা) পার; নইলে দেওয়া কোড এখনই খাটানো, ভুল হলে ফেরত
        $data['_cod_ok'] = $buyer !== null;

        if (! $data['_cod_ok'] && filled($data['phone_code'] ?? null)) {
            if (! $this->logins->confirm($shop, (string) $data['phone'], (string) $data['phone_code'])) {
                throw ValidationException::withMessages(['phone_code' => __('commerce::account.refuse.code_wrong')]);
            }

            $data['_cod_ok'] = true;
        }

        // ⭐ CO 18 Dec — দোকানে "অর্ডারে ফোনের কোড লাগবে" চালু: প্রতিটা অতিথি চেকআউটে কোড (লগইন করা ক্রেতা পার, COD-র নিয়মের মতো);
        //    কোড না দিলে এখনই পাঠানো আর ফেরত
        if ((bool) $shop->phone_code_required && ! $data['_cod_ok']) {
            $this->logins->sendCode($shop, (string) $data['phone'], $request->ip(), anyPhone: true);

            throw ValidationException::withMessages(['phone_code' => __('commerce::cod_check.needed_all')]);
        }

        if (filled($data['repeat_every'] ?? null) && $buyer === null) {
            throw ValidationException::withMessages(['repeat_every' => __('commerce::subscription.refuse.login')]);
        }

        // ⭐ ক্রেতার BIN — সুইচ বন্ধে ঘরটা আসেই না, এলেও নেওয়া হয় না; চালু থাকলে ৯ বা ১৩ অঙ্ক
        $data['buyer_bin'] = (bool) $shop->ask_bin ? BuyerBin::normalize($data['buyer_bin'] ?? null) : null;
        if (! BuyerBin::valid($data['buyer_bin'])) {
            throw ValidationException::withMessages(['buyer_bin' => __('commerce::checkout.bin_invalid')]);
        }

        $lines = [];

        foreach ($data['qty'] ?? [] as $productId => $qty) {
            $lines[] = ['product_id' => (int) $productId, 'qty' => (string) $qty];
        }

        if ($trade && filled($data['quick'] ?? null)) {
            $lines = [...$lines, ...$this->quickLines($shop, (string) $data['quick'])];
        }

        // ⭐ E3 — কিট ভেঙে উপাদানের লাইন (একই পণ্য এক লাইনে); শূন্য পরিমাণের লাইন বাদ
        $expanded = app(Bundles::class)->expand($shop, $data['kit'] ?? [], $lines);
        $lines = array_values(array_filter($expanded['lines'], fn (array $l) => bccomp((string) $l['qty'], '0', 4) > 0));
        // ⓘ কোন কিট কতটা — অর্ডারে রাখা (abos-64); লাইনের নোটে কিটের নাম
        $data['kits'] = $expanded['kits'];
        $data['line_notes'] = $expanded['notes'];
        // ⭐ E7 — উপহার: টিক, বার্তা, মোড়কের লাইন ([[GiftOptions]])
        $lines = app(GiftOptions::class)->lines($request, $shop, $lines, $data);
        // ⭐ E9 — পণ্যপ্রতি কম আর বেশির সীমা, মিলিয়ে নেওয়া লাইনে (কিটের উপাদান আর দ্রুত অর্ডারও) ([[OrderLimits]])
        app(OrderLimits::class)->check($shop, $lines);

        // ⭐ গ্যাপ ৫ — প্রতিষ্ঠানের লোকের অর্ডার নিজের সীমার বেশি হলে বসে না; অনুমোদনকারীর হ্যাঁ-র অপেক্ষায় ([[TradeMembers]]);
        //    কার্ট-মনে-করানো ধরা হয় না — অর্ডার বসেনি, ফেলে যাওয়াও নয়
        $members = app(TradeMembers::class);
        $member = $trade ? $members->current($request, $shop, $buyer) : null;

        if ($member !== null && $lines !== [] && $members->needsApproval($member, $total = $members->estimate($shop, $lines, (int) $member->customer_id))) {
            $data['_source'] = app(SocialEvents::class)->remembered($request, $shop);
            $members->ask($shop, $member, [...$this->orderAttrs($shop, $data, $trade), '_slot' => $data['slot'] ?? null], $lines, $total);

            return redirect()->route('commerce.account.show', $shop->public_id)->with('saved', __('commerce::trade.asked', ['total' => $total]));
        }

        // ⭐ D5জ — অর্ডারের আগেই কার্ট রাখা; অর্ডার ফিরলে কার্ট থাকে, বসলে শেষ ([[CartReminders]])
        $carts = app(CartReminders::class);
        $carts->capture($shop, (string) $data['phone'], $data['name'] ?? null, $lines, (bool) ($data['remind'] ?? false) && $shop->cart_reminders, $buyer?->id);

        // ⓘ নতুন গ্রাহক আর অর্ডার এক লেনদেনে — অর্ডার ফিরলে (মাল নেই, সীমা) গ্রাহকও থাকে না
        try {
            // ⭐ D6গ — কোথা থেকে এল (পাতা খোলার সময় মনে রাখা)
            $data['_source'] = app(SocialEvents::class)->remembered($request, $shop);
            // ⭐ গ্যাপ ১৪ — উপহারের তালিকার লিংক থেকে এলে সেই তালিকা
            $data['_registry'] = app(GiftRegistry::class)->rememberedFor($request, $shop);
            $data['_terms'] = $terms;
            $order = $this->placeFor($shop, $data, $lines, $buyer, $trade, app(Referrals::class)->rememberedFor($request, $shop));
            app(GiftRegistry::class)->forget($request, $shop);
        } catch (ValidationException $e) {
            // ⛔ বাকির সীমার কথায় গ্রাহকের বকেয়া আর সীমা থাকে — অচেনা ব্রাউজারে তা দেখানো যায় না; শুধু কী করবেন
            if (array_key_exists('customer_id', $e->errors())) {
                throw ValidationException::withMessages(['pay_mode' => $trade ? __('commerce::checkout.refuse.account_over_limit') : $this->codRefusal($shop, $data, $lines, $buyer)]);
            }

            // ⭐ গ্যাপ ৬১ — কোড লাগবে: এখন পাঠানো (লেনদেন ফিরে যাওয়ার পরে, তাই কোডের সারি থাকে); বেশি চাইলে সেই কথা
            if (array_key_exists('phone_code', $e->errors()) && ! $data['_cod_ok']) {
                $this->logins->sendCode($shop, (string) $data['phone'], $request->ip(), anyPhone: true);
            }

            throw $e;
        }

        // ⭐ গ্যাপ ৫ — প্রতিষ্ঠানের কোন লোক দিলেন
        if ($member !== null) {
            $order->forceFill(['trade_member_id' => $member->id])->save();
        }

        // ⭐ D5ঙ — পরের অর্ডার রাতের কাজে ([[Subscriptions::runDue()]]); প্রথমটা এইমাত্র বসল
        if ($buyer !== null && filled($data['repeat_every'] ?? null)) {
            app(Subscriptions::class)->start($shop, $buyer, $order, (int) $data['repeat_every'], $lines);
        }

        // ⭐ E6 — শেষ ধাপে পাঠানো কুপন অর্ডারে লেখা; খাটানো বিলে, Sales-এর নিজের কুপন-পথে (এখানে কোনো ছাড় নয়)
        $coupon = $carts->converted($shop, (string) $data['phone']);

        if ($coupon !== null && blank($order->coupon_code)) {
            $order->forceFill(['coupon_code' => $coupon])->save();
        }
        // ⭐ D6গ — অর্ডারের খবর Meta/TikTok-কে (সারির কাজে, চালু সংযোগ থাকলে)
        if (app(SocialEvents::class)->adsAllowed($request, $shop)) {
            app(SocialEvents::class)->purchase($order);
        }
        // ⭐ D6 কনসেন্ট — ক্রেতার নিজের টিক (খালি থাকলে আগের কথাই থাকে; লেখা CRM-এর খাতায়)
        $this->recordOffers($request, $shop, $order, $data, $buyer);
        // ⭐ D6 A/B — এই ক্রেতার রূপে অর্ডার গোনা
        app(Experiments::class)->converted($request, $shop, $order);
        // ⭐ D6 মাল্টি-কারেন্সি — ক্রেতা কোন মুদ্রায় দেখেছিলেন (বিল টাকাতেই)
        app(ShopCurrencies::class)->stamp($request, $shop, $order);

        return redirect()->route('commerce.pay.show', $order->pay_token)->with('placed', true);
    }

    /** @param array<string, mixed> $data */
    private function recordOffers(Request $request, Storefront $shop, OnlineOrder $order, array $data, ?Customer $buyer): void
    {
        $recorder = app(ConsentRecorder::class);

        // ⛔ অতিথির ফোন পুরনো গ্রাহকের সাথে মিললেও তার নামে "হ্যাঁ" নয় — কেবল লগইন করা ক্রেতা, নিজের অর্ডারে
        if ($buyer === null || (int) $order->customer_id !== (int) $buyer->id || ! $recorder->canRecord()) {
            return;
        }

        // ⓘ প্রমাণ: কোন দোকান, কোন অর্ডার, কোন IP থেকে
        $proof = 'web checkout '.$shop->code.' order '.($order->salesOrder?->document_no ?? '#'.$order->id).' ip '.$request->ip();

        foreach (['sms' => 'offers_sms', 'email' => 'offers_email'] as $channel => $field) {
            if (! empty($data[$field])) {
                $recorder->record((int) $buyer->id, $channel, true, $proof);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{product_id: int, qty: string}>  $lines
     */
    /**
     * ⭐ COD সীমায় আটকালে কী বলা (CO, 20 Dec 2026): "আপনার বাকির সীমা ৳X, এই অর্ডার ৳Y"।
     * ⛔ সীমা দেখানো কেবল নিজের ক্রেতাকে — লগইন করা, বা নতুন (তখন সীমা দোকানের শুরুর অঙ্ক, সবার জন্য একই)। ফোন লিখে
     *    অন্য কারো সীমা জানা যায় না: চেনা ফোনে লগইন ছাড়া কেবল অর্ডারের অঙ্ক।
     *
     * @param  array<string, mixed>  $data
     * @param  list<array{product_id: int, qty: string}>  $lines
     */
    private function codRefusal(Storefront $shop, array $data, array $lines, ?Customer $loggedIn): string
    {
        $known = $loggedIn ?? $this->buyers->known($shop, (string) $data['phone']);
        $total = app(TradeMembers::class)->estimate($shop, $lines, $known?->id === null ? null : (int) $known->id);

        $limit = match (true) {
            $loggedIn !== null => $loggedIn->effectiveCreditLimit(),
            $known === null => $this->buyers->startingLimit() ?? '0',
            default => null,
        };

        return $limit === null
            ? __('commerce::checkout.refuse.cod_over_limit_known', ['total' => Money::format($total)])
            : __('commerce::checkout.refuse.cod_over_limit', ['limit' => Money::format($limit), 'total' => Money::format($total)]);
    }

    private function placeFor(Storefront $shop, array $data, array $lines, ?Customer $loggedIn, bool $trade, ?int $referrerId = null): OnlineOrder
    {
        return DB::transaction(function () use ($shop, $data, $lines, $loggedIn, $trade, $referrerId) {
            // ⓘ D5খ — লগইন করা ক্রেতা নিজের নামেই; না হলে ফোনে খোঁজা বা নতুন
            $buyer = $loggedIn ?? $this->buyers->forPhone($shop, $data['name'], $data['phone']);
            // ⭐ E4 — বাছা ঘর আবার যাচাই, দোকানের সারি আটকে (শেষ জায়গা একজনই পান)
            $slot = app(TimeSlots::class)->take($shop, $data['slot'] ?? null);

            // ⓘ গ্যাপ ৩৪/৩৭ — সর্বনিম্ন অর্ডার আর "কেবল জোনে" কেবল এই পথে (ফর্ম থেকে এই চাবি আসে না)
            $placed = $this->orders->place($shop, ['customer_id' => (int) $buyer->id, ...$this->orderAttrs($shop, $data, $trade), ...$slot, 'checkout' => true,
                'cod_code_ok' => ($data['_cod_ok'] ?? false) === true, 'coupon' => $data['coupon'] ?? null,
                'points' => $data['points'] ?? null, 'points_ok' => $loggedIn !== null], $lines);

            // ⭐ গ্যাপ ৪০ — কোন শর্তে, কখন, কোন লেখায় সম্মতি — অর্ডার বসার একই লেনদেনে (রিভিউ: সম্মতি ছাড়া অর্ডার থাকে না);
            //    লেখার sha256 — পরে পাতা বদলালেও কোন লেখায় সম্মতি ছিল প্রমাণ থাকে
            if (($terms = $data['_terms'] ?? null) instanceof ContentPage) {
                $placed->forceFill(['terms_slug' => $terms->slug, 'terms_accepted_at' => now(),
                    'terms_hash' => hash('sha256', implode("\n", [(string) $terms->title_en, (string) $terms->title_bn, (string) $terms->body_en, (string) $terms->body_bn]))])->save();
            }

            // ⭐ D5ছ — নতুন ক্রেতা কারো লিংকে এলে "কে আনলেন" (না মিললে কিছুই না)
            app(Referrals::class)->attach($shop, $buyer, $placed, $referrerId);
            // ⭐ গ্যাপ ১৪ — উপহারের তালিকায় "দেওয়া হয়েছে" (একই লেনদেনে)
            app(GiftRegistry::class)->record(isset($data['_registry']) ? (int) $data['_registry'] : null, $shop, $placed, $lines);

            return $placed;
        });
    }

    /**
     * ⓘ অর্ডারের ঘর (গ্রাহক আর ঘর-সময় বাদে) — সরাসরি অর্ডারে আর গ্যাপ ৫-এর অনুমোদনের অপেক্ষায় একই ([[TradeMembers::ask()]])
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function orderAttrs(Storefront $shop, array $data, bool $trade): array
    {
        return [
            'fulfilment' => $data['fulfilment'],
            'channel' => 'web',
            'ship_name' => $data['name'],
            'ship_phone' => $data['phone'],
            'ship_address' => $data['ship_address'] ?? null,
            'ship_area' => $data['ship_area'] ?? null,
            // ⓘ ওয়েবে দোকান থেকে নেওয়া মানে দোকানের নিজের শাখায়
            'pickup_branch_id' => $data['fulfilment'] === Fulfilment::PICKUP->value ? (int) $shop->branch_id : null,
            'note' => $data['note'] ?? null,
            'pay_mode' => $data['pay_mode'] ?? ($trade ? OnlineOrder::ON_ACCOUNT : OnlineOrder::COD),
            'buyer_ref' => $data['buyer_ref'] ?? null,
            'buyer_bin' => $data['buyer_bin'] ?? null,
            'kits' => $data['kits'] ?? [],
            'is_gift' => $data['is_gift'] ?? false,
            'gift_message' => $data['gift_message'] ?? null,
            'gift_wrap' => $data['gift_wrap'] ?? false,
            'line_notes' => $data['line_notes'] ?? [],
            'source' => $data['_source']['source'] ?? null,
            'click_ids' => $data['_source']['clicks'] ?? [],
        ];
    }

    public function pay(Request $request): View
    {
        /** @var OnlineOrder $order */
        $order = $request->attributes->get('commerce_order');

        $due = $this->payments->due($order);

        return view('commerce::storefront.pay', [
            'shop' => $this->shop($request),
            'order' => $order->load(['salesOrder.lines.product']),
            'due' => $due,
            // ⭐ টাকা হয়তো কেটেছে, গেটওয়ের উত্তর আসেনি — ক্রেতা যেন আবার না দেন (৩১ ডিসেম্বর ২০২৬)
            'waiting' => $waiting = $this->payments->isWaiting($order),
            // ⓘ চালু গেটওয়ে — কেবল অর্ডার খোলা আর বাকি থাকলে
            'gateways' => ! $waiting && $order->status->isOpen() && bccomp($due, '0', 4) > 0
                ? PaymentGateway::query()->where('is_active', true)->whereIn('gateway', OnlinePayments::DRIVERS)->orderBy('gateway')->pluck('gateway')->all()
                : [],
            // ⭐ D5ক — ফেরত চাওয়ার ঘর, কেবল সীমার ভিতরে; আগের অনুরোধ আর তাদের অবস্থা
            'returnRoom' => $this->returns->returnable($order) ? $this->returns->room($order) : [],
            'returnKits' => $this->returns->returnable($order) ? $this->returns->kitRoom($order) : [],
            'returnRows' => OnlineReturn::query()->where('online_order_id', $order->id)->latest('id')->get(),
            // ⭐ D5ঘ — গিফট কার্ড / স্টোর ক্রেডিট
            'giftOn' => app(OrderGiftCards::class)->isOn(),
            'giftRows' => OrderGiftCard::query()->where('online_order_id', $order->id)->orderBy('id')->get(),
            // ⭐ গ্যাপ ৩১ — পার্সেল কোথায়
            'parcels' => app(BuyerParcels::class)->forOrders([$order->id])[$order->id] ?? collect(),
            // ⭐ গ্যাপ ৩৩ — ক্রেতা নিজে বাতিল (দোকানের সুইচ, সময়, টাকা নেই)
            'canCancel' => app(BuyerCancels::class)->allowed($order),
            // ⓘ রিভিউ — বোতাম না থাকলে কারণ (আটকানো, সময় পেরোনো, টাকা এসেছে বা টাকা দেওয়া চলছে)
            'cancelWhy' => app(BuyerCancels::class)->reason($order),
            // ⭐ গ্যাপ ৪৬
            'canFixAddress' => app(BuyerAddressFix::class)->allowed($order),
        ]);
    }

    /** ⭐ D5ঘ (23 Dec 2026) — পেমেন্ট লিংকের পাতা থেকে কার্ডে পরিশোধ; নিয়ম আর খাতা [[OrderGiftCards::apply()]]-এ */
    public function payGift(Request $request): RedirectResponse
    {
        /** @var OnlineOrder $order */
        $order = $request->attributes->get('commerce_order');
        $data = $request->validate([
            'gift_card' => ['required', 'array'],
            'gift_card.code' => ['required', 'string', 'max:24'],
            'gift_card.amount' => ['nullable', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            'gift_card.pin' => ['nullable', 'string', 'max:12'],
        ]);

        $row = app(OrderGiftCards::class)->apply($order, (string) $data['gift_card']['code'], $data['gift_card']['amount'] ?? null, $data['gift_card']['pin'] ?? null);

        return redirect()->route('commerce.pay.show', $order->pay_token)
            ->with('saved', __('commerce::payment.gift_paid', ['amount' => Money::format($row->amount, 2)]));
    }

    /** ⭐ গ্যাপ ৪০ — দোকানের শর্তের পাতা, কেবল প্রকাশিত থাকলে (নইলে শর্ত চাওয়া হয় না — অচল লিংকে সম্মতি নয়) */
    private function termsPage(Storefront $shop): ?ContentPage
    {
        return blank($shop->terms_slug) ? null : ContentPage::query()
            ->where('storefront_id', $shop->id)->where('slug', $shop->terms_slug)->where('is_published', true)->first();
    }

    /** ⭐ গ্যাপ ৩৩ — ক্রেতা লিংকের পাতা থেকে নিজে বাতিল; নিয়ম আর তালা [[BuyerCancels::cancel()]]-এ */
    public function buyerCancel(Request $request): RedirectResponse
    {
        /** @var OnlineOrder $order */
        $order = $request->attributes->get('commerce_order');
        $data = $request->validate(['note' => ['nullable', 'string', 'max:200']]);

        app(BuyerCancels::class)->cancel($order, $data['note'] ?? null);

        return redirect()->route('commerce.pay.show', $order->pay_token)->with('saved', __('commerce::buyer_cancel.done'));
    }

    /** ⭐ গ্যাপ ৪৬ — ক্রেতা লিংকের পাতা থেকে ঠিকানা ঠিক করেন; নিয়ম আর তালা [[BuyerAddressFix::change()]]-এ */
    public function fixAddress(Request $request): RedirectResponse
    {
        /** @var OnlineOrder $order */
        $order = $request->attributes->get('commerce_order');
        // ⛔ রিভিউ (abos-64) — লিংক হাতে থাকলেই ফোন বদল নয়; কেবল ঠিকানা (ফোন বদল লগইন করা ক্রেতার অ্যাকাউন্টে)
        $data = $request->validate(['ship_address' => self::ADDRESS_RULES['ship_address']]);

        app(BuyerAddressFix::class)->change($order, $data['ship_address'], null);

        return redirect()->route('commerce.pay.show', $order->pay_token)->with('saved', __('commerce::address_fix.done'));
    }

    /**
     * ⭐ D5ক (21 Dec 2026) — ক্রেতা পেমেন্ট লিংকের পাতা থেকে ফেরত চান। ⓘ চাবি লিংকের টোকেন; সীমা আর পরিমাণ [[OnlineReturns::request()]]-এ।
     */
    public function askReturn(Request $request): RedirectResponse
    {
        /** @var OnlineOrder $order */
        $order = $request->attributes->get('commerce_order');

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
            'qty' => ['nullable', 'array', 'max:200'],
            'qty.*' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            // ⭐ পুরো কিট ফেরত (E3 ফাঁক)
            'kit' => ['nullable', 'array', 'max:20'],
            'kit.*' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        $this->returns->request($order, ReturnController::lines($data['qty'] ?? []), $data['reason'], 'buyer', $data['kit'] ?? []);

        return back()->with('saved', __('commerce::return.buyer_asked'));
    }

    /**
     * ⭐ D3 (19 Dec 2026) — গেটওয়েতে পাঠানো। ⓘ অঙ্ক আমাদের হিসাবে ([[OnlinePayments::due()]]), ফর্ম থেকে নয়।
     */
    public function payWith(Request $request, string $token, string $gateway): RedirectResponse
    {
        /** @var OnlineOrder $order */
        $order = $request->attributes->get('commerce_order');
        $account = PaymentGateway::query()->where('gateway', $gateway)->where('is_active', true)->first();
        abort_if($account === null, 404);

        $return = route('api.commerce.pay.return', ['tran' => OnlinePayments::TRAN_SLOT]);

        $url = $this->payments->start($order, $account, [
            'success' => $return.'?state=success',
            'fail' => $return.'?state=fail',
            'cancel' => $return.'?state=cancel',
            'ipn' => route('api.commerce.pay.ipn'),
        ]);

        return redirect()->away($url);
    }

    /**
     * ⭐ D5গ দ্রুত অর্ডার — প্রতি লাইনে পণ্যের কোড বা বারকোড, তারপর পরিমাণ ("TEA250 24")। কেবল এই দোকানে প্রকাশিত পণ্য।
     *
     * @return list<array{product_id: int, qty: string}>
     */
    private function quickLines(Storefront $shop, string $text): array
    {
        $wanted = [];
        $bad = [];

        foreach (preg_split('/\R/', $text) ?: [] as $row) {
            $row = trim($row);

            if ($row === '') {
                continue;
            }

            if (count($wanted) >= 50 || preg_match('/^(\S+)[\s,;]+(\d{1,4})$/u', $row, $m) !== 1) {
                $bad[] = mb_substr($row, 0, 40);

                continue;
            }

            $wanted[] = [$m[1], $m[2]];
        }

        $codes = array_values(array_unique(array_column($wanted, 0)));
        $published = StorefrontProduct::query()->where('storefront_id', $shop->id)->where('published', true)->pluck('product_id');
        $found = Product::query()->whereIn('id', $published)->where('is_active', true)
            ->where(fn ($q) => $q->whereIn('code', $codes)->orWhereIn('barcode', $codes))->get(['id', 'code', 'barcode']);
        $out = [];

        foreach ($wanted as [$code, $qty]) {
            $product = $found->first(fn ($p) => $p->code === $code || $p->barcode === $code);

            if ($product === null) {
                $bad[] = $code;

                continue;
            }

            $out[] = ['product_id' => (int) $product->id, 'qty' => $qty];
        }

        if ($bad !== []) {
            throw ValidationException::withMessages(['quick' => __('commerce::checkout.refuse.quick_unknown', ['rows' => implode(', ', array_slice($bad, 0, 5))])]);
        }

        return $out;
    }

    private function shop(Request $request): Storefront
    {
        /** @var Storefront $shop */
        $shop = $request->attributes->get('commerce_shop');

        return $shop;
    }

    /**
     * ⓘ প্রকাশিত, চালু পণ্য — বিক্রিতে থাকলে কেনা যায়; "শেষ" দেখানো দোকানের সুইচে ([[Storefront::$show_sold_out]])।
     *
     * @return list<array{product: Product, price: ?string, state: ShelfState}>
     */
    /**
     * ⭐ গ্যাপ ৮ — ঠিকানা থেকে খোঁজার কথা, নরমভাবে (ভুল মান চুপচাপ বাদ — অতিথির পাতা ফেরানো হয় না)
     *
     * @return array{q: ?string, brand: ?string, category: ?string, option: ?string, min: ?string, max: ?string, in_stock: bool, sort: ?string}
     */
    private function finding(Request $request): array
    {
        $text = fn (string $key) => is_string($v = $request->query($key)) && trim($v) !== '' ? mb_substr(trim($v), 0, 80) : null;
        $money = fn (string $key) => is_string($v = $request->query($key)) && ($n = PlainNumber::from($v)) !== null && ! str_starts_with($n, '-') ? $n : null;
        $sort = $request->query('sort');

        return [
            'q' => $text('q'),
            'brand' => $text('brand'),
            // ⭐ গ্যাপ ১৬ — বিভাগ (মাস্টারের পণ্যের বিভাগের কোড)
            'category' => $text('category'),
            // Gap 79: colour / size (the variant's own label)
            'option' => $text('option'),
            'min' => $money('min'),
            'max' => $money('max'),
            'in_stock' => $request->boolean('in_stock'),
            'sort' => is_string($sort) && in_array($sort, self::SORTS, true) ? $sort : null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array{q: ?string, brand: ?string, category: ?string, option: ?string, min: ?string, max: ?string, in_stock: bool, sort: ?string}  $find
     * @param  list<string>  $terms
     * @return list<array<string, mixed>>
     */
    private function filtered(array $lines, array $find, array $terms = []): array
    {
        // ⓘ ক্রেতার লেখা আর তার সমার্থক শব্দগুলো — যেকোনো একটা মিললেই
        $terms = $terms !== [] ? $terms : ($find['q'] !== null ? [mb_strtolower($find['q'])] : []);

        $out = array_filter($lines, function (array $l) use ($find, $terms) {
            $p = $l['product'];
            $hay = mb_strtolower($p->name_en.' '.$p->name_bn.' '.$p->code.' '.$this->brandOf($p));

            if ($terms !== [] && ! collect($terms)->contains(fn (string $t) => str_contains($hay, $t))) {
                return false;
            }

            if ($find['brand'] !== null && $this->brandOf($p) !== $find['brand']) {
                return false;
            }

            if ($find['category'] !== null && $p->categoryRow?->code !== $find['category']) {
                return false;
            }

            if ($find['option'] !== null && mb_strtolower(trim((string) $p->variant_label)) !== mb_strtolower($find['option'])) {
                return false;
            }

            // ⓘ দাম — ক্রেতাকে দেখানো দামে (ভ্যাটসহ দোকানে ভ্যাটসহ)
            if (($find['min'] !== null && bccomp((string) $l['price'], $find['min'], 2) < 0) || ($find['max'] !== null && bccomp((string) $l['price'], $find['max'], 2) > 0)) {
                return false;
            }

            return ! $find['in_stock'] || $l['state'] !== ShelfState::SOLD_OUT;
        });

        if ($find['sort'] === 'price_high') {
            return collect($out)->sort(fn (array $a, array $b) => bccomp(Money::of($b['price']), Money::of($a['price']), 4))->values()->all();
        }

        return array_values($out);
    }

    private function brandOf(Product $product): ?string
    {
        $name = $product->brandRow?->name_en ?? (filled($product->brand) ? (string) $product->brand : null);

        return $name !== null ? trim($name) : null;
    }

    private function onSale(Storefront $shop, bool $trade = false, ?int $customerId = null): array
    {
        $ids = StorefrontProduct::query()->where('storefront_id', $shop->id)->where('published', true)->pluck('product_id');
        $products = Product::query()->with(['brandRow', 'categoryRow'])->whereIn('id', $ids)->where('is_active', true)->orderBy('name_en')->limit(500)->get();
        // ⭐ গ্যাপ ১৩ — প্রতিষ্ঠানের নিজের ক্যাটালগ (দাম আর পণ্য) তাকেই ([[TradeCatalogs]])
        $shelf = $this->shelf->linesFor($shop, $products->all(), null, $trade, $trade ? $customerId : null);
        $out = [];

        foreach ($products as $product) {
            $line = $shelf[$product->id] ?? null;

            if ($line === null || $line->price === null) {
                continue;
            }

            // ⓘ গ্যাপ ৬৫ — প্রি/ব্যাক-অর্ডারও কেনা যায়
            $buyable = $line->state->canBeBought();

            if ($buyable || ($line->state === ShelfState::SOLD_OUT && $shop->show_sold_out)) {
                // ⓘ 'price' — ক্রেতাকে দেখানো দাম (ভ্যাটসহ দোকানে ভ্যাটসহ); 'rate' — বিক্রয়ের দর (উদ্ধৃতির শুরুর দর এটাই)
                $out[] = ['product' => $product, 'price' => $line->shownPrice(), 'rate' => $line->price, 'state' => $line->state, 'flash' => $line->flash, 'sellable' => (string) $line->sellable, 'available_on' => $line->availableOn];
            }
        }

        return $out;
    }
}
