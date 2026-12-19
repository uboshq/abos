<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\SalesOffers;
use App\Core\Support\Money;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesInvoiceLine;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ কাউন্টারের বিলের সারিতে অফার — নমুনার "অফারে" চিপ (মালিকের ok করা নমুনা, ৮ ডিসেম্বর ২০২৬)।
 *
 * ── কীভাবে ─────────────────────────────────────────────────────────────
 * কাউন্টারের বিলে চালান থাকে না (মাল বিল থেকেই বেরোয়), তাই অফার বসে **বিলের সারিতে**, চালানের সারিতে নয়
 * ([[ChallanOffers]] অফিসের পথ)। দুই ধাপ, একই লেনদেনে:
 *   1. `quote()` — সারি বসার আগে ইঞ্জিনকে জিজ্ঞেস: অফারটা এই সারিতে খাটে কি না, টাকার ছাড় কি না, আর কত।
 *      অঙ্কটা সারির ছাড়ে যোগ হয়ে মোট গোনা হয় ([[SalesInvoiceService::replaceLines()]])।
 *   2. `seat()` — সারি বসার পরে ইঞ্জিনেই বসানো ([[SalesOffers::apply()]]: ছাদে তালা, দুইবার নয়)।
 *      ⛔ বসানোর অঙ্ক দামের অঙ্কের সাথে না মিললে পুরোটা থামে — বিলে এক ছাড়, অফারের খাতায় আরেক, কখনো নয়।
 *
 * ⓘ নিয়ম ইঞ্জিনের, এখানে কোনো নতুন নিয়ম নেই ([[PromotionSalesOffers]])। ⓘ স্পেক §১০: সিস্টেম নিজে বসায় না —
 *   ক্যাশিয়ার চিপ চাপলে তবেই সারি `offers` পাঠায়।
 * ⓘ অফারের ছাড় `promotion_discount`-এ আলাদা থাকে — হাতের ছাড়ের সীমায় গোনা হয় না ([[DiscountCap]])। ⛔ তবু প্রতিটা বিলে
 *   মালিকের সই চায় — মালিক, ৫ অক্টোবর ২০২৬: "অফার-ছাড়ে সই মালিক দেবেন" ([[SalesInvoiceService::discountAwaitingSignature()]])।
 */
final class CounterOffers
{
    public function __construct(private readonly SalesOffers $offers) {}

    /**
     * সারির অফারগুলোর দাম — সারি বসার আগে।
     *
     * @param  array<string, mixed>  $line  পর্দার সারি — `offers` (আইডি), `coupon` (F7 কোড), `points_share` (পয়েন্ট খরচের এই সারির ভাগ, [[spreadPoints()]])
     * @return array{worth: string, offers: list<array{id: int, worth: string}>, coupon: array{code: string, worth: string}|null, context: array<string, mixed>}
     */
    public function quote(SalesInvoice $invoice, Product $product, string $qty, string $rate, array $line, bool $fromChallan): array
    {
        $ids = $this->ids($line['offers'] ?? []);
        $code = is_string($line['coupon'] ?? null) ? trim($line['coupon']) : '';
        // ⓘ ভাগটা ভেতর থেকেই আসে ([[PosService]]) — পর্দার ফর্মে এই ঘর নেই, যাচাইও ছাঁকে
        $points = is_string($line['points_share'] ?? null) && is_numeric($line['points_share']) ? $line['points_share'] : '0';
        // ⭐ বান্ডলের এই সারির ভাগ — [[withBundleShares()]]; বসে বিল-স্তরে ([[seatBundles()]]), এখানে কেবল সারির ছাড়ে যোগ
        $bundle = is_string($line['bundle_share'] ?? null) && is_numeric($line['bundle_share']) ? $line['bundle_share'] : '0';

        // ⓘ অফিসের বিল আর অফার ছাড়া সারি — কিছুই জিজ্ঞেস হয় না (প্রতি সারিতে গ্রাহক পড়া হত)
        if ($ids === [] && $code === '' && bccomp($points, '0', 4) <= 0 && bccomp($bundle, '0', 4) <= 0) {
            return ['worth' => '0', 'offers' => [], 'coupon' => null, 'context' => []];
        }

        $context = $this->contextOf($invoice, $product, $qty, $rate);

        // ⛔ চালানের সারির অফার চালানেই বসে ([[ChallanOfferShare]]) — একই মালে দুই জায়গার ছাড় নয়
        if ($fromChallan) {
            throw ValidationException::withMessages(['lines' => __('sales::offers.challan_line_has_its_own')]);
        }

        // ⛔ দরজাতেও সুইচ — প্রচার বন্ধ থাকলে পর্দার পাঠানো আইডি কিছুই বসায় না
        if (! $this->offers->enabled()) {
            throw ValidationException::withMessages(['lines' => __('core.offers_off')]);
        }

        $eligible = collect($this->offers->suggest($context)['eligible'])->keyBy('id');
        $worth = '0';
        $quoted = [];

        foreach ($ids as $id) {
            $row = $eligible->get($id);

            if ($row === null || ! $row['billable']) {
                throw ValidationException::withMessages(['lines' => __('sales::offers.not_on_this_line', ['product' => $product->name()])]);
            }

            $worth = bcadd($worth, (string) $row['worth'], 4);
            $quoted[] = ['id' => $id, 'worth' => (string) $row['worth']];
        }

        // ⓘ পয়েন্টের ভাগ কেবল টাকা — খাটা-না-খাটার প্রশ্ন নেই, খরচটা বিলে একবার ([[PosService]] → [[SalesOffers::redeemPoints()]])
        $worth = bcadd($worth, bccomp($points, '0', 4) > 0 ? $points : '0', 4);
        $worth = bcadd($worth, bccomp($bundle, '0', 4) > 0 ? $bundle : '0', 4);

        $couponQuote = null;

        if ($code !== '') {
            $couponQuote = ['code' => $code, 'worth' => $this->couponWorth($code, $context, $product)];
            $worth = bcadd($worth, $couponQuote['worth'], 4);
        }

        /*
         * ⛔ ছাড় সারির দামের বেশি নয় — দুই অফার একসাথে সারিটাকে শূন্যের নিচে নামাত, আর বিলের মোট কমত
         * অন্য সারির টাকা থেকে।
         */
        if (bccomp($worth, $context['value'], 4) > 0) {
            throw ValidationException::withMessages(['lines' => __('sales::offers.more_than_the_line', ['product' => $product->name()])]);
        }

        return ['worth' => $worth, 'offers' => $quoted, 'coupon' => $couponQuote, 'context' => $context];
    }

    /**
     * ⭐ F7 — কুপনটা কোন সারিতে কত (পর্দা বেশি ছাড়ের সারিটা বাছে)। ⓘ কেবল দেখানো; খাটে বিল পাকা হওয়ার সময় ([[seat()]])।
     *
     * @param  list<array{product_id: int, qty: string, rate: string}>  $lines
     * @return array{name: string, lines: list<string>}|null কোড না পেলে null; সারির ক্রমে ছাড় ("0" = এই সারিতে খাটে না)
     */
    public function couponForScreen(string $code, ?Customer $customer, ?int $branchId, ?int $warehouseId, array $lines): ?array
    {
        $offer = $this->offers->enabled() ? $this->offers->couponOffer($code) : null;

        if ($offer === null) {
            return null;
        }

        $products = Product::query()->whereKey(array_column($lines, 'product_id'))->get()->keyBy('id');
        $worths = [];

        foreach ($lines as $line) {
            $product = $products->get($line['product_id']);
            $row = $product === null ? null : $this->couponRow($offer['id'], $this->context($customer, $branchId, $warehouseId, $product, $line['qty'], $line['rate']));
            $worths[] = $row === null ? '0' : (string) $row['worth'];
        }

        return ['name' => $offer['name'], 'lines' => $worths];
    }

    /** কুপনের অফার এই সারিতে খাটলে তার টাকার ছাড় — নাহলে থামা */
    private function couponWorth(string $code, array $context, Product $product): string
    {
        if (! $this->offers->enabled()) {
            throw ValidationException::withMessages(['coupon' => __('core.offers_off')]);
        }

        $offer = $this->offers->couponOffer($code);
        $row = $offer === null ? null : $this->couponRow($offer['id'], $context);

        if ($row === null) {
            throw ValidationException::withMessages(['coupon' => __('sales::offers.coupon_not_here', ['code' => $code, 'product' => $product->name()])]);
        }

        return (string) $row['worth'];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    private function couponRow(int $offerId, array $context): ?array
    {
        // ⓘ কোডটা সারির সাথে গেলে তবেই ইঞ্জিন কুপনের অফার দেখে ([[CouponDesk::redeem()]] একই ঘর)
        $context['coupon_promotion_ids'] = [$offerId];

        return collect($this->offers->suggest($context)['eligible'])
            ->first(fn (array $row) => (int) $row['id'] === $offerId && $row['billable']);
    }

    /**
     * সারি বসার পরে অফারগুলো ইঞ্জিনে বসানো — দামের সাথে মিলিয়ে।
     *
     * @param  array{worth: string, offers: list<array{id: int, worth: string}>, coupon: array{code: string, worth: string}|null, context: array<string, mixed>}  $quote
     */
    public function seat(SalesInvoice $invoice, SalesInvoiceLine $line, array $quote): void
    {
        foreach ($quote['offers'] as $offer) {
            $seated = $this->offers->apply($offer['id'], $quote['context'], SalesInvoice::drillSourceType(), (int) $invoice->id, (int) $line->id);

            if (bccomp($seated, $offer['worth'], 4) !== 0) {
                throw ValidationException::withMessages(['lines' => __('sales::offers.changed_while_billing')]);
            }
        }

        // ⭐ কুপন — ব্যবহার লেখা, সীমা আর "একই বিলে দুইবার নয়" সব কুপনের ডেস্কে; অঙ্ক দামের সাথে মেলে তো?
        if (($quote['coupon'] ?? null) !== null) {
            $seated = $this->offers->redeemCoupon($quote['coupon']['code'], $quote['context'], SalesInvoice::drillSourceType(), (int) $invoice->id, (int) $line->id);

            if (bccomp($seated, $quote['coupon']['worth'], 4) !== 0) {
                throw ValidationException::withMessages(['coupon' => __('sales::offers.changed_while_billing')]);
            }
        }
    }

    /**
     * ইঞ্জিনের সারি-প্রসঙ্গ — চালানের [[ChallanOffers::contextOf()]]-এর একই ঘর, বিলের মাথা থেকে।
     *
     * @return array<string, mixed>
     */
    public function contextOf(SalesInvoice $invoice, Product $product, string $qty, string $rate): array
    {
        return $this->context(
            $invoice->customer,
            $invoice->branch_id !== null ? (int) $invoice->branch_id : null,
            $invoice->warehouse_id !== null ? (int) $invoice->warehouse_id : null,
            $product, $qty, $rate,
        );
    }

    /**
     * ⭐ পর্দার "অফারে" চিপ — কার্টের প্রতিটা সারিতে কোন টাকার ছাড় খাটে আর কত (কেবল দেখানো; বসে বিল পাকা হওয়ার সময়)।
     *
     * @param  list<array{product_id: int, qty: string, rate: string}>  $lines
     * @return list<list<array{id: int, name: string, worth: string}>> সারির ক্রমে
     */
    public function forScreen(?Customer $customer, ?int $branchId, ?int $warehouseId, array $lines): array
    {
        if (! $this->offers->enabled()) {
            return array_map(fn () => [], $lines);
        }

        $products = Product::query()->whereKey(array_column($lines, 'product_id'))->get()->keyBy('id');
        $found = [];

        foreach ($lines as $line) {
            $product = $products->get($line['product_id']);

            $found[] = $product === null ? [] : collect($this->offers->suggest($this->context($customer, $branchId, $warehouseId, $product, $line['qty'], $line['rate']))['eligible'])
                ->where('billable', true)
                ->map(fn (array $row) => ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'worth' => (string) $row['worth']])
                ->values()->all();
        }

        return $found;
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * ⭐ ইঞ্জিনের সারি-প্রসঙ্গ, বিলের বাইরে থেকে — যেমন বিউটির বিল রাখার আগে কুপনের অঙ্ক জানতে
     *   ([[\App\Modules\Beauty\Services\BeautyCheckout]]; পরিকল্পনা ৪৫)। [[context()]]-এর একই ঘর।
     *
     * @return array<string, mixed>
     */
    public function contextFor(?Customer $customer, ?int $branchId, ?int $warehouseId, Product $product, string $qty, string $rate): array
    {
        return $this->context($customer, $branchId, $warehouseId, $product, $qty, $rate);
    }

    private function context(?Customer $customer, ?int $branchId, ?int $warehouseId, Product $product, string $qty, string $rate): array
    {
        return [
            'customer_id' => $customer !== null ? (int) $customer->id : null,
            'party_type_id' => $customer?->party_type_id !== null ? (int) $customer->party_type_id : null,
            'location_id' => $customer?->location_id !== null ? (int) $customer->location_id : null,
            'branch_id' => $branchId,
            'warehouse_id' => $warehouseId,
            'product_id' => (int) $product->id,
            'category_id' => $product->category_id !== null ? (int) $product->category_id : null,
            'brand_id' => $product->brand_id !== null ? (int) $product->brand_id : null,
            'qty' => $qty,
            'value' => bcmul($qty, $rate, 4),
            // ⭐ ক্রেতা-দরজা — জন্মদিন আর রেফার হয়ে আসা ক্রেতার প্রথম বিল ([[Promotion::gatesFit()]])
            'birth_date' => $customer?->birth_date?->toDateString(),
            'first_referred' => $this->firstReferred($customer),
        ];
    }

    /**
     * ⭐ পর্দার পয়েন্টের ঘর — ক্রেতার ব্যালান্স (টাকায়) আর এই কার্টে কত জমবে; খুচরা ক্রেতার কিছুই নয়।
     *
     * @param  list<array{product_id: int, qty: string, rate: string}>  $lines
     * @return array{points: string, worth: string, earn: string}|null
     */
    public function pointsForScreen(?Customer $customer, ?int $branchId, ?int $warehouseId, array $lines): ?array
    {
        if ($customer === null || ! $this->offers->enabled()
            || (int) $customer->id === (int) app(\App\Core\Services\SettingsService::class)->get('sales.walkin_customer_id', 0)) {
            return null;
        }

        $products = Product::query()->whereKey(array_column($lines, 'product_id'))->get()->keyBy('id');
        $earn = '0';

        foreach ($lines as $line) {
            $product = $products->get($line['product_id']);

            if ($product !== null) {
                $earn = bcadd($earn, $this->offers->pointsToEarn($this->context($customer, $branchId, $warehouseId, $product, $line['qty'], $line['rate'])), 4);
            }
        }

        // ⭐ বিলের নিজের পয়েন্ট (সেটিংয়ের হার) — হাতের ছাড় সীমা ছাড়ালে শূন্য, পর্দায় লাল (মালিক, ১৫ ডিসেম্বর ২০২৬)
        [$net, $gross, $extra] = $this->billFigures(array_map(fn (array $l): array => [
            'qty' => $l['qty'], 'rate' => $l['rate'], 'discount' => $l['discount'] ?? '0', 'promotion_discount' => '0',
        ], $lines), '0');
        $bill = $this->offers->billPointsToEarn($net, $gross, $extra, (int) $customer->id);

        return [...$this->offers->pointsOf((int) $customer->id), 'earn' => bcadd($earn, $bill['points'], 4), 'over_cap' => $bill['over_cap']];
    }

    /**
     * ⭐ বিলের প্রতিটা সারিতে খাটা পয়েন্টের অফার বসানো — পয়েন্ট জমে ক্রেতার খাতায় (খুচরা ক্রেতার নয়)।
     * ⓘ বিল বাতিলে বা মোছায় ফেরে ([[SalesOffers::reverseAll()]] → পয়েন্টও)। প্রচার বন্ধ থাকলে কিছুই নয়।
     */
    public function earnOn(SalesInvoice $invoice): void
    {
        if (! $this->offers->enabled() || (int) $invoice->customer_id <= 0
            || (int) $invoice->customer_id === (int) app(\App\Core\Services\SettingsService::class)->get('sales.walkin_customer_id', 0)) {
            return;
        }

        $cashback = '0';
        $contexts = [];

        foreach ($invoice->lines()->with('product')->get() as $line) {
            if ($line->product === null) {
                continue;
            }

            $context = $this->contextOf($invoice, $line->product, (string) $line->qty, (string) $line->rate);
            $contexts[] = $context;
            $this->offers->earnPoints($context, SalesInvoice::drillSourceType(), (int) $invoice->id, (int) $line->id);
            // ⭐ ক্যাশব্যাক — সইয়ের পথে চালু অফার; টাকাটা নিচে একটা কার্ডে (Retail, ১৮ ডিসেম্বর ২০২৬)
            $cashback = bcadd($cashback, $this->offers->earnCashback($context, SalesInvoice::drillSourceType(), (int) $invoice->id, (int) $line->id), 4);
        }

        if (bccomp($cashback, '0', 4) > 0 && $invoice->customer !== null) {
            app(\App\Core\Contracts\CounterGiftCards::class)->cashback($invoice->customer, $cashback, $invoice);
        }

        // ⭐ স্ট্যাম্প কার্ড আর রেফারেলের পুরস্কার (Retail-এর লয়্যালটি, ১৮ ডিসেম্বর ২০২৬; [[CustomerGates]])
        $this->offers->earnStamps($contexts, (int) $invoice->customer_id, SalesInvoice::drillSourceType(), (int) $invoice->id);
        $referrer = $invoice->customer?->referred_by_id !== null ? Customer::query()->find((int) $invoice->customer->referred_by_id) : null;
        if ($referrer !== null) {
            foreach ($this->offers->referralRewards(SalesInvoice::drillSourceType(), (int) $invoice->id) as $reward) {
                app(\App\Core\Contracts\CounterGiftCards::class)->cashback($referrer, $reward['amount'], $invoice, 'referral');
            }
        }

        /*
         * ⭐ বিলের নিজের পয়েন্ট — ভ্যাট বাদে, সব ছাড় আর পয়েন্টে কাটা অংশের পরে যা দিলেন তার উপর; হাতের এক্সট্রা ছাড়
         * সেটিংয়ের %-এর বেশি হলে শূন্য (মালিক, ১৫ ডিসেম্বর ২০২৬)। ⓘ সেটিং বন্ধ থাকলে কিছুই নয়।
         */
        /*
         * ⛔ গিফট-কার্ডের সারি আর "পয়েন্ট নেই" ক্যাটাগরির সারি বাদ — কার্ড টাকার বদলে টাকা (বিক্রি নয়), আর মালিক যে ক্যাটাগরি
         * বাদ রাখেন (রিওয়ার্ড পয়েন্ট, CO ২০ ডিসেম্বর ২০২৬)। ⓘ মাথার ছাড় বাকি সারির দামের ভাগে।
         */
        $cards = app(\App\Core\Contracts\CounterGiftCards::class);
        $excluded = $this->offers->pointsExcludedCategories();
        $all = $invoice->lines()->with('product:id,category_id')->get(['id', 'product_id', 'qty', 'rate', 'discount', 'promotion_discount']);
        $kept = $all->reject(fn ($l): bool => $cards->isCardProduct((int) $l->product_id)
            || ($l->product !== null && $l->product->category_id !== null && in_array((int) $l->product->category_id, $excluded, true)));
        $billDiscount = (string) ($invoice->bill_discount ?? '0');
        if ($kept->count() !== $all->count()) {
            $grossOf = fn ($rows): string => $rows->reduce(fn (string $c, $l): string => bcadd($c, bcmul(Money::of((string) $l->qty), Money::of((string) $l->rate), 4), 4), '0');
            $allGross = $grossOf($all);
            $billDiscount = bccomp($allGross, '0', 4) > 0 ? bcdiv(bcmul(Money::of($billDiscount), $grossOf($kept), 4), $allGross, 4) : '0';
        }
        [$net, $gross, $extra] = $this->billFigures(
            $kept->map(fn ($l): array => [
                'qty' => (string) $l->qty, 'rate' => (string) $l->rate,
                'discount' => (string) ($l->discount ?? '0'), 'promotion_discount' => (string) ($l->promotion_discount ?? '0'),
            ])->values()->all(),
            $billDiscount,
        );

        $this->offers->earnBillPoints((int) $invoice->customer_id, $net, $gross, $extra, SalesInvoice::drillSourceType(), (int) $invoice->id);
    }

    /**
     * ⓘ বিলের তিন অঙ্ক — যা দিলেন (ভ্যাট বাদে), ছাড়ের আগের দাম, আর হাতের এক্সট্রা ছাড় ([[DiscountCap]]-এর একই মাপ:
     * সারির `discount` − অফারের `promotion_discount`, যোগ মাথার ছাড়)।
     *
     * @param  list<array{qty: string, rate: string, discount: string, promotion_discount: string}>  $lines
     * @return array{0: string, 1: string, 2: string}
     */
    private function billFigures(array $lines, string $billDiscount): array
    {
        $gross = '0';
        $discount = '0';
        $extra = '0';

        foreach ($lines as $l) {
            $gross = bcadd($gross, bcmul(Money::of($l['qty']), Money::of($l['rate']), 4), 4);
            $discount = bcadd($discount, Money::of($l['discount']), 4);
            $extra = bcadd($extra, bcsub(Money::of($l['discount']), Money::of($l['promotion_discount']), 4), 4);
        }

        $billDiscount = Money::of($billDiscount);
        $net = bcsub(bcsub($gross, $discount, 4), $billDiscount, 4);

        return [bccomp($net, '0', 4) > 0 ? $net : '0', $gross, bcadd($extra, $billDiscount, 4)];
    }

    /**
     * ⭐ পয়েন্ট খরচের টাকা সারিগুলোতে ভাগ — সারির দামের (হাতের ছাড় বাদে) অনুপাতে; বাকি ভগ্নাংশ পেছন থেকে, তাই যোগফল ঠিক
     * ([[BillPromotionEngine::spreadOver()]]-এর একই নিয়ম — Sales প্রচার মডিউল চেনে না, তাই এখানে)।
     *
     * ⓘ ভাগটা সারির `promotion_discount`-এ যায় (হাতের ছাড়ের সীমার বাইরে, [[DiscountCap]]); অফারের ছাড়ের মতোই মালিকের সই চায়।
     * ⛔ মোট সারিগুলোর দামের বেশি হলে থামা — বিলের মোট শূন্যের নিচে নয়।
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>> একই সারি, `points_share` সহ
     */
    public function spreadPoints(string $worth, array $lines): array
    {
        // ⛔ গিফট-কার্ড সারিতে পয়েন্টের ভাগ নয় — কার্ডের মূল্য পুরো টাকাই (CO/মালিক, ২০ ডিসেম্বর ২০২৬; [[CounterGiftCards]])
        $cards = app(\App\Core\Contracts\CounterGiftCards::class);
        $weights = array_map(function (array $l) use ($cards): string {
            if ($cards->isCardProduct((int) ($l['product_id'] ?? $l['id'] ?? 0))) {
                return '0';
            }
            $value = bcsub(bcmul(Money::of($l['qty'] ?? '0'), Money::of($l['rate'] ?? '0'), 4), Money::of($l['discount'] ?? '0'), 4);

            return bccomp($value, '0', 4) > 0 ? $value : '0';
        }, $lines);

        $total = array_reduce($weights, fn (string $c, string $w) => bcadd($c, $w, 4), '0');

        if (bccomp($worth, $total, 4) > 0 || bccomp($total, '0', 4) <= 0) {
            throw ValidationException::withMessages(['points' => __('sales::offers.points_over_bill')]);
        }

        /*
         * ⓘ প্রথমে অনুপাতে, নিচের দিকে কাটা; বাকি ভগ্নাংশ পেছন থেকে বসে, প্রতিটা সারি তার দাম পর্যন্ত — "শেষ সারি বাকিটা পায়"
         *   একা খাটালে পুরো বিলের খরচে শেষ সারি নিজের দামের চেয়ে কয়েক পয়সা-ভগ্নাংশ বেশি পেত (সারি শূন্যের নিচে)।
         */
        $shares = [];
        $left = $worth;

        foreach ($weights as $k => $weight) {
            $shares[$k] = bcdiv(bcmul($worth, $weight, 8), $total, 4);
            $left = bcsub($left, $shares[$k], 4);
        }

        foreach (array_reverse(array_keys($weights)) as $k) {
            if (bccomp($left, '0', 4) <= 0) {
                break;
            }

            $room = bcsub($weights[$k], $shares[$k], 4);
            $add = bccomp($left, $room, 4) > 0 ? $room : $left;
            $shares[$k] = bcadd($shares[$k], $add, 4);
            $left = bcsub($left, $add, 4);
        }

        foreach ($lines as $k => $l) {
            $lines[$k]['points_share'] = $shares[$k];
        }

        return $lines;
    }

    /**
     * @return list<int> একই আইডি দুইবার নয়, শূন্য বা অক্ষর নয়
     */
    /**
     * ⭐ বান্ডল/কম্বো — কাউন্টারের বাছা বান্ডলগুলো গোটা বিলে খাটে কি না, আর প্রতিটা সারিতে কত ভাগ (Retail, ১৮ ডিসেম্বর ২০২৬)।
     *
     * ⓘ সারির অফারের [[quote()]]-এর বিল-স্তরের জোড়া: ইঞ্জিনে যায় [[SalesOffers::billSuggest()]] দিয়ে, বসে [[seatBundles()]]-এ।
     * ⓘ `shares` = সারির ক্রমিক → সব বাছা বান্ডলের মিলিত ভাগ; সারির নিজের ছাড়ের সাথে যোগ করে "সারির চেয়ে বেশি নয়" দেখা [[PosService]]-এর কাজ।
     *
     * @param  list<array<string, mixed>>  $lines  কাউন্টারের সারি — product_id, qty, rate
     * @return array{shares: array<int, string>, offers: list<array{id: int, spread: array<int|string, string>}>, contexts: list<array<string, mixed>>}
     */
    public function bundleQuote(?Customer $customer, ?int $branchId, ?int $warehouseId, array $lines, mixed $bundleIds): array
    {
        $ids = $this->ids($bundleIds);
        if ($ids === []) {
            return ['shares' => [], 'offers' => [], 'contexts' => []];
        }
        if (! $this->offers->enabled()) {
            throw ValidationException::withMessages(['bundles' => __('core.offers_off')]);
        }

        $contexts = $this->billContexts($customer, $branchId, $warehouseId, $lines);
        $eligible = collect($this->offers->billSuggest($contexts))->keyBy('id');
        $shares = [];
        $offers = [];
        foreach ($ids as $id) {
            $row = $eligible->get($id);
            if ($row === null || ! $row['billable']) {
                throw ValidationException::withMessages(['bundles' => __('sales::offers.bundle_not_here')]);
            }
            foreach ($row['spread'] as $key => $share) {
                $shares[(int) $key] = bcadd($shares[(int) $key] ?? '0', (string) $share, 4);
            }
            $offers[] = ['id' => $id, 'spread' => $row['spread']];
        }

        return ['shares' => $shares, 'offers' => $offers, 'contexts' => $contexts];
    }

    /**
     * ⭐ কাউন্টারের পর্দার জন্য — এই কার্টে কোন বান্ডল খাটে (কেবল টাকার ছাড়), কত, কোন সারিতে কত।
     *
     * @param  list<array<string, mixed>>  $lines
     * ⓘ `fitted` — [আনুষাঙ্গিকের সারি, ফোনের সারি] জোড়া, সারির ক্রম `$lines`-এর (নমুনা v2 অমিল ২৯)।
     *
     * @return list<array{id: int, name: string, worth: string, spread: array<int|string, string>, fitted: list<array{0: int, 1: int}>}>
     */
    public function bundlesForScreen(?Customer $customer, ?int $branchId, ?int $warehouseId, array $lines): array
    {
        if (! $this->offers->enabled() || count($lines) < 2) {
            return [];
        }

        $rows = collect($this->offers->billSuggest($this->billContexts($customer, $branchId, $warehouseId, $lines)))->where('billable', true);

        // ⭐ "ফোনে লাগিয়ে দেওয়া" আনুষাঙ্গিক — কম্বোর উপাদানে চিহ্ন দেওয়া পণ্য ([[ComboItem]] `fitted`)
        // ⓘ কম্বোর উপাদান Promotion-এর — চুক্তির ভিতর দিয়ে ([[SalesOffers::fittedItems()]], fc20)
        $fitted = collect($this->offers->fittedItems($rows->pluck('id')->map(fn ($id) => (int) $id)->values()->all()));
        $values = array_values($lines);
        $phones = $fitted->isEmpty() ? collect() : Product::query()->whereKey(array_map(fn ($l) => (int) ($l['product_id'] ?? 0), $values))
            ->where('track_serial', true)->pluck('id')->map(fn ($id) => (int) $id);

        return $rows->map(function (array $row) use ($fitted, $values, $phones): array {
            $fits = $fitted->get((int) $row['id'], []);
            $pairs = [];

            if ($fits !== []) {
                $covered = array_map('intval', array_keys((array) $row['spread']));
                // ⓘ কম্বোর ফোন = কম্বোর সারিগুলোর প্রথম নম্বর-রাখা পণ্য
                $host = collect($covered)->first(fn (int $i) => $phones->contains((int) ($values[$i]['product_id'] ?? 0)));

                foreach ($covered as $i) {
                    if ($host !== null && $i !== $host && in_array((int) ($values[$i]['product_id'] ?? 0), $fits, true)) {
                        $pairs[] = [$i, (int) $host];
                    }
                }
            }

            return ['id' => (int) $row['id'], 'name' => (string) $row['name'], 'worth' => (string) $row['worth'], 'spread' => $row['spread'], 'fitted' => $pairs];
        })->values()->all();
    }

    /**
     * ⭐ বান্ডলের ভাগ সারিতে — `bundle_share`; [[quote()]] এটাকে সারির ছাড়ে যোগ করে (পয়েন্টের `points_share`-এর মতো)।
     *
     * @param  list<array<string, mixed>>  $lines
     * @param  array{shares: array<int, string>}  $quote
     * @return list<array<string, mixed>>
     */
    public function withBundleShares(array $lines, array $quote): array
    {
        $lines = array_values($lines);
        foreach ($quote['shares'] as $k => $share) {
            if (isset($lines[$k])) {
                $lines[$k]['bundle_share'] = $share;
            }
        }

        return $lines;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function billContexts(?Customer $customer, ?int $branchId, ?int $warehouseId, array $lines): array
    {
        $products = Product::query()->whereKey(array_map(fn ($l) => (int) $l['product_id'], $lines))->get()->keyBy('id');
        $contexts = [];
        foreach (array_values($lines) as $i => $line) {
            $product = $products->get((int) $line['product_id']);
            if ($product === null) {
                continue;
            }
            $contexts[] = [...$this->context($customer, $branchId, $warehouseId, $product, Money::of($line['qty'] ?? '0'), Money::of($line['rate'] ?? '0')), 'line_id' => $i];
        }

        return $contexts;
    }

    /**
     * ⭐ বাছা বান্ডল বিলে বসানো — প্রতিটা সারিতে তার ভাগ; ইঞ্জিনের অঙ্ক দামের সাথে না মিললে থামা।
     *
     * @param  array{shares: array<int, string>, offers: list<array{id: int, spread: array<int|string, string>}>, contexts: list<array<string, mixed>>}  $quote
     * @param  array<int, int>  $lineIds  সারির ক্রমিক → বিলের সারির id
     */
    public function seatBundles(SalesInvoice $invoice, array $quote, array $lineIds): void
    {
        foreach ($quote['offers'] as $offer) {
            $seated = $this->offers->applyBill($offer['id'], $quote['contexts'], SalesInvoice::drillSourceType(), (int) $invoice->id, $lineIds);
            foreach ($offer['spread'] as $key => $share) {
                if (bccomp($seated[$key] ?? '0', (string) $share, 4) !== 0) {
                    throw ValidationException::withMessages(['bundles' => __('sales::offers.changed_while_billing')]);
                }
            }
        }
    }

    /** @var array<int, bool> */
    private array $firstReferred = [];

    /** ⓘ রেফার হয়ে আসা ক্রেতা, আর এখনো একটাও পাকা বিল নেই — অনুরোধে একবার পড়া */
    private function firstReferred(?Customer $customer): bool
    {
        if ($customer === null || $customer->referred_by_id === null) {
            return false;
        }

        return $this->firstReferred[(int) $customer->id] ??= ! SalesInvoice::query()->where('customer_id', $customer->id)
            ->whereIn('status', \App\Core\Support\DocumentStatus::POSTED)->exists();
    }

    private function ids(mixed $offerIds): array
    {
        if (! is_array($offerIds)) {
            return [];
        }

        $ids = [];

        foreach ($offerIds as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }

        return array_values($ids);
    }
}
