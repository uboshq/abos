<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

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
 * ⛔ ক্রেতা দর দেখেন কেবল পাঠানো হলে (খসড়া বা সইয়ের অপেক্ষার দর নয়)।
 * ⛔ দাম, মজুদ, বাকি কিছুই এখানে লেখা হয় না — উদ্ধৃতি মাল ধরে না, সীমাও দেখে না (বিক্রয়ের নিয়ম)।
 */
final class QuoteRequests
{
    public const MAX_LINES = 50;

    /** ⓘ ক্রেতা যা দেখেন: পাঠানোর পরের ধাপগুলো */
    public const SHOWN = [SalesQuotation::SENT, SalesQuotation::ACCEPTED, SalesQuotation::REJECTED, SalesQuotation::CONVERTED, SalesQuotation::EXPIRED];

    public function __construct(private readonly SalesQuotationService $quotations) {}

    /**
     * @param  list<array{product_id: int, qty: string, rate: string}>  $lines
     */
    public function ask(Storefront $shop, Customer $buyer, array $lines, ?string $note, ?string $ip): QuoteRequest
    {
        $lines = array_values(array_filter($lines, fn (array $l) => bccomp($l['qty'], '0', 4) > 0));

        if ($lines === [] || count($lines) > self::MAX_LINES) {
            throw ValidationException::withMessages(['qty' => __('commerce::quote.refuse.lines')]);
        }

        return DB::transaction(function () use ($shop, $buyer, $lines, $note, $ip) {
            $quotation = $this->quotations->create([
                'customer_id' => $buyer->id,
                'price_list_id' => $shop->trade_price_list_id ?? $shop->price_list_id,
                'narration' => mb_substr(__('commerce::quote.narration', ['shop' => $shop->code]).(filled($note) ? ' — '.$note : ''), 0, 500),
            ], $lines);

            return QuoteRequest::query()->create([
                'storefront_id' => $shop->id, 'customer_id' => $buyer->id, 'sales_quotation_id' => $quotation->id,
                'note' => $note === null ? null : mb_substr($note, 0, 500), 'ip' => $ip,
            ]);
        });
    }

    public function answer(QuoteRequest $request, bool $yes, ?string $note): SalesQuotation
    {
        $quotation = $request->quotation()->firstOrFail();

        if ($quotation->status !== SalesQuotation::SENT) {
            throw ValidationException::withMessages(['answer' => __('commerce::quote.refuse.not_open')]);
        }

        return $yes
            ? $this->quotations->accept($quotation, $note)
            : $this->quotations->reject($quotation, filled($note) ? (string) $note : __('commerce::quote.no_reason'));
    }
}
