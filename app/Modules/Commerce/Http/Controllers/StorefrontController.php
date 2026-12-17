<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Models\StorefrontProduct;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\OnlinePayments;
use App\Modules\Commerce\Services\OnlineReturns;
use App\Modules\Commerce\Services\ShopShelf;
use App\Modules\Commerce\Services\WebBuyers;
use App\Modules\Commerce\Support\Fulfilment;
use App\Modules\Commerce\Support\ShelfState;
use App\Modules\Inventory\Models\Product;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
    public function __construct(
        private readonly ShopShelf $shelf,
        private readonly OnlineOrders $orders,
        private readonly WebBuyers $buyers,
        private readonly OnlinePayments $payments,
        private readonly OnlineReturns $returns,
    ) {}

    public function show(Request $request): View
    {
        $shop = $this->shop($request);

        return view('commerce::storefront.show', [
            'shop' => $shop,
            'lines' => $this->onSale($shop),
            'fulfilments' => [Fulfilment::DELIVERY->value, Fulfilment::PICKUP->value],
            // ⓘ আগাম টাকার পথ কেবল চালু গেটওয়ে থাকলে
            'payModes' => $this->payModes(),
            // ⭐ D5খ — লগইন করা ক্রেতার নাম, ফোন আর মূল ঠিকানা আগে থেকে বসানো (বদলানো যায়)
            'buyer' => $buyer = app(\App\Modules\Commerce\Services\BuyerLogins::class)->current($request, $shop),
            'savedAddress' => $buyer === null ? null : \App\Modules\Commerce\Models\BuyerAddress::query()->where('customer_id', $buyer->id)
                ->orderByDesc('is_default')->orderBy('id')->first(),
            // ⭐ D4 — জোন আর চার্জ, এলাকার ঘরের নিচে দেখানোর জন্য (চার্জ অর্ডারে বসে সার্ভারের হিসাবে)
            'zones' => \App\Modules\Commerce\Models\DeliveryZone::query()->where('is_active', true)->orderBy('name')->get(['name', 'areas', 'charge', 'days']),
        ]);
    }

    /** @return list<string> */
    private function payModes(): array
    {
        $online = PaymentGateway::query()->where('is_active', true)->whereIn('gateway', OnlinePayments::DRIVERS)->exists();

        return $online ? [OnlineOrder::PREPAID, OnlineOrder::COD] : [OnlineOrder::COD];
    }

    public function checkout(Request $request): RedirectResponse
    {
        $shop = $this->shop($request);

        // ⓘ যন্ত্রের ফর্ম-ভরা — মানুষ এই ঘর দেখেন না; চুপচাপ ফেরানো, কোনো সারি নয়
        if (filled($request->input('website'))) {
            return redirect()->route('commerce.storefront.show', $shop->public_id);
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s]{9,20}$/'],
            'fulfilment' => ['required', Rule::in([Fulfilment::DELIVERY->value, Fulfilment::PICKUP->value])],
            'ship_address' => ['nullable', 'required_if:fulfilment,delivery', 'string', 'max:500'],
            'ship_area' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:500'],
            'pay_mode' => ['nullable', Rule::in($this->payModes())],
            'qty' => ['required', 'array', 'max:50'],
            'qty.*' => ['nullable', 'numeric', 'min:0', 'max:1000'],
        ]);

        $lines = [];

        foreach ($data['qty'] as $productId => $qty) {
            $lines[] = ['product_id' => (int) $productId, 'qty' => (string) $qty];
        }

        // ⓘ নতুন গ্রাহক আর অর্ডার এক লেনদেনে — অর্ডার ফিরলে (মাল নেই, সীমা) গ্রাহকও থাকে না
        try {
            $order = $this->placeFor($shop, $data, $lines);
        } catch (ValidationException $e) {
            // ⛔ বাকির সীমার কথায় গ্রাহকের বকেয়া আর সীমা থাকে — অচেনা ব্রাউজারে তা দেখানো যায় না; শুধু কী করবেন
            if (array_key_exists('customer_id', $e->errors())) {
                throw ValidationException::withMessages(['pay_mode' => __('commerce::checkout.refuse.cod_not_allowed')]);
            }

            throw $e;
        }

        return redirect()->route('commerce.pay.show', $order->pay_token)->with('placed', true);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{product_id: int, qty: string}>  $lines
     */
    private function placeFor(Storefront $shop, array $data, array $lines): OnlineOrder
    {
        return DB::transaction(function () use ($shop, $data, $lines) {
            $buyer = $this->buyers->forPhone($shop, $data['name'], $data['phone']);

            return $this->orders->place($shop, [
                'customer_id' => (int) $buyer->id,
                'fulfilment' => $data['fulfilment'],
                'channel' => 'web',
                'ship_name' => $data['name'],
                'ship_phone' => $data['phone'],
                'ship_address' => $data['ship_address'] ?? null,
                'ship_area' => $data['ship_area'] ?? null,
                // ⓘ ওয়েবে দোকান থেকে নেওয়া মানে দোকানের নিজের শাখায়
                'pickup_branch_id' => $data['fulfilment'] === Fulfilment::PICKUP->value ? (int) $shop->branch_id : null,
                'note' => $data['note'] ?? null,
                'pay_mode' => $data['pay_mode'] ?? OnlineOrder::COD,
            ], $lines);
        });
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
            // ⓘ চালু গেটওয়ে — কেবল অর্ডার খোলা আর বাকি থাকলে
            'gateways' => $order->status->isOpen() && bccomp($due, '0', 4) > 0
                ? PaymentGateway::query()->where('is_active', true)->whereIn('gateway', OnlinePayments::DRIVERS)->orderBy('gateway')->pluck('gateway')->all()
                : [],
            // ⭐ D5ক — ফেরত চাওয়ার ঘর, কেবল সীমার ভিতরে; আগের অনুরোধ আর তাদের অবস্থা
            'returnRoom' => $this->returns->returnable($order) ? $this->returns->room($order) : [],
            'returnRows' => \App\Modules\Commerce\Models\OnlineReturn::query()->where('online_order_id', $order->id)->latest('id')->get(),
        ]);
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
            'qty' => ['required', 'array', 'max:200'],
            'qty.*' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);

        $this->returns->request($order, ReturnController::lines($data['qty']), $data['reason'], 'buyer');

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
    private function onSale(Storefront $shop): array
    {
        $ids = StorefrontProduct::query()->where('storefront_id', $shop->id)->where('published', true)->pluck('product_id');
        $products = Product::query()->whereIn('id', $ids)->where('is_active', true)->orderBy('name_en')->limit(500)->get();
        $shelf = $this->shelf->linesFor($shop, $products->all());
        $out = [];

        foreach ($products as $product) {
            $line = $shelf[$product->id] ?? null;

            if ($line === null || $line->price === null) {
                continue;
            }

            $buyable = in_array($line->state, [ShelfState::ON_SALE, ShelfState::LOW], true);

            if ($buyable || ($line->state === ShelfState::SOLD_OUT && $shop->show_sold_out)) {
                $out[] = ['product' => $product, 'price' => $line->price, 'state' => $line->state];
            }
        }

        return $out;
    }
}
