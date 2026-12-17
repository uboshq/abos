<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\QuoteRequest;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesQuotation;
use App\Modules\Sales\Services\SalesQuotationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ E2 (1 Jan 2028) — প্রাতিষ্ঠানিক ক্রেতার দর চাওয়া (Shopify B2B / Magento "Request a Quote"-এর মতো)।
 *
 * - [[ask()]]: কার্টের পণ্য আর পরিমাণ → বিক্রয়ের উদ্ধৃতি, খসড়া; শুরুর দর দোকানের পাইকারি দাম। কর্মী দর বদলান, সই নেন,
 *   "পাঠানো" করেন — সব বিক্রয়ের নিজের পথে ([[SalesQuotationService]])।
 * - [[answer()]]: পাঠানো দরে ক্রেতা রাজি/রাজি নন — বিক্রয়ের accept/reject; আদেশে রূপান্তর কর্মীর হাতে, আগের মতো।
 * ⓘ জোড়া মূল উদ্ধৃতির সাথে; কর্মী নতুন সংস্করণ (revise) করলে ক্রেতা দেখেন পরিবারের সর্বশেষ পাঠানো সংস্করণ ([[shown()]], abos-64)।
 * ⛔ ক্রেতা দর দেখেন কেবল পাঠানো হলে (খসড়া বা সইয়ের অপেক্ষার দর নয়)।
 * ⛔ বিক্রয় মডিউল বা উদ্ধৃতির পর্দা বন্ধ থাকলে দর চাওয়াও বন্ধ ([[open()]])।
 * ⛔ দাম, মজুদ, বাকি কিছুই এখানে লেখা হয় না — উদ্ধৃতি মাল ধরে না, সীমাও দেখে না (বিক্রয়ের নিয়ম)।
 */
final class QuoteRequests
{
    public const MAX_LINES = 50;

    /** ⓘ একজন ক্রেতার এখনো না-পাঠানো চাওয়া — এর বেশি হলে আগে উত্তর আসুক */
    public const MAX_OPEN = 5;

    /** ⓘ ক্রেতা যা দেখেন: পাঠানোর পরের ধাপগুলো (মেয়াদ পেরোনো গোনা হয় পড়ার সময়) */
    public const SHOWN = [SalesQuotation::SENT, SalesQuotation::ACCEPTED, SalesQuotation::REJECTED, SalesQuotation::CONVERTED];

    /** ⓘ দোকানে এখনো দর আসেনি */
    private const WAITING = [SalesQuotation::DRAFT, SalesQuotation::SUBMITTED, SalesQuotation::APPROVED];

    public function __construct(private readonly SalesQuotationService $quotations) {}

    /** ⓘ বিক্রয় মডিউল চালু আর উদ্ধৃতির পর্দা চালু — নইলে বোতামও নেই, রুটও 404 */
    public function open(): bool
    {
        $settings = app(SettingsService::class);
        $sales = app(ModuleRegistry::class)->get('sales');

        return $sales !== null && app(MenuSwitches::class)->moduleIsOn($settings, $sales)
            && (bool) $settings->get('sales.screen_quotations', true);
    }

    /**
     * @param  list<array{product_id: int, qty: string, rate: string}>  $lines
     */
    public function ask(Storefront $shop, Customer $buyer, array $lines, ?string $note, ?string $ip): QuoteRequest
    {
        // ⓘ একই পণ্য দুই জায়গায় (পরিমাণের ঘর আর দ্রুত অর্ডার) — এক লাইনে যোগ
        $merged = [];

        foreach ($lines as $l) {
            if (bccomp($l['qty'], '0', 4) <= 0) {
                continue;
            }

            $id = (int) $l['product_id'];
            $merged[$id] = ['product_id' => $id, 'rate' => $l['rate'], 'qty' => bcadd($merged[$id]['qty'] ?? '0', $l['qty'], 4)];
        }

        $lines = array_values($merged);

        if ($lines === [] || count($lines) > self::MAX_LINES) {
            throw ValidationException::withMessages(['qty' => __('commerce::quote.refuse.lines')]);
        }

        if ($this->openCount($shop, $buyer) >= self::MAX_OPEN) {
            throw ValidationException::withMessages(['qty' => __('commerce::quote.refuse.too_many', ['n' => self::MAX_OPEN])]);
        }

        return DB::transaction(function () use ($shop, $buyer, $lines, $note, $ip) {
            $quotation = $this->quotations->create([
                'customer_id' => $buyer->id,
                'price_list_id' => $shop->trade_price_list_id ?? $shop->price_list_id,
                'narration' => mb_substr(__('commerce::quote.narration', ['shop' => $shop->code]).(filled($note) ? ' — '.$note : ''), 0, 500),
            ], $lines);

            return QuoteRequest::query()->create([
                'storefront_id' => $shop->id, 'customer_id' => $buyer->id, 'sales_quotation_id' => $quotation->rootId(),
                'note' => $note === null ? null : mb_substr($note, 0, 500), 'ip' => $ip,
            ]);
        });
    }

    /** ⓘ পরিবারের সর্বশেষ সংস্করণ (কর্মীর তালিকার অবস্থা) */
    public function latest(QuoteRequest $request): ?SalesQuotation
    {
        return $this->family($request)->sortByDesc('revision_no')->first();
    }

    /** ⓘ ক্রেতা যা দেখেন: সর্বশেষ সংস্করণ, যদি তা পাঠানো বা তার পরের ধাপে; নইলে null ("অপেক্ষায়") */
    public function shown(QuoteRequest $request): ?SalesQuotation
    {
        $latest = $this->latest($request);

        return $latest !== null && in_array((string) $latest->status, self::SHOWN, true) ? $latest : null;
    }

    /** ⓘ আদেশে রূপান্তর হলে — সেই আদেশের দোকানি অর্ডার (থাকলে), ক্রেতার পাতার লিংকের জন্য */
    public function onlineOrderFor(SalesQuotation $quotation): ?OnlineOrder
    {
        return $quotation->sales_order_id === null ? null
            : OnlineOrder::query()->where('sales_order_id', $quotation->sales_order_id)->first();
    }

    public function answer(QuoteRequest $request, bool $yes, ?string $note): SalesQuotation
    {
        return DB::transaction(function () use ($request, $yes, $note) {
            $current = $this->latest($request);
            // ⓘ একসাথে দুই চাপ (দুই ট্যাব) — একটাই উত্তর বসে
            $quotation = $current === null ? null : SalesQuotation::acrossBranches()->whereKey($current->id)->lockForUpdate()->first();

            if ($quotation === null || $quotation->status !== SalesQuotation::SENT) {
                throw ValidationException::withMessages(['answer' => __('commerce::quote.refuse.not_open')]);
            }

            return $yes
                ? $this->quotations->accept($quotation, $note)
                : $this->quotations->reject($quotation, filled($note) ? (string) $note : __('commerce::quote.no_reason'));
        });
    }

    private function openCount(Storefront $shop, Customer $buyer): int
    {
        return QuoteRequest::query()->where('storefront_id', $shop->id)->where('customer_id', $buyer->id)->latest('id')->limit(50)->get()
            ->filter(fn (QuoteRequest $r) => in_array((string) $this->latest($r)?->status, self::WAITING, true))->count();
    }

    /** @return \Illuminate\Support\Collection<int, SalesQuotation> */
    private function family(QuoteRequest $request): \Illuminate\Support\Collection
    {
        $root = (int) $request->sales_quotation_id;

        return SalesQuotation::acrossBranches()->with('lines.product')->where(fn ($q) => $q->whereKey($root)->orWhere('root_quotation_id', $root))->get();
    }
}
