<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Support\DocumentStatus;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Purchase\Models\PurchaseBill;
use App\Modules\Purchase\Models\PurchaseBillLine;
use App\Modules\Purchase\Models\PurchaseReturn;
use App\Modules\Purchase\Services\PurchaseReturnService;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\PartReturn;
use App\Modules\Service\Models\QuoteLine;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ৭১ — কাজে লাগানো নতুন যন্ত্রাংশ নষ্ট বা DOA: সরবরাহকারীর কাছে ফেরত (part RMA), ১৯ ডিসেম্বর ২০২৬।
 *
 * ⓘ পথ Purchase-এর নিয়মিত ক্রয়-ফেরতই ([[PurchaseReturnService]]): যে বিলে মালটা শেষবার এসেছিল সেই বিলের সারি ধরে খসড়া —
 *   পাকা হলে খাতায় ডেবিট সরবরাহকারীর দায় / ক্রেডিট মজুদ (আর উপকরণ ভ্যাট), দাম বিলের নিট দরে, খরচ স্তর থেকে; সই, দরজা,
 *   বাতিল সব ক্রয়ের পর্দায়, ক্রয়ের চাবি দিয়ে। ⓘ "বদলি" চাওয়া হলে নতুন মাল আসে নিয়মিত ক্রয়ে — ফেরতের দায়-কমা আর নতুন বিল
 *   মিলে শোধ।
 * ⛔ খসড়ার সময় নষ্ট মালটা কাউন্টারের নাগালে থাকে না — ফেরতের নামে "ধরা" ([[PurchaseReturn::HELD_SOURCE]]); পাকা বা বাতিলে
 *   ক্রয়ের ইঞ্জিন নিজেই ছাড়ে।
 * ⓘ কাজটার এখনো একটা ভালো যন্ত্রাংশ লাগে — কাজের ধরা আবার হিসাব হয় ([[JobParts::reserve()]]); মজুদে না থাকলে ঘাটতির খবর যায়।
 * ⛔ কেবল বিলের আগে (DOA মেরামতের সময় ধরা পড়ে) — বিল বা ওয়ারেন্টিতে মাল বেরিয়ে গেলে মালটা আর মজুদের খাতায় নেই, এখানে নয়।
 */
final class PartReturns
{
    public function __construct(
        private readonly PurchaseReturnService $returns,
        private readonly StockService $stock,
        private readonly JobParts $parts,
    ) {}

    /**
     * @param  array{quote_line_id: int, qty: string|int|float, reason: string, outcome: string, note?: ?string}  $data
     */
    public function open(JobCard $job, array $data, int $by): PartReturn
    {
        return DB::transaction(function () use ($job, $data, $by): PartReturn {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            $this->mustBe($locked->isOpen() && $locked->sales_invoice_id === null && $locked->parts_issued_at === null, 'job', 'part_return_job_closed');
            $this->mustBe(in_array($data['reason'] ?? null, PartReturn::REASONS, true), 'reason', 'part_return_reason');
            $this->mustBe(in_array($data['outcome'] ?? null, PartReturn::OUTCOMES, true), 'outcome', 'part_return_outcome');

            $line = QuoteLine::query()->where('job_card_id', $locked->id)->where('kind', QuoteLine::PART)->find((int) ($data['quote_line_id'] ?? 0));
            $product = $line?->product_id === null ? null : Product::query()->find((int) $line->product_id);
            $this->mustBe($product !== null && ! $product->isService(), 'quote_line_id', 'part_return_line');
            // ⛔ abos-64 (৭১ গ) — নম্বর-রাখা যন্ত্রাংশে কোন পিস যাচ্ছে বলা লাগে; সেই ঘর নেই, তাই আপাতত ক্রয়ের পর্দা থেকেই
            $this->mustBe(! $product->track_serial, 'quote_line_id', 'part_return_serial');
            $qty = bcadd((string) ($data['qty'] ?? '0'), '0', 4);
            /*
             * ⛔ abos-64 (৭১ ক) — একই সারির আগের ফেরত (বাতিল নয় এমন) বাদ দিয়ে যতটা বাকি, তার বেশি নয়; আর খসড়া খোলা থাকতে দ্বিতীয়টা নয়।
             *   আগে দ্বিতীয়বার খুললে কাজের জন্য সদ্য ধরা ভালো মালটাই "নষ্ট" হয়ে সরবরাহকারীর কাছে যেত।
             */
            $earlier = PartReturn::query()->withoutGlobalScopes()->where('quote_line_id', $line->id)->with('purchaseReturn')->lockForUpdate()->get()
                ->reject(fn (PartReturn $r): bool => $r->state() === DocumentStatus::CANCELLED);
            $this->mustBe(! $earlier->contains(fn (PartReturn $r): bool => $r->state() === DocumentStatus::DRAFT), 'quote_line_id', 'part_return_draft_open');
            $left = bcsub($line->billedQty(), (string) $earlier->sum(fn (PartReturn $r): string => (string) $r->qty), 4);
            $this->mustBe(bccomp($qty, '0', 4) > 0 && bccomp($qty, $left, 4) <= 0, 'qty', 'part_return_qty');

            $warehouse = $this->parts->warehouseFor($locked);
            $this->mustBe($warehouse !== null, 'job', 'part_return_no_warehouse');

            $billLine = $this->billLineFor($product, $warehouse, $qty);
            $this->mustBe($billLine !== null, 'quote_line_id', 'part_return_no_bill');
            $bill = PurchaseBill::acrossBranches()->findOrFail($billLine->purchase_bill_id);

            // ⓘ কাজের ধরা আগে ছাড়া — নষ্ট মালটাই ফেরতের নামে ধরা হবে, ভালোটা পরে আবার কাজের নামে
            $this->parts->release($locked);
            $this->mustBe(bccomp($this->stock->lockedAvailableQty($product, $warehouse), $qty, 4) >= 0, 'qty', 'part_return_not_in_stock');

            $return = $this->returns->create([
                'supplier_id' => $bill->supplier_id,
                'warehouse_id' => $warehouse->id,
                'purchase_bill_id' => $bill->id,
                'trx_date' => Carbon::now()->toDateString(),
                'narration' => mb_substr(__('service::field.part_return_narration', [
                    'no' => $locked->document_no, 'reason' => __('service::field.part_return_reason_is.'.$data['reason']),
                    'outcome' => __('service::field.part_return_outcome_is.'.$data['outcome']),
                ]).(trim((string) ($data['note'] ?? '')) !== '' ? ' — '.trim((string) $data['note']) : ''), 0, 500),
            ], [['product_id' => $product->id, 'qty' => $qty, 'purchase_bill_line_id' => $billLine->id]]);

            $this->stock->move(product: $product, warehouse: $warehouse, sourceType: PurchaseReturn::HELD_SOURCE, sourceId: (int) $return->id,
                reserved: $qty, date: Carbon::now(), documentNo: $return->document_no);

            $row = PartReturn::query()->create([
                'branch_id' => $locked->branch_id, 'job_card_id' => $locked->id, 'quote_line_id' => $line->id, 'product_id' => $product->id,
                'qty' => $qty, 'reason' => $data['reason'], 'outcome' => $data['outcome'],
                'note' => trim((string) ($data['note'] ?? '')) ?: null, 'purchase_return_id' => $return->id, 'created_by' => $by,
            ]);

            // ⓘ কাজের জন্য একটা ভালো যন্ত্রাংশ আবার ধরা — না থাকলে ঘাটতির খবর
            $this->parts->reserve($locked);

            return $row;
        });
    }

    /**
     * ⓘ কোন বিলের সারি (abos-64, ৭১ খ): ফেরতের গুদামের শাখার পাকা বিল, এই পণ্যের, যেখানে এখনো অন্তত এতটা ফেরতযোগ্য
     *   (সারির পরিমাণ − বাতিল নয় এমন ফেরতের সারি) — সবচেয়ে নতুনটা। ⓘ অন্য শাখার বিল নয়: সরবরাহকারী আর দর এই শাখার কেনা থেকেই।
     */
    private function billLineFor(Product $product, \App\Modules\Inventory\Models\Warehouse $warehouse, string $qty): ?PurchaseBillLine
    {
        $bills = PurchaseBill::acrossBranches()->whereIn('status', DocumentStatus::POSTED)
            ->when($warehouse->branch_id !== null, fn ($q) => $q->where('branch_id', $warehouse->branch_id))->select('id');
        foreach (PurchaseBillLine::query()->where('product_id', $product->id)->whereIn('purchase_bill_id', $bills)->orderByDesc('id')->limit(50)->get() as $billLine) {
            $returned = (string) \App\Modules\Purchase\Models\PurchaseReturnLine::query()->where('purchase_bill_line_id', $billLine->id)
                ->whereIn('purchase_return_id', PurchaseReturn::acrossBranches()->where('status', '!=', DocumentStatus::CANCELLED)->select('id'))
                ->sum('qty');
            if (bccomp(bcsub((string) $billLine->qty, $returned, 4), $qty, 4) >= 0) {
                return $billLine;
            }
        }

        return null;
    }

    /** @param  array<string, mixed>  $extra */
    private function mustBe(bool $ok, string $field, string $key, array $extra = []): void
    {
        if (! $ok) {
            throw ValidationException::withMessages([$field => __('service::validation.'.$key, $extra)]);
        }
    }
}
