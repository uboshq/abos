<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\SalesOffers;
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
 * ⓘ অফারের ছাড় মানুষের ছাড় নয় — `promotion_discount`-এ আলাদা থাকে, তাই ছাড়ের সই চায় না ([[DiscountCap]]);
 *   অফারটা নিজের ছকে আগেই সই নিয়ে চালু হয়েছে।
 */
final class CounterOffers
{
    public function __construct(private readonly SalesOffers $offers) {}

    /**
     * সারির অফারগুলোর দাম — সারি বসার আগে।
     *
     * @param  mixed  $offerIds  পর্দার পাঠানো অফার আইডি
     * @param  mixed  $coupon  F7-এ লেখা কুপন কোড (এই সারিতে)
     * @return array{worth: string, offers: list<array{id: int, worth: string}>, coupon: array{code: string, worth: string}|null, context: array<string, mixed>}
     */
    public function quote(SalesInvoice $invoice, Product $product, string $qty, string $rate, mixed $offerIds, bool $fromChallan, mixed $coupon = null): array
    {
        $ids = $this->ids($offerIds);
        $code = is_string($coupon) ? trim($coupon) : '';

        // ⓘ অফিসের বিল আর অফার ছাড়া সারি — কিছুই জিজ্ঞেস হয় না (প্রতি সারিতে গ্রাহক পড়া হত)
        if ($ids === [] && $code === '') {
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
        ];
    }

    /**
     * @return list<int> একই আইডি দুইবার নয়, শূন্য বা অক্ষর নয়
     */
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
