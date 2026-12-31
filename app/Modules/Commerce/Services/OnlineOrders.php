<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\Fulfilment;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Services\SalesOrderService;
use App\Modules\Sales\Support\SalesOrderStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * অনলাইন অর্ডার নেওয়া, তৈরি, হাতে দেওয়া, বাতিল — ডিজিটাল কমার্স D2 (18 Dec 2026)।
 *
 * ⛔ এক ইঞ্জিন: অর্ডারটা আসলে বিক্রয় আদেশ — [[SalesOrderService::create()]] (source = online), তারপর
 *    [[SalesOrderService::confirm()]] (মাল ধরা পড়ে; কোম্পানির নিয়মে সই লাগলে সই চায়)। বাতিলে [[SalesOrderService::cancel()]]
 *    ধরা মাল ছাড়ে। চালান, বিল আর খাতা বিক্রয়ের নিজের পথে — হিসাব চালু থাকলে খাতায় আগের মতোই বসে।
 * ⛔ দাম দোকানের দামের তালিকা থেকে, মজুদ দোকানের গুদাম থেকে ([[ShopShelf]]) — ফর্মে লেখা দাম মানা হয় না।
 */
final class OnlineOrders
{
    /** ⓘ এই অঙ্কের উপরে অর্ডার হলে ঝুঁকি বাড়ে */
    public const BIG_AMOUNT = '20000';

    /** ⓘ এর বেশি ঝুঁকি হলে তালিকায় লাল — অর্ডার আটকায় না, কর্মী ফোন করে মিলিয়ে নেন */
    public const RISKY_FROM = 50;

    public function __construct(
        private readonly ShopShelf $shelf,
        private readonly StockService $stock,
        private readonly SalesOrderService $orders,
        private readonly Webhooks $hooks,
        private readonly SettingsService $settings,
        private readonly TradeBuyers $trade,
    ) {}

    /**
     * @param  array{customer_id: int, fulfilment: string, channel?: string, ship_name?: ?string, ship_phone?: ?string,
     *               ship_address?: ?string, ship_area?: ?string, pickup_branch_id?: ?int, note?: ?string, pay_mode?: string,
     *               line_notes?: array<int, string>}  $data
     * @param  list<array{product_id: int, qty: string}>  $lines
     */
    public function place(Storefront $shop, array $data, array $lines): OnlineOrder
    {
        $fulfilment = Fulfilment::from($data['fulfilment']);
        $lines = $this->mergeLines($lines);

        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => __('commerce::order.refuse.no_lines')]);
        }

        if ($fulfilment->needsAddress() && (blank($data['ship_address'] ?? null) || blank($data['ship_phone'] ?? null))) {
            throw ValidationException::withMessages(['ship_address' => __('commerce::order.refuse.no_address')]);
        }

        if ($fulfilment->needsPickupBranch() && empty($data['pickup_branch_id'])) {
            throw ValidationException::withMessages(['pickup_branch_id' => __('commerce::order.refuse.no_pickup_branch')]);
        }

        // ⭐ D5গ — প্রাতিষ্ঠানিক ক্রেতা: পাইকারি দাম, বাকিতে অর্ডার, সর্বনিম্ন অর্ডার ([[TradeBuyers]])
        $trade = $this->trade->isTrade($shop, Customer::query()->find((int) $data['customer_id']));
        $payMode = (string) ($data['pay_mode'] ?? OnlineOrder::COD);

        if (! in_array($payMode, [OnlineOrder::PREPAID, OnlineOrder::COD, OnlineOrder::ON_ACCOUNT], true)) {
            $payMode = OnlineOrder::COD;
        }

        // ⛔ বাকিতে অর্ডার কেবল প্রাতিষ্ঠানিক ক্রেতার
        // ⭐ D6ঘ — Daraz/Shopify/Woo-র অর্ডার জোড়ার নিজের গ্রাহকে বাকিতে ([[Marketplaces::import()]]; কেবল কোড থেকে, ফর্ম থেকে এই চাবি আসে না)
        $viaLink = ($data['via_link'] ?? false) === true;

        if ($payMode === OnlineOrder::ON_ACCOUNT && ! $trade && ! $viaLink) {
            throw ValidationException::withMessages(['pay_mode' => __('commerce::checkout.refuse.account_not_allowed')]);
        }

        // ⭐ গ্যাপ ২১ — এই ক্রেতার ক্যাশ অন ডেলিভারি বন্ধ ([[CodBlocks]]); মার্কেটপ্লেসের আগে-নেওয়া অর্ডার ফেরানো যায় না, তাই জোড়া বাদ
        if ($payMode === OnlineOrder::COD && ! $viaLink && app(CodBlocks::class)->blocks((int) $data['customer_id'])) {
            throw ValidationException::withMessages(['pay_mode' => __('commerce::cod_block.refuse.blocked')]);
        }

        $products = Product::query()->whereIn('id', array_keys($lines))->get()->keyBy('id');
        $shelf = $this->shelf->linesFor($shop, $products->all(), null, $trade, (int) $data['customer_id']);
        $soLines = [];
        // ⭐ D5চ — ফ্ল্যাশ সেলের দামে যাওয়া সারি: অর্ডার বসার লেনদেনে একক গোনা ([[FlashSales::claim()]])
        $flashClaims = [];
        // ⭐ গ্যাপ ৬৫ — আগাম (প্রি/ব্যাক) অর্ডারের সারি আর কবে থেকে পাঠানো যাবে
        $advance = 0;
        $availableOn = null;

        foreach ($lines as $productId => $qty) {
            $product = $products->get($productId);
            $line = $shelf[$productId] ?? null;

            if ($product === null || $line === null || ! $line->state->canBeBought() || $line->price === null) {
                throw ValidationException::withMessages(['lines' => __('commerce::order.refuse.not_on_sale', ['product' => $product->name_en ?? '#'.$productId])]);
            }

            if (bccomp($qty, $line->sellable, 4) > 0) {
                throw ValidationException::withMessages(['lines' => __('commerce::order.refuse.short', ['product' => $product->name_en, 'qty' => $line->sellable])]);
            }

            // ⓘ E3 — কিট থেকে এলে লাইনের নোটে কিটের নাম
            // ⭐ ভ্যাটসহ দাম দেখানো দোকানে সারির ভ্যাট এমন, যাতে মোট হুবহু দেখানো দাম × পরিমাণ ([[ShopShelf::lineTax()]])
            $soLines[] = array_filter(['product_id' => $productId, 'ordered_qty' => $qty, 'rate' => $line->price, 'narration' => $data['line_notes'][$productId] ?? null,
                'tax' => ShopShelf::lineTax($line->shown, (string) $line->price, (string) $qty)], fn ($v) => $v !== null);

            if ($line->flash !== null) {
                $flashClaims[] = [(int) $line->flash->id, $qty];
            }

            if ($line->state->isAdvance()) {
                $advance++;
                $availableOn = $line->availableOn !== null && ($availableOn === null || $line->availableOn > $availableOn) ? $line->availableOn : $availableOn;
            }
        }

        // ⛔ গ্যাপ ৬৫ — আগাম আর তাকের মাল এক অর্ডারে নয়: আগামটা মজুদ ধরে না (বিক্রয়ের "প্রি-অর্ডার" উৎস), বাকিটা ধরে — আলাদা অর্ডার
        if ($advance > 0 && $advance < count($lines)) {
            throw ValidationException::withMessages(['lines' => __('commerce::advance.refuse.mixed')]);
        }

        $isAdvance = $advance > 0;

        // ⛔ D5গ — প্রাতিষ্ঠানিক ক্রেতার সর্বনিম্ন অর্ডার (পণ্যের দামে, ডেলিভারি চার্জ ছাড়া)
        $goods = '0';

        foreach ($soLines as $l) {
            $goods = bcadd($goods, bcadd(bcmul((string) $l['ordered_qty'], (string) $l['rate'], 4), (string) ($l['tax'] ?? '0'), 4), 4);
        }

        // ⭐ গ্যাপ ৭১ — পয়েন্ট খরচ: কেবল লগইন করা ক্রেতা (ফোনের কোডে ঢোকা = সম্মতি), কাউন্টারের একই নিয়মে (সীমা, ভাগ সারির ছাড়ে)
        [$points, $pointsWorth, $soLines] = app(OrderPoints::class)->spread($data, $soLines);

        if ($trade && bccomp((string) $shop->trade_min_order, '0', 4) > 0 && bccomp($goods, (string) $shop->trade_min_order, 4) < 0) {
            throw ValidationException::withMessages(['lines' => __('commerce::checkout.refuse.below_trade_min', ['min' => Money::format($shop->trade_min_order, 2)])]);
        }

        // ⭐ গ্যাপ ৩৪ — সাধারণ ক্রেতার সর্বনিম্ন অর্ডার, কেবল দোকানের চেকআউটে (কোড থেকে `checkout` = true; কর্মীর হাতের,
        //    নিয়মিত অর্ডারের পরের দফা আর মার্কেটপ্লেসের জোড়া অর্ডারে নয় — সেগুলো আগেই মেনে নেওয়া)
        $atCheckout = ($data['checkout'] ?? false) === true;

        if (! $trade && $atCheckout && bccomp((string) $shop->min_order, '0', 4) > 0 && bccomp($goods, (string) $shop->min_order, 4) < 0) {
            throw ValidationException::withMessages(['lines' => __('commerce::checkout.refuse.below_min', ['min' => Money::format($shop->min_order, 2)])]);
        }

        // ⭐ D7 — এলাকা কোনো খোলা হাবের হলে সেই হাবের গুদাম আগে; মাল না থাকলে আগের মতো অন্য গুদাম, তখন হাব নয়
        $hub = $fulfilment === Fulfilment::DELIVERY ? app(QuickCommerce::class)->hubFor($shop, $data['ship_area'] ?? null) : null;
        // ⛔ গ্যাপ ৬৫ — প্রি/ব্যাক-অর্ডার মজুদ পেরিয়ে যায় (মাল ধরে না, আসবে পরে): গুদাম বাছায় মজুদ দেখা নয় — আগে এখানেই আটকাত
        //    "কোনো গুদামে সব মাল নেই" (ef2d5df87-এ পরীক্ষা চলেনি; rt22b)
        $warehouse = $this->pickWarehouse($shop, $products->all(), $lines, $hub?->warehouse_id, needsStock: ! $isAdvance);
        $hub = $hub !== null && (int) $hub->warehouse_id === (int) $warehouse->id ? $hub : null;

        // ⭐ D4 — হোম ডেলিভারিতে এলাকার জোনের চার্জ; ⓘ বিলে প্রথম বিলে একবার ([[OnlineOrderFreight]]), বাকিতে যোগ ([[OnlinePayments::due()]])
        $zone = $fulfilment === Fulfilment::DELIVERY ? DeliveryZone::forArea($data['ship_area'] ?? null) : null;

        // ⭐ গ্যাপ ৩৭ — দোকান "কেবল জোনের এলাকায়" চাইলে জোন না মেলা এলাকায় চেকআউটের অর্ডার নয় (চার্জ 0-তে চুপচাপ নয়);
        //    ⓘ কর্মীর হাতের, মার্কেটপ্লেসের আর নিয়মিত অর্ডারের পরের দফায় নয় (রিভিউ, abos-64) — সেগুলো আগেই মেনে নেওয়া;
        //    নিয়ম কেবল নতুন কেনায়, তাই `checkout` চাবি (কোড থেকে, ফর্ম থেকে নয়)
        if ($fulfilment === Fulfilment::DELIVERY && $zone === null && (bool) $shop->zones_only && $atCheckout) {
            throw ValidationException::withMessages(['ship_area' => __('commerce::checkout.refuse.outside_zones')]);
        }

        // ⭐ ফ্রি ডেলিভারি — সই হওয়া দোকানের নিয়মে ([[FreeDelivery]]), কেবল দোকানের চেকআউটে আর হোম ডেলিভারিতে;
        //    পণ্যের দাম (ভ্যাটসহ, ছাড়ের আগে — অর্ডার বসার মুহূর্তে কোনো ছাড় বসে না) অন্তত নিয়মের অঙ্ক হলে জোনের চার্জ 0;
        //    ⓘ প্রতিটা অর্ডারে আলাদা সই নয় — নিয়মটাই সই হওয়া; অর্ডারে নিয়ম আর ছাড়া চার্জ লেখা থাকে, অডিটে ওঠে
        // ⭐ গ্যাপ ৫৬ — মালের অঙ্ক ধরে জোনের চার্জের ধাপ
        // ⭐ গ্যাপ ৬৬ — কার্টের ওজন (সব পণ্যের ওজন জানা থাকলে), ওজনের ধাপের জন্য
        $grams = 0;

        foreach ($lines as $productId => $qty) {
            $w = $products->get($productId)?->weight_grams;
            $grams = $w === null || $grams === null ? null : $grams + \App\Core\Support\Money::ceilWhole(bcmul((string) $w, (string) $qty, 4));
        }

        $charge = $zone !== null ? $zone->chargeFor($goods, $grams) : '0';
        $freeRule = $fulfilment === Fulfilment::DELIVERY && $atCheckout && bccomp($charge, '0', 4) > 0 ? app(FreeDelivery::class)->active($shop) : null;
        $freeRule = $freeRule !== null && bccomp($goods, (string) $freeRule->min_goods, 4) >= 0 ? $freeRule : null;
        $waived = $freeRule !== null ? $charge : '0';
        $charge = $freeRule !== null ? '0' : $charge;

        // ⭐ গ্যাপ ৪১ — ক্যাশ অন ডেলিভারির সর্বোচ্চ (পণ্য + ডেলিভারি চার্জ), কেবল দোকানের চেকআউটে; বেশি হলে আগাম টাকায়
        //    ⓘ রিভিউ — কেবল হোম ডেলিভারিতে (দোকান থেকে নেওয়ায় কুরিয়ারের ঝুঁকি নেই); অর্ডার বসার মুহূর্তে কোনো ছাড় বা কার্ড বসে না
        //    (কুপন বিলে, কার্ড পরে পেমেন্ট লিংকে), তাই এই মুহূর্তের বাকি = পণ্য + চার্জ
        if ($payMode === OnlineOrder::COD && $fulfilment === Fulfilment::DELIVERY && $atCheckout && bccomp((string) $shop->cod_max, '0', 4) > 0
            && bccomp(bcadd($goods, $charge, 4), (string) $shop->cod_max, 4) > 0) {
            throw ValidationException::withMessages(['pay_mode' => __('commerce::checkout.refuse.cod_over_max', ['max' => Money::format($shop->cod_max, 2)])]);
        }

        // ⭐ গ্যাপ ৬১ — এর বেশি COD-তে ফোনের কোড (লগইন করা ক্রেতার ফোন আগেই যাচাই); কোড পাঠানো ডাকার জায়গায়, লেনদেনের বাইরে
        if ($payMode === OnlineOrder::COD && $atCheckout && bccomp((string) $shop->cod_otp_over, '0', 4) > 0
            && bccomp(bcadd($goods, $charge, 4), (string) $shop->cod_otp_over, 4) >= 0 && ($data['cod_code_ok'] ?? false) !== true) {
            throw ValidationException::withMessages(['phone_code' => __('commerce::cod_check.needed', ['over' => Money::format($shop->cod_otp_over, 2)])]);
        }

        $online = DB::transaction(function () use ($shop, $data, $fulfilment, $soLines, $warehouse, $payMode, $zone, $flashClaims, $hub, $trade, $atCheckout, $lines, $charge, $freeRule, $waived, $isAdvance, $availableOn, $points, $pointsWorth) {
            // ⭐ গ্যাপ ৪৫ — ক্রেতাপিছু মোট সীমা, কেবল দোকানের চেকআউটে; লেনদেনের ভেতরে তালা দিয়ে ([[OrderLimits::perBuyer()]])
            if ($atCheckout) {
                app(OrderLimits::class)->perBuyer($shop, (int) $data['customer_id'], $lines);
                // ⭐ গ্যাপ ৫১ — দোকানে দিনে সর্বোচ্চ অর্ডার, একই লেনদেনে দোকানের সারির তালায়
                app(OrderLimits::class)->perDay($shop);
            }

            $order = $this->orders->create([
                'customer_id' => (int) $data['customer_id'],
                'branch_id' => $shop->branch_id,
                'warehouse_id' => $warehouse->id,
                // ⭐ গ্যাপ ৬৫ — আগাম অর্ডার বিক্রয়ের "প্রি-অর্ডার" উৎসে (POS-এর প্রি-অর্ডারের খাতায় ওঠে, মজুদ ধরে না)
                'source' => $isAdvance ? SalesOrderStatus::SOURCE_PREORDER : SalesOrderStatus::SOURCE_ONLINE,
                'narration' => __('commerce::order.narration', ['shop' => $shop->code]),
            ], $soLines);

            // ⓘ মাল ধরা পড়ে; কোম্পানিতে সইয়ের নিয়ম চালু থাকলে এটা সইয়ের জন্য জমা হয় — দুটোই বিক্রয়ের নিজের নিয়ম
            // ⓘ বাকির সীমা কোম্পানির বেছে নেওয়া নিয়মে ([[limitSkipped()]]) — আগাম টাকায় ডিফল্টে দেখা হয় না
            $order = $this->limitSkipped($payMode)
                ? SalesOrderService::paidAhead(fn () => $this->orders->confirm($order))
                : $this->orders->confirm($order);

            // ⭐ গ্যাপ ৭১ — পয়েন্ট খাতা থেকে কাটা, একই লেনদেনে (ব্যালান্স না কুলোলে পুরো অর্ডার ফেরে)
            app(OrderPoints::class)->spend((int) $data['customer_id'], $points, $pointsWorth, $order);

            // ⭐ গ্যাপ ৭০ — চেকআউটের কুপন, একই লেনদেনে: না খাটলে অর্ডারই ফেরে
            $couponCode = filled($data['coupon'] ?? null) ? mb_strtoupper(trim((string) $data['coupon'])) : null;
            $couponOff = $couponCode !== null ? app(OrderCoupons::class)->redeem($order, $couponCode, (int) $data['customer_id']) : '0';

            [$score, $reasons] = $this->risk($data, (string) $order->total, (int) $data['customer_id']);

            $online = OnlineOrder::query()->create([
                'company_id' => CompanyContext::id(),
                'storefront_id' => $shop->id,
                'sales_order_id' => $order->id,
                'customer_id' => (int) $data['customer_id'],
                'warehouse_id' => $warehouse->id,
                'hub_id' => $hub?->id,
                'promised_at' => $hub !== null ? now()->addMinutes($hub->promise_minutes) : null,
                'fulfilment' => $fulfilment,
                'channel' => in_array($data['channel'] ?? 'manual', ['web', 'marketplace'], true) ? $data['channel'] : 'manual',
                // ⭐ D6গ — কোথা থেকে এল (কেবল চেনা নাম) আর বিজ্ঞাপনের ক্লিকের চিহ্ন
                'source' => in_array($data['source'] ?? null, ['facebook', 'instagram', 'tiktok', 'google', 'other', 'daraz', 'shopify', 'woocommerce'], true) ? $data['source'] : null,
                'click_ids' => is_array($data['click_ids'] ?? null) && $data['click_ids'] !== []
                    ? array_map(fn ($v) => mb_substr((string) $v, 0, 250), array_intersect_key($data['click_ids'], ['fbc' => 1, 'ttclid' => 1])) : null,
                'status' => OnlineOrderStatus::PLACED,
                'ship_name' => $data['ship_name'] ?? null,
                'ship_phone' => isset($data['ship_phone']) ? $this->phone((string) $data['ship_phone']) : null,
                'ship_address' => $data['ship_address'] ?? null,
                'ship_area' => $data['ship_area'] ?? null,
                'zone_id' => $zone?->id,
                'delivery_charge' => $charge,
                'free_delivery_rule_id' => $freeRule?->id,
                'delivery_waived' => $waived,
                'coupon_code' => $couponCode,
                'coupon_discount' => $couponOff,
                'points_used' => $points,
                'points_discount' => $pointsWorth,
                'pickup_branch_id' => $fulfilment->needsPickupBranch() ? (int) $data['pickup_branch_id'] : null,
                'risk_score' => $score,
                'risk_reasons' => $reasons,
                'note' => $data['note'] ?? null,
                // ⓘ পেমেন্ট লিংকের গোপন অংশ — ক্রেতা এই ঠিকানায় অর্ডার আর বাকি অঙ্ক দেখেন ([[PayLinkController]])
                'pay_token' => Str::random(40),
                'payment_state' => 'unpaid',
                'pay_mode' => $payMode,
                'kits' => ($data['kits'] ?? []) === [] ? null : $data['kits'],
                // ⭐ E4 — ক্রেতার বাছা সময় ([[TimeSlots::take()]])
                'slot_date' => $data['slot_date'] ?? null,
                'slot_window' => $data['slot_window'] ?? null,
                // ⭐ গ্যাপ ৩৫ — আনুমানিক পৌঁছানোর দিন, এই মুহূর্তে একবার
                // ⓘ গ্যাপ ৬৫ — আগাম অর্ডারে পণ্যের আসার দিন (থাকলে) পৌঁছানোর দিনের আগে
                'expected_on' => $isAdvance && $availableOn !== null ? $availableOn
                    : ($fulfilment === Fulfilment::DELIVERY ? app(DeliveryPromise::class)->on($zone, $data['slot_date'] ?? null, $hub) : null),
                // ⭐ E7 — উপহার ([[GiftOptions]]); বার্তা আবার শুধু-লেখা করা (কোড থেকে আসা ডেটাও)
                'is_gift' => (bool) ($data['is_gift'] ?? false),
                'gift_message' => (bool) ($data['is_gift'] ?? false) ? GiftOptions::plain($data['gift_message'] ?? null) : null,
                'gift_wrap' => (bool) ($data['is_gift'] ?? false) && (bool) ($data['gift_wrap'] ?? false),
                'buyer_ref' => $trade && filled($data['buyer_ref'] ?? null) ? mb_substr((string) $data['buyer_ref'], 0, 60) : null,
                // ⭐ ক্রেতার BIN — চেকআউটে যাচাই করা, এখানে আবার ছাঁকা (কোড থেকে আসা ডেটাও) ([[BuyerBin]])
                'buyer_bin' => ($bin = BuyerBin::normalize(isset($data['buyer_bin']) ? (string) $data['buyer_bin'] : null)) !== null && BuyerBin::valid($bin) ? $bin : null,
                'created_by' => auth()->id(),
            ]);

            // ⭐ দোকানের রাখা দর — বিলে মান দাম এটাই, আদেশে কেউ হাতে বদলালে নয় ([[ShopAgreedRates]], CO 20 Dec 2026)
            $online->forceFill(['placed_rates' => ShopAgreedRates::snapshot($order)])->save();

            if ($freeRule !== null) {
                $online->auditAction('free_delivery', (string) __('commerce::free_delivery.line', ['code' => $freeRule->code()]).' — '.Money::format($waived, 2));
            }

            // ⛔ সেল শেষ বা একক ফুরোলে পুরো অর্ডার ফেরে — ক্রেতা পাতা আবার খুলে নতুন দাম দেখেন
            foreach ($flashClaims as [$flashLineId, $flashQty]) {
                app(FlashSales::class)->claim($flashLineId, (int) $data['customer_id'], (string) $flashQty, (int) $online->id);
            }

            return $online;
        });

        // ⓘ webhook-এ খবর — চিঠি পাঠানো লেনদেন শেষ হলে, সারি ফিরলে চিঠিও যায় না ([[Webhooks::tell()]])
        $this->hooks->tell($online, 'order.placed');

        return $online;
    }

    public function markReady(OnlineOrder $order): OnlineOrder
    {
        // ⭐ গ্যাপ ৩২ — দোকান থেকে নেওয়া আর দোকানের সুইচ চালু হলে নেওয়ার কোড, তৈরির মুহূর্তেই ([[PickupCodes]])
        $codes = app(PickupCodes::class);
        $code = $codes->issueFor($order);
        $ready = $this->move($order, OnlineOrderStatus::PLACED, OnlineOrderStatus::READY,
            ['ready_at' => now()] + ($code !== null ? ['pickup_code' => $code, 'pickup_code_misses' => 0] : []));

        if ($code !== null) {
            $codes->tell($ready);
        }

        return $ready;
    }

    /**
     * ⓘ হাতে দেওয়া — দোকান থেকে নিলে ক্রেতার হাতে, বাড়িতে পাঠালে কুরিয়ারের হাতে (কুরিয়ারের জোড়া D4-এ)।
     * ⛔ চালান আর বিল বিক্রয় আদেশ থেকে বিক্রয়ের পর্দায় — এখানে নতুন চালান বা বিল তৈরি হয় না।
     */
    public function handOver(OnlineOrder $order, ?string $pickupCode = null): OnlineOrder
    {
        $codes = app(PickupCodes::class);

        // ⛔ গ্যাপ ৩২ (রিভিউ) — কোড মেলানো আর ধাপ বদল এক লেনদেনে, এক তালায়: মাঝখানে কেউ কোড বদলাতে পারেন না।
        //    ⓘ ভুল হলে গোনা লেখা থাকে — লেনদেন ফল ফেরত দিয়ে শেষ হয়, তারপর ফেরানো হয়
        [$verdict, $moved] = DB::transaction(function () use ($order, $pickupCode, $codes): array {
            $fresh = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);
            $verdict = $codes->verifyLocked($fresh, $pickupCode);

            return $verdict === 'ok'
                ? ['ok', $this->moveLocked($fresh, OnlineOrderStatus::READY, OnlineOrderStatus::HANDED_OVER, ['handed_over_at' => now()])]
                : [$verdict, null];
        });

        if ($verdict === 'renewed') {
            $codes->tell($order->fresh() ?? $order);
        }

        if ($moved === null) {
            throw ValidationException::withMessages(['pickup_code' => __('commerce::pickup_code.refuse.'.$verdict)]);
        }

        return $moved;
    }

    /** ⭐ কুরিয়ারে পার্সেল বাতিল, মাল আমাদের কাছেই — আবার পাঠানোর জন্য "তৈরি" ([[Shipments::takeBack()]]) */
    public function backToReady(OnlineOrder $order): OnlineOrder
    {
        return $this->move($order, OnlineOrderStatus::HANDED_OVER, OnlineOrderStatus::READY, ['handed_over_at' => null]);
    }

    public function cancel(OnlineOrder $order, string $reason): OnlineOrder
    {
        return DB::transaction(function () use ($order, $reason) {
            $fresh = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! $fresh->status->isOpen()) {
                throw ValidationException::withMessages(['status' => __('commerce::order.refuse.not_open')]);
            }

            // ⓘ বিক্রয় আদেশ বাতিল — ধরা মাল ছাড়ে, নিজের নিয়মে (চালান হয়ে গেলে আটকায়)
            $this->orders->cancel($fresh->salesOrder()->firstOrFail(), $reason);
            // ⭐ গ্যাপ ৭০/৭১ — চেকআউটের কুপন আর খরচ করা পয়েন্ট ফেরত (অফারের ইঞ্জিনের নিজের উল্টানো, একই লেনদেনে)
            app(\App\Core\Contracts\SalesOffers::class)->reverseAll('sales_order', (int) $fresh->sales_order_id);

            $fresh->update(['status' => OnlineOrderStatus::CANCELLED, 'cancelled_at' => now(), 'cancel_reason' => $reason]);

            // ⭐ D5চ — ফ্ল্যাশ সেলের একক ফেরত
            app(FlashSales::class)->release((int) $fresh->id);

            $this->hooks->tell($fresh, 'order.cancelled');

            return $fresh;
        });
    }

    /**
     * ⓘ দোকানের গুদামগুলোর মধ্যে প্রথমটা যেখানে সব মাল একসাথে আছে — এক অর্ডার এক গুদাম (এক চালান)।
     *
     * @param  array<int, Product>  $products
     * @param  array<int, string>  $lines
     */
    public function pickWarehouse(Storefront $shop, array $products, array $lines, ?int $first = null, bool $needsStock = true): Warehouse
    {
        $ids = $shop->warehouses()->orderBy('id')->pluck('warehouse_id')->all();
        // ⭐ D7 — হাবের গুদাম আগে (দোকানের গুদামের তালিকায় থাকলে তবেই)
        $warehouses = Warehouse::query()->whereIn('id', $ids)->orderBy('id')->get()
            ->sortBy(fn (Warehouse $w) => $first !== null && (int) $w->id === $first ? 0 : 1, SORT_REGULAR)->values();

        // ⓘ আগাম অর্ডার — একই ক্রমে প্রথম গুদাম (হাব আগে), মজুদ দেখা ছাড়া
        if (! $needsStock && $warehouses->isNotEmpty()) {
            return $warehouses->first();
        }

        foreach ($warehouses as $warehouse) {
            $fits = true;

            foreach ($lines as $productId => $qty) {
                if (bccomp($this->stock->availableQty($products[$productId], $warehouse), $qty, 4) < 0) {
                    $fits = false;
                    break;
                }
            }

            if ($fits) {
                return $warehouse;
            }
        }

        throw ValidationException::withMessages(['lines' => __('commerce::order.refuse.no_single_warehouse')]);
    }

    /**
     * ⓘ পুরনো অর্ডারে (D2-২-এর আগের) লিংক ছিল না — চাইলে এখন বানানো হয়; থাকলে সেটাই ফেরে।
     */
    public function payLink(OnlineOrder $order): string
    {
        if (blank($order->pay_token)) {
            $order->forceFill(['pay_token' => Str::random(40)])->save();
        }

        return route('commerce.pay.show', $order->pay_token);
    }

    /** ⓘ কোম্পানির বেছে নেওয়া নিয়ম */
    public const CREDIT_RULES = ['prepaid_free', 'always', 'never'];

    /**
     * ⭐ অনলাইন অর্ডারে বাকির সীমা (মালিক চূড়ান্ত করেছেন ক, 17 Dec 2026, CO মারফত):
     *    ক prepaid_free (ডিফল্ট) — আগাম টাকায় দেখা হয় না, ক্যাশ অন ডেলিভারিতে হয়; খ always — দুটোতেই হয়;
     *    গ never — কোনোটাতেই হয় না। ⓘ কোম্পানির নিজের সীমার সুইচ বন্ধ থাকলে এমনিতেই দেখা হয় না।
     */
    private function limitSkipped(string $payMode): bool
    {
        // ⛔ D5গ — বাকিতে অর্ডার মানেই বাকি: সীমা সবসময় দেখা হয়, কোম্পানির নিয়ম যা-ই হোক
        if ($payMode === OnlineOrder::ON_ACCOUNT) {
            return false;
        }

        $rule = (string) $this->settings->get('commerce.online_credit_rule', 'prepaid_free');

        return match ($rule) {
            'always' => false,
            'never' => true,
            default => $payMode === OnlineOrder::PREPAID,
        };
    }

    /** @param array<string, mixed> $extra */
    private function move(OnlineOrder $order, OnlineOrderStatus $from, OnlineOrderStatus $to, array $extra): OnlineOrder
    {
        return DB::transaction(fn () => $this->moveLocked(OnlineOrder::query()->lockForUpdate()->findOrFail($order->id), $from, $to, $extra));
    }

    /**
     * ⓘ সারির তালা ধরা অবস্থায় ধাপ বদল — [[move()]] আর [[handOver()]] দুজনেরই।
     *
     * @param  array<string, mixed>  $extra
     */
    private function moveLocked(OnlineOrder $fresh, OnlineOrderStatus $from, OnlineOrderStatus $to, array $extra): OnlineOrder
    {
        if ($fresh->status !== $from) {
            throw ValidationException::withMessages(['status' => __('commerce::order.refuse.wrong_step')]);
        }

        // ⛔ গ্যাপ ২৯ — আটকানো অর্ডার তৈরি বা হাতে দেওয়া হয় না, আগে ছাড়তে হয় ([[OrderHolds]])
        if ($fresh->held_at !== null) {
            throw ValidationException::withMessages(['status' => __('commerce::order_hold.refuse.held', ['reason' => (string) $fresh->hold_reason])]);
        }

        // ⛔ আগাম টাকার অর্ডার টাকা না এলে তৈরি বা হাতে দেওয়া হয় না — সীমা না দেখার শর্ত এটাই ([[SalesOrderService::paidAhead()]])
        if ($fresh->pay_mode === OnlineOrder::PREPAID && $fresh->payment_state !== 'paid') {
            throw ValidationException::withMessages(['status' => __('commerce::order.refuse.not_paid_yet')]);
        }

        $fresh->update(['status' => $to] + $extra);

        $this->hooks->tell($fresh, 'order.'.$to->value);

        return $fresh;
    }

    /**
     * ⓘ একই পণ্য দুই সারিতে লিখলে এক সারি; শূন্য বা ফাঁকা সারি বাদ।
     *
     * @param  list<array{product_id?: mixed, qty?: mixed}>  $lines
     * @return array<int, string>
     */
    private function mergeLines(array $lines): array
    {
        $out = [];

        foreach ($lines as $line) {
            $id = (int) ($line['product_id'] ?? 0);
            $qty = trim((string) ($line['qty'] ?? ''));

            if ($id <= 0 || $qty === '' || ! is_numeric($qty) || bccomp($qty, '0', 4) <= 0) {
                continue;
            }

            $out[$id] = bcadd($out[$id] ?? '0', $qty, 4);
        }

        return $out;
    }

    /**
     * ⓘ ঝুঁকি 0–100: প্রথম অর্ডার, একই ফোনে আজ অনেক অর্ডার, বড় অঙ্ক, বাড়িতে পাঠাতে এলাকা নেই।
     *
     * @param  array<string, mixed>  $data
     * @return array{0: int, 1: list<string>}
     */
    private function risk(array $data, string $total, int $customerId, ?int $exceptId = null): array
    {
        $reasons = [];

        if (! OnlineOrder::query()->where('customer_id', $customerId)->when($exceptId, fn ($q, int $id) => $q->whereKeyNot($id))->exists()) {
            $reasons[] = 'first_order';
        }

        $phone = isset($data['ship_phone']) ? $this->phone((string) $data['ship_phone']) : '';

        if ($phone !== '' && OnlineOrder::query()->where('ship_phone', $phone)->when($exceptId, fn ($q, int $id) => $q->whereKeyNot($id))->where('created_at', '>=', now()->startOfDay())->count() >= 2) {
            $reasons[] = 'many_today';
        }

        if (bccomp($total, self::BIG_AMOUNT, 4) >= 0) {
            $reasons[] = 'big_amount';
        }

        if (($data['fulfilment'] ?? null) === Fulfilment::DELIVERY->value && blank($data['ship_area'] ?? null)) {
            $reasons[] = 'no_area';
        }

        $weights = ['first_order' => 20, 'many_today' => 40, 'big_amount' => 30, 'no_area' => 10];
        $score = min(100, array_sum(array_map(fn (string $r) => $weights[$r], $reasons)));

        return [$score, $reasons];
    }

    /**
     * ⭐ রিভিউ (abos-64, গ্যাপ ৪৬) — ঠিকানা/ফোন বদলের পরে ঝুঁকি আবার গোনা, অর্ডার রাখার সময়ের একই নিয়মে (অর্ডারটা নিজেকে বাদ দিয়ে)।
     * ⓘ ডাকতে হবে অর্ডারের সারির তালার ভেতরে; কেবল দুটো ঘর লেখে।
     */
    public function rescore(OnlineOrder $order): void
    {
        [$score, $reasons] = $this->risk([
            'ship_phone' => $order->ship_phone,
            'ship_area' => $order->ship_area,
            'fulfilment' => $order->fulfilment instanceof Fulfilment ? $order->fulfilment->value : $order->fulfilment,
        ], (string) (\App\Modules\Sales\Models\SalesOrder::acrossBranches()->whereKey($order->sales_order_id)->value('total') ?? '0'), (int) $order->customer_id, (int) $order->id);

        $order->forceFill(['risk_score' => $score, 'risk_reasons' => $reasons])->save();
    }

    private function phone(string $raw): string
    {
        return substr((string) preg_replace('/\D+/', '', $raw), 0, 20);
    }
}
