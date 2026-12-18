<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\WishlistShare;
use App\Modules\Commerce\Services\BuyerLogins;
use App\Modules\Commerce\Services\GiftRegistry;
use App\Modules\Commerce\Services\SavedCarts;
use App\Modules\Commerce\Services\WishlistShares;
use App\Modules\Customer\Models\Customer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * ⭐ E5 (2 Jan 2028) — ক্রেতার সংরক্ষিত কার্ট আর পছন্দের তালিকার শেয়ার-লিংক ([[SavedCarts]], [[WishlistShares]])।
 *
 * ⛔ লেখার সব পথ কেবল সেশনের নিজের ক্রেতার (লগইন না থাকলে 403), নিজের সারি (অন্যেরটা 404)।
 * ⓘ খোলা শেয়ার-পাতা ([[shared()]]) লগইন ছাড়া — চাবি ৪০ অক্ষরের টোকেন; কিছু বদলায় না।
 */
final class SavedCartController extends Controller
{
    public function __construct(
        private readonly BuyerLogins $logins,
        private readonly SavedCarts $carts,
        private readonly WishlistShares $shares,
    ) {}

    /** ⓘ দোকানের পাতার চেকআউট-ফর্ম থেকে (আলাদা বোতাম, formaction) — পরিমাণগুলো একটা নামে */
    public function store(Request $request): RedirectResponse
    {
        $shop = $this->shop($request);
        $buyer = $this->mustBeIn($request, $shop);
        $data = $request->validate([
            'cart_name' => ['required', 'string', 'max:60'],
            'qty' => ['nullable', 'array', 'max:'.SavedCarts::MAX_LINES],
        ]);

        $cart = $this->carts->save($shop, $buyer, (string) $data['cart_name'], (array) ($data['qty'] ?? []));

        return redirect()->route('commerce.account.show', $shop->public_id)->with('saved', __('commerce::saved.saved', ['name' => $cart->name]));
    }

    /** ⓘ দোকানের পাতায় পরিমাণ বসানো (ফর্মের আগের লেখা হয়ে) — দাম তখনকার, কিছু কেনা হয় না */
    public function open(Request $request, string $shop, int $cart): RedirectResponse
    {
        $store = $this->shop($request);
        $buyer = $this->mustBeIn($request, $store);
        $fill = $this->carts->prefill($store, $this->carts->mine($store, $buyer, $cart));

        $back = redirect()->route('commerce.storefront.show', $store->public_id)->withInput(['qty' => $fill['qty']]);

        return $fill['dropped'] > 0 ? $back->with('saved', __('commerce::saved.dropped', ['n' => $fill['dropped']])) : $back;
    }

    public function rename(Request $request, string $shop, int $cart): RedirectResponse
    {
        $store = $this->shop($request);
        $buyer = $this->mustBeIn($request, $store);
        $data = $request->validate(['name' => ['required', 'string', 'max:60']]);

        $this->carts->rename($this->carts->mine($store, $buyer, $cart), (string) $data['name']);

        return redirect()->route('commerce.account.show', $store->public_id)->with('saved', __('commerce::saved.renamed'));
    }

    public function destroy(Request $request, string $shop, int $cart): RedirectResponse
    {
        $store = $this->shop($request);
        $buyer = $this->mustBeIn($request, $store);

        $this->carts->mine($store, $buyer, $cart)->delete();

        return redirect()->route('commerce.account.show', $store->public_id)->with('saved', __('commerce::saved.deleted'));
    }

    /** ⓘ শেয়ার-লিংক বানানো; `fresh=1` হলে নতুন টোকেন (পুরনো লিংক তখনই বন্ধ) */
    public function share(Request $request): RedirectResponse
    {
        $shop = $this->shop($request);
        $buyer = $this->mustBeIn($request, $shop);

        $this->shares->make($shop, $buyer, $request->boolean('fresh'));

        return redirect()->route('commerce.account.show', $shop->public_id)->with('saved', __('commerce::saved.share_made'));
    }

    public function stopShare(Request $request): RedirectResponse
    {
        $shop = $this->shop($request);
        $buyer = $this->mustBeIn($request, $shop);

        $this->shares->stop($shop, $buyer);

        return redirect()->route('commerce.account.show', $shop->public_id)->with('saved', __('commerce::saved.share_stopped'));
    }

    /** ⓘ খোলা পড়ার-পাতা — কেবল পণ্যের নাম, দাম, অবস্থা; ক্রেতার কিছু নয়; noindex */
    public function shared(Request $request, string $shop, string $token): View
    {
        $store = $this->shop($request);
        $items = $this->shares->page($store, $token);
        abort_if($items === null, 404);

        // ⭐ গ্যাপ ১৪ — কতটা দেওয়া হয়েছে (কে দিলেন নয়)
        $shareId = (int) WishlistShare::query()->where('storefront_id', $store->id)->where('token', $token)->value('id');

        return view('commerce::storefront.wishlist-shared', ['shop' => $store, 'items' => $items, 'token' => $token,
            'given' => app(GiftRegistry::class)->given($shareId)]);
    }

    /** ⭐ গ্যাপ ১৪ — "উপহার দিন": তালিকাটা সেশনে, তারপর দোকানে; এই সেশনের অর্ডারে তালিকার পণ্যগুলো উপহার হিসেবে জমে */
    public function give(Request $request, string $shop, string $token): RedirectResponse
    {
        $store = $this->shop($request);
        abort_unless(app(GiftRegistry::class)->remember($request, $store, $token), 404);

        return redirect()->route('commerce.storefront.show', $store->public_id)->with('saved', __('commerce::saved.giving'));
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
