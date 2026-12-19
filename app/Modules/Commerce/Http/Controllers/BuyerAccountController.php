<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Contracts\ConsentRecorder;
use App\Core\Contracts\CustomerConsent;
use App\Core\Support\CompanyContext;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\BuyerAddress;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\QuoteRequest;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\TradeRequest;
use App\Modules\Commerce\Services\BuyerBills;
use App\Modules\Commerce\Services\BuyerLogins;
use App\Modules\Commerce\Services\QuoteRequests;
use App\Modules\Commerce\Services\TradeMembers;
use App\Modules\Commerce\Services\WebBuyers;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Http\Controllers\SalesPrintController;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * ক্রেতার অ্যাকাউন্ট — D5খ (22 Dec 2026): ফোনে কোড দিয়ে লগইন, নিজের অর্ডার (এই দোকানের), ঠিকানার খাতা।
 *
 * ⓘ খোলা দোকানের দরজায় ([[OpensTheShopDoor]]) — কোম্পানি ঠিকানা থেকে। ⛔ প্রতিটা পাতা কেবল সেশনের নিজের গ্রাহকের সারি দেখায়;
 *    অন্যের ঠিকানার নম্বর দিলে ৪০৪ ([[address()]])।
 */
final class BuyerAccountController extends Controller
{
    /** ⓘ এক গ্রাহকের ঠিকানার সীমা — খাতা ফুলে না ওঠে */
    public const MAX_ADDRESSES = 10;

    public function __construct(private readonly BuyerLogins $logins) {}

    public function loginForm(Request $request): View|RedirectResponse
    {
        $shop = $this->shop($request);

        if ($this->logins->current($request, $shop) !== null) {
            return redirect()->route('commerce.account.show', $shop->public_id);
        }

        return view('commerce::storefront.login', ['shop' => $shop, 'phone' => (string) $request->session()->get('commerce_login_phone', '')]);
    }

    public function sendCode(Request $request): RedirectResponse
    {
        $shop = $this->shop($request);
        $data = $request->validate(['phone' => ['required', 'string', 'max:20']]);

        $this->logins->sendCode($shop, $data['phone'], $request->ip());
        $request->session()->put('commerce_login_phone', $data['phone']);

        return redirect()->route('commerce.account.login', $shop->public_id)->with('saved', __('commerce::account.code_sent'));
    }

    public function logIn(Request $request): RedirectResponse
    {
        $shop = $this->shop($request);
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'string', 'regex:/^\d{6}$/'],
        ]);

        $customer = $this->logins->verify($shop, $data['phone'], $data['code']);
        $this->logins->logIn($request, $shop, $customer);
        // ⭐ গ্যাপ ৫ — প্রতিষ্ঠানের নিজের ফোন না হলে কোন লোক ([[TradeMembers]]); প্রতিষ্ঠানের ফোনে লগইন = প্রতিষ্ঠান নিজে
        $members = app(TradeMembers::class);
        $member = app(WebBuyers::class)->known($shop, $data['phone']) === null ? $members->byPhone($shop, $data['phone']) : null;
        $members->logIn($request, $shop, $member !== null && (int) $member->customer_id === (int) $customer->id ? $member : null);
        $request->session()->forget('commerce_login_phone');

        return redirect()->route('commerce.account.show', $shop->public_id);
    }

    public function show(Request $request): View|RedirectResponse
    {
        $shop = $this->shop($request);
        $customer = $this->logins->current($request, $shop);

        if ($customer === null) {
            return redirect()->route('commerce.account.login', $shop->public_id);
        }

        // ⭐ গ্যাপ ৫ — প্রতিষ্ঠানের লোক: নিজের অপেক্ষার চাওয়া; প্রতিষ্ঠান নিজে বা অনুমোদনকারী: সবার অপেক্ষার চাওয়া
        $members = app(TradeMembers::class);
        $member = $members->current($request, $shop, $customer);
        $isTrade = app(\App\Modules\Commerce\Services\TradeBuyers::class)->isTrade($shop, $customer);

        $tradeAsks = $isTrade
            ? TradeRequest::query()->with(['member', 'decider', 'onlineOrder.salesOrder'])->where('storefront_id', $shop->id)->where('customer_id', $customer->id)
                ->when($member !== null && ! $member->approves(), fn ($q) => $q->where('member_id', $member->id))
                ->orderByRaw("CASE status WHEN 'waiting' THEN 0 ELSE 1 END")->latest('id')->limit(30)->get()
            : collect();

        return view('commerce::storefront.account', [
            'shop' => $shop,
            'customer' => $customer,
            'tradeMember' => $member,
            'tradeDecides' => $isTrade && $members->canDecide($member),
            'tradeAsks' => $tradeAsks,
            'tradeNames' => \App\Modules\Inventory\Models\Product::query()
                ->whereIn('id', $tradeAsks->flatMap(fn (TradeRequest $r) => array_map(fn ($l) => (int) $l['product_id'], (array) $r->lines))->unique()->all())
                ->pluck('name_en', 'id')->all(),
            'orders' => $orders = OnlineOrder::query()->with('salesOrder')->where('storefront_id', $shop->id)->where('customer_id', $customer->id)
                ->latest('id')->limit(50)->get(),
            // ⭐ গ্যাপ ২৪ — নিজের বিল (PDF), অর্ডার ধরে
            'bills' => app(BuyerBills::class)->forOrders($orders, $customer),
            // ⭐ গ্যাপ ৩১ — পার্সেল কোথায়, অর্ডার ধরে
            'parcels' => app(\App\Modules\Commerce\Services\BuyerParcels::class)->forOrders($orders->pluck('id')),
            // ⭐ গ্যাপ ৩৩ — কোন অর্ডার ক্রেতা নিজে বাতিল করতে পারেন
            'cancellable' => app(\App\Modules\Commerce\Services\BuyerCancels::class)->allowedIds($orders, $shop),
            // ⭐ গ্যাপ ৪৬ — কোন অর্ডারের ঠিকানা ক্রেতা নিজে ঠিক করতে পারেন
            'fixable' => app(\App\Modules\Commerce\Services\BuyerAddressFix::class)->allowedIds($orders, $shop),
            // Gap 81: which orders can still be returned (the request itself is on the order's own page)
            'returnable' => app(\App\Modules\Commerce\Services\OnlineReturns::class)->returnableIds($orders),
            'addresses' => BuyerAddress::query()->where('customer_id', $customer->id)->orderByDesc('is_default')->orderBy('id')->get(),
            // ⭐ D5ছ — বন্ধু আনার লিংক আর পুরস্কার (দোকানে চালু থাকলে)
            'invite' => (bool) $shop->referral_on ? route('commerce.storefront.show', [$shop->public_id, 'ref' => app(\App\Modules\Commerce\Services\Referrals::class)->codeFor($customer)]) : null,
            'referrals' => \App\Modules\Commerce\Models\Referral::query()->where('referrer_id', $customer->id)->where('storefront_id', $shop->id)->get(['status', 'amount']),
            // ⭐ D5ঙ — নিজের সাবস্ক্রিপশন, এই দোকানের
            // ⭐ D6ক — রিভিউ লেখার পণ্য আর নিজের রিভিউ
            'toReview' => \App\Modules\Inventory\Models\Product::query()
                ->whereIn('id', array_keys(app(\App\Modules\Commerce\Services\Reviews::class)->reviewable($shop, $customer)))->orderBy('name_en')->get(['id', 'name_en', 'name_bn']),
            'myReviews' => \App\Modules\Commerce\Models\Review::query()->with('product')->where('storefront_id', $shop->id)->where('customer_id', $customer->id)->latest('id')->get(),
            // ⭐ D5ঝ — পছন্দের তালিকা
            'wishes' => \App\Modules\Commerce\Models\WishlistItem::query()->with('product')->where('storefront_id', $shop->id)
                ->where('customer_id', $customer->id)->latest('id')->get(),
            // ⭐ D6 কনসেন্ট — অফারের হ্যাঁ/না (খাতা থাকলে); true/false/null
            // ⭐ E2 — নিজের চাওয়া দর (বিক্রয়ের উদ্ধৃতি; দর দেখা যায় পাঠানো হলে)
            'quotes' => QuoteRequest::query()->with('quotation')->where('storefront_id', $shop->id)->where('customer_id', $customer->id)
                ->latest('id')->limit(20)->get()->map(function (QuoteRequest $ask) {
                    $shown = app(QuoteRequests::class)->shown($ask);

                    return ['ask' => $ask, 'shown' => $shown, 'order' => $shown === null ? null : app(QuoteRequests::class)->onlineOrderFor($shown)];
                }),
            'offers' => app(ConsentRecorder::class)->canRecord()
                ? ['sms' => app(CustomerConsent::class)->allows((int) $customer->id, 'sms'), 'email' => app(CustomerConsent::class)->allows((int) $customer->id, 'email')]
                : null,
            'subscriptions' => \App\Modules\Commerce\Models\Subscription::query()->with('lines.product')->where('storefront_id', $shop->id)
                ->where('customer_id', $customer->id)->where('status', '!=', \App\Modules\Commerce\Models\Subscription::CANCELLED)->orderBy('id')->get(),
        ]);
    }

    public function saveAddress(Request $request): RedirectResponse
    {
        $shop = $this->shop($request);
        $customer = $this->mustBeIn($request, $shop);

        $data = $request->validate([
            'label' => ['required', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'address' => ['required', 'string', 'max:500'],
            'area' => ['nullable', 'string', 'max:120'],
            'is_default' => ['nullable', 'boolean'],
        ]);

        DB::transaction(function () use ($customer, $data, $request) {
            // ⓘ গ্রাহকের সারিতে তালা — একসাথে দুই অনুরোধে সীমা পেরোয় না
            Customer::query()->whereKey($customer->id)->lockForUpdate()->first();

            if (BuyerAddress::query()->where('customer_id', $customer->id)->count() >= self::MAX_ADDRESSES) {
                throw \Illuminate\Validation\ValidationException::withMessages(['address' => __('commerce::account.refuse.too_many_addresses', ['max' => self::MAX_ADDRESSES])]);
            }

            $default = $request->boolean('is_default') || ! BuyerAddress::query()->where('customer_id', $customer->id)->exists();

            if ($default) {
                BuyerAddress::query()->where('customer_id', $customer->id)->update(['is_default' => false]);
            }

            BuyerAddress::query()->create([
                'company_id' => CompanyContext::id(),
                'customer_id' => $customer->id,
                'label' => $data['label'],
                'name' => $data['name'],
                'phone' => $data['phone'],
                'address' => $data['address'],
                'area' => $data['area'] ?? null,
                'is_default' => $default,
            ]);
        });

        return back()->with('saved', __('commerce::account.address_saved'));
    }

    public function deleteAddress(Request $request, string $shop, int $address): RedirectResponse
    {
        $store = $this->shop($request);
        $customer = $this->mustBeIn($request, $store);

        $this->address($customer, $address)->delete();

        return back()->with('saved', __('commerce::account.address_deleted'));
    }

    /** ⭐ D5ঙ — নিজের সাবস্ক্রিপশন; ⛔ অন্যের id → 404 */
    public function subscription(Request $request, string $shop, int $subscription, string $action): RedirectResponse
    {
        $store = $this->shop($request);
        $customer = $this->mustBeIn($request, $store);
        $row = \App\Modules\Commerce\Models\Subscription::query()->whereKey($subscription)->where('storefront_id', $store->id)
            ->where('customer_id', $customer->id)->first();
        abort_if($row === null, 404);

        $service = app(\App\Modules\Commerce\Services\Subscriptions::class);
        match ($action) {
            'pause' => $service->pause($row),
            'resume' => $service->resume($row),
            'skip' => $service->skip($row),
            default => $service->cancel($row),
        };

        return back()->with('saved', __('commerce::subscription.done.'.$action));
    }

    /** ⭐ D6ক — নিজের হাতে পাওয়া পণ্যের রিভিউ লেখা/বদলানো (অপেক্ষায় বসে) */
    public function review(Request $request, string $shop, int $product): RedirectResponse
    {
        $store = $this->shop($request);
        $customer = $this->mustBeIn($request, $store);
        $data = $request->validate([
            'rating' => ['required', 'integer', 'between:1,5'],
            'body' => ['nullable', 'string', 'max:'.\App\Modules\Commerce\Services\Reviews::MAX_BODY],
        ]);

        app(\App\Modules\Commerce\Services\Reviews::class)->write($store, $customer, $product, (int) $data['rating'], $data['body'] ?? null);

        return back()->with('saved', __('commerce::review.thanks'));
    }

    /** ⭐ E8 — পণ্য নিয়ে প্রশ্ন (নিজের নামে, এই দোকানে প্রকাশিত পণ্যে); উত্তর এলে পণ্যের পাতায় */
    public function ask(Request $request, string $shop, int $product): RedirectResponse
    {
        $store = $this->shop($request);
        $customer = $this->mustBeIn($request, $store);
        $data = $request->validate([
            'question' => ['required', 'string', 'max:'.\App\Modules\Commerce\Services\Questions::MAX_BODY],
        ]);

        app(\App\Modules\Commerce\Services\Questions::class)->ask($store, $customer, $product, (string) $data['question']);

        return back()->with('saved', __('commerce::question.thanks'));
    }

    /** ⭐ D5ঝ — পছন্দের তালিকায় রাখা/সরানো (নিজের, এই দোকানের প্রকাশিত পণ্য) */
    public function wish(Request $request, string $shop, int $product): RedirectResponse
    {
        $store = $this->shop($request);
        $customer = $this->mustBeIn($request, $store);
        $now = app(\App\Modules\Commerce\Services\Wishlists::class)->toggle($store, $customer, $product);

        return back()->with('saved', __($now ? 'commerce::wishlist.added' : 'commerce::wishlist.removed'));
    }

    /** ⭐ রিভিউ (গ্যাপ ৪৭) — দাম কমলে SMS: ক্রেতার নিজের হ্যাঁ/না; দোকানে সুইচ বন্ধ হলে কিছু নয় */
    public function priceAlerts(Request $request, string $shop): RedirectResponse
    {
        $store = $this->shop($request);
        $customer = $this->mustBeIn($request, $store);
        abort_unless((bool) $store->price_drop_sms, 404);
        $data = $request->validate(['ok' => ['required', 'boolean']]);

        app(\App\Modules\Commerce\Services\Wishlists::class)->setPriceAlerts($store, $customer, (bool) $data['ok']);

        return back()->with('saved', __('commerce::wishlist.price_alert_saved'));
    }

    /** ⭐ গ্যাপ ৫ — প্রতিষ্ঠানের লোকের সীমার বেশি অর্ডারে হ্যাঁ/না (প্রতিষ্ঠান নিজে বা অনুমোদনকারী; নিজের চাওয়ায় নয়) */
    public function trade(Request $request, string $shop, int $ask, string $answer): RedirectResponse
    {
        $store = $this->shop($request);
        $customer = $this->mustBeIn($request, $store);
        $members = app(TradeMembers::class);
        // ⛔ অন্য প্রতিষ্ঠান বা অন্য দোকানের চাওয়া — অস্তিত্বও জানানো হয় না
        $row = TradeRequest::query()->whereKey($ask)->where('storefront_id', $store->id)->where('customer_id', $customer->id)->firstOrFail();
        $data = $request->validate(['note' => ['nullable', 'string', 'max:300']]);

        $order = $members->decide($store, $row, $customer, $members->current($request, $store, $customer), $answer === 'approve', $data['note'] ?? null);

        return back()->with('saved', $order !== null
            ? __('commerce::trade.approved', ['no' => $order->salesOrder?->document_no ?? '#'.$order->id])
            : __('commerce::trade.refused'));
    }

    /** ⭐ E2 — পাঠানো দরে রাজি / রাজি নন (নিজের চাওয়া দরেই কেবল) */
    public function quoteAnswer(Request $request, string $shop, int $quote, string $answer): RedirectResponse
    {
        $store = $this->shop($request);
        $customer = $this->mustBeIn($request, $store);
        $ask = QuoteRequest::query()->whereKey($quote)->where('storefront_id', $store->id)->where('customer_id', $customer->id)->firstOrFail();
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);

        app(QuoteRequests::class)->answer($ask, $answer === 'accept', $data['note'] ?? null);

        return back()->with('saved', __($answer === 'accept' ? 'commerce::quote.accepted' : 'commerce::quote.rejected'));
    }

    public function logOut(Request $request): RedirectResponse
    {
        $shop = $this->shop($request);
        $this->logins->logOut($request, $shop);

        return redirect()->route('commerce.storefront.show', $shop->public_id);
    }

    private function address(Customer $customer, int $id): BuyerAddress
    {
        $row = BuyerAddress::query()->whereKey($id)->where('customer_id', $customer->id)->first();
        abort_if($row === null, 404);

        return $row;
    }

    /** ⭐ D6 কনসেন্ট — অফারের SMS/মেইলে হ্যাঁ বা না; লেখা CRM-এর খাতায় ([[ConsentRecorder]]) */
    public function offers(Request $request): RedirectResponse
    {
        $shop = $this->shop($request);
        $customer = $this->mustBeIn($request, $shop);
        $data = $request->validate(['channel' => ['required', Rule::in(['sms', 'email'])], 'yes' => ['required', 'boolean']]);
        $recorder = app(ConsentRecorder::class);
        abort_unless($recorder->canRecord(), 404);
        $recorder->record((int) $customer->id, $data['channel'], (bool) $data['yes'], 'web account '.$shop->code);

        return back()->with('saved', __('commerce::account.offers_saved'));
    }

    /**
     * ⭐ গ্যাপ ২৪ — নিজের বিলের PDF; ক্রেতা সেশন থেকে, বিল তাঁর নিজের অর্ডারের হতে হবে ([[BuyerBills::find()]])।
     * ⓘ কাগজ বিক্রয়ের নিজের বিলের ছাপা — নতুন অনুরোধে কেবল কাগজের মাপ যায়, কর্মীর কোনো বাছাই নয়।
     */
    public function bill(Request $request, string $shop, string $bill): Response
    {
        $store = $this->shop($request);
        $customer = $this->mustBeIn($request, $store);
        $invoice = app(BuyerBills::class)->find($store, $customer, $bill);
        abort_if($invoice === null, 404);

        $paper = $request->query('paper');
        $clean = Request::create($request->url(), 'GET', is_string($paper) ? ['paper' => $paper] : []);

        $response = app(SalesPrintController::class)->invoice($clean, $invoice);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    /** ⭐ গ্যাপ ৩৬ — নিজের তথ্য JSON ফাইলে; ⓘ সেশনের নিজের গ্রাহক কেবল, ক্যাশ নয় */
    public function myData(Request $request): \Illuminate\Http\JsonResponse
    {
        $store = $this->shop($request);
        $customer = $this->mustBeIn($request, $store);

        return response()->json(app(\App\Modules\Commerce\Services\BuyerData::class)->export($store, $customer), 200, [
            'Content-Disposition' => 'attachment; filename="my-data-'.now()->format('Ymd').'.json"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex, nofollow',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    /** ⭐ গ্যাপ ৩৩ — নিজের অর্ডার নিজে বাতিল; ⓘ অর্ডার এই দোকানের আর এই ক্রেতার, নইলে 404 */
    public function cancelOrder(Request $request, string $shop, string $order): RedirectResponse
    {
        $store = $this->shop($request);
        $customer = $this->mustBeIn($request, $store);
        $row = OnlineOrder::query()->where('public_id', $order)->where('storefront_id', $store->id)
            ->where('customer_id', $customer->id)->first();
        abort_if($row === null, 404);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:200']]);

        app(\App\Modules\Commerce\Services\BuyerCancels::class)->cancel($row, $data['note'] ?? null);

        return back()->with('saved', __('commerce::buyer_cancel.done'));
    }

    /** ⭐ গ্যাপ ৪৬ — নিজের অর্ডারের ঠিকানা ঠিক করা; ⓘ অর্ডার এই দোকানের আর এই ক্রেতার, নইলে 404 */
    public function fixAddress(Request $request, string $shop, string $order): RedirectResponse
    {
        $store = $this->shop($request);
        $customer = $this->mustBeIn($request, $store);
        $row = OnlineOrder::query()->where('public_id', $order)->where('storefront_id', $store->id)
            ->where('customer_id', $customer->id)->first();
        abort_if($row === null, 404);
        $data = $request->validate(StorefrontController::ADDRESS_RULES);

        app(\App\Modules\Commerce\Services\BuyerAddressFix::class)->change($row, $data['ship_address'], $data['ship_phone']);

        return back()->with('saved', __('commerce::address_fix.done'));
    }

    private function mustBeIn(Request $request, Storefront $shop): Customer
    {
        $customer = $this->logins->current($request, $shop);
        abort_if($customer === null, 403);

        return $customer;
    }

    private function shop(Request $request): Storefront
    {
        /** @var Storefront $shop */
        $shop = $request->attributes->get('commerce_shop');

        return $shop;
    }
}
