<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\CustomerQuotations;
use App\Modules\Crm\Models\WonDeal;
use App\Modules\Crm\Support\ModulesOn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * জেতা চুক্তি (মালিক, ১৬ ডিসেম্বর ২০২৬: CRM আলাদা পণ্য, বিক্রি বন্ধ থাকলেও কোটেশন থেকে অর্ডার)।
 *
 * ⭐ ইঞ্জিন একটাই: কোটেশন আর আদেশ বিক্রির নিজের ([[SalesQuotationService::convert()]]) — এখানে নতুন করে লেখা নয়।
 *  - বিক্রি চালু: গৃহীত কোটেশন সাথে সাথে বিক্রয় আদেশ, আর জেতা চুক্তি সেই আদেশের সাথে বাঁধা (ordered)।
 *  - বিক্রি বন্ধ: জেতা চুক্তি CRM-এর খাতায় অপেক্ষায় (waiting)। কোটেশন যেমন আছে তেমনই থাকে।
 *  - পরে বিক্রি চালু হলে [[handOver()]] প্রতিটা অপেক্ষার চুক্তি একবারই আদেশে তোলে।
 *
 * ⛔ দুইবার নয় — পাহারা উৎস ধরে (কোটেশন): চুক্তির সারি তালায় পড়া হয়; কোটেশন আগেই কোনো আদেশে গেলে (কেউ বিক্রির পর্দা
 * থেকে করেছেন) নতুন আদেশ নয়, সেটার সাথেই জোড়া; আর ডাটাবেসে crm_won_deals.quotation_id, crm_won_deals.sales_order_id,
 * sal_orders.sales_quotation_id তিনটাই ইউনিক।
 * ⓘ বিক্রি আদেশ নিতে না পারলে (যেমন ছাড়ের সই বাকি, কোটেশনের মেয়াদ গেছে) চুক্তি অপেক্ষায় থাকে, কারণটা লেখা থাকে।
 */
final class WonDeals
{
    public function __construct(
        private readonly ModulesOn $modules,
        private readonly CustomerQuotations $quotations,
    ) {}

    /** @param  Model  $quotation  বিক্রির কোটেশন — CRM তার মডেলের নাম জানে না ([[CustomerQuotations]], রিভিউ ৫) */
    public function win(Model $quotation, ?int $opportunityId = null, ?int $byUserId = null): WonDeal
    {
        $deal = DB::transaction(function () use ($quotation, $opportunityId, $byUserId) {
            $locked = $this->quotations->findAcrossBranches((int) $quotation->getKey(), true)
                ?? throw (new ModelNotFoundException)->setModel($quotation::class, [$quotation->getKey()]);
            $have = WonDeal::acrossDealers()->where('quotation_id', $locked->id)->first();
            if ($have !== null) {
                return $have;
            }
            if (! $this->quotations->isAccepted($locked) && $locked->sales_order_id === null) {
                throw new InvalidArgumentException("Quotation {$locked->document_no} is not accepted — only an accepted quotation is a won deal.");
            }

            return WonDeal::query()->create([
                'company_id' => $locked->company_id,
                'branch_id' => $locked->branch_id,
                'quotation_id' => $locked->id,
                'customer_id' => $locked->customer_id,
                'opportunity_id' => $opportunityId,
                'won_on' => CarbonImmutable::today()->toDateString(),
                'total' => (string) $locked->total,
                'status' => 'waiting',
                'sales_order_id' => $locked->sales_order_id,
                'won_by' => $byUserId,
            ]);
        });

        $isNew = $deal->wasRecentlyCreated;
        if ($this->modules->on('sales')) {
            $this->handOverOne($deal);
        }
        if ($isNew) {
            /* ⭐ C7 — কৃতিত্বের ভাগ জেতার দিনেই জমে ([[DealCredits]]) */
            app(DealCredits::class)->freeze($deal);
            app(Workflows::class)->fire('deal.won', $deal->fresh());
        }

        return $deal->fresh();
    }

    /** বিক্রি চালু হলে অপেক্ষার চুক্তিগুলো আদেশে। @return int কয়টা এবার আদেশে গেল বা জোড়া লাগল */
    public function handOver(int $companyId): int
    {
        if (! $this->modules->on('sales')) {
            return 0;
        }
        $done = 0;
        $ids = WonDeal::acrossDealers()->where('company_id', $companyId)->where('status', 'waiting')->orderBy('id')->pluck('id');
        foreach ($ids as $id) {
            $deal = WonDeal::acrossDealers()->find($id);
            if ($deal !== null && $this->handOverOne($deal)) {
                $done++;
            }
        }

        return $done;
    }

    private function handOverOne(WonDeal $deal): bool
    {
        return DB::transaction(function () use ($deal) {
            $locked = WonDeal::acrossDealers()->whereKey($deal->getKey())->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'waiting') {
                return false;
            }
            $quotation = $this->quotations->findAcrossBranches((int) $locked->quotation_id)
                ?? throw (new ModelNotFoundException)->setModel(WonDeal::class, [$locked->getKey()]);
            try {
                $orderId = $this->quotations->orderOf($quotation);
            } catch (ValidationException $refused) {
                $locked->forceFill(['last_refusal' => mb_substr(collect($refused->errors())->flatten()->implode(' '), 0, 500)])->save();

                return false;
            }
            $locked->forceFill([
                'status' => 'ordered',
                'sales_order_id' => $orderId,
                'handed_over_at' => CarbonImmutable::now(),
                'last_refusal' => null,
            ])->save();

            return true;
        });
    }
}
