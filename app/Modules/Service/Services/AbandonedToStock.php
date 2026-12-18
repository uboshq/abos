<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Inventory\Services\CostLayerService;
use App\Modules\Inventory\Services\SerialNumberService;
use App\Modules\Inventory\Services\StockService;
use App\Modules\Sales\Services\TradeInService;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ সার্ভিসের ফাঁক ৬৯ — পরিত্যক্ত যন্ত্রের নিষ্পত্তি: পুরনো মাল হিসেবে মজুদে (RepairDesk-এর "refurb"), ১৯ ডিসেম্বর ২০২৬।
 *
 * ⓘ পথ Inventory-র নিয়মিত পথই — বদলের পুরনো ফোনের হুবহু ([[TradeInService::receivePiece()]]): মডেলের পুরনো-জোড়া পণ্য
 *   ([[TradeInService::usedTwinOf()]]), পিস `in_qc` গ্রেডসহ (QC পাসের আগে বেচা যায় না), মজুদে এক, খরচের স্তর।
 *
 * ── দাম আর খরচ ─────────────────────────────────────────────────────────
 * ⓘ যন্ত্রটার জন্য দোকান কিছু দেয়নি — তাই খরচ = মেরামতে বসানো যন্ত্রাংশের খরচ (যা মজুদের খাতায় এখনো ছিল, বিল হয়নি বলে বেরোয়নি)।
 *   সেই যন্ত্রাংশ মজুদ থেকে বেরিয়ে (তাদের নিজের স্তরের দামে) যন্ত্রের স্তরে ঢোকে — মজুদের মোট মূল্য একই, তাই খাতায় কোনো
 *   ভাউচার লাগে না (দুই দিকই মজুদ হিসাব)। ⛔ যন্ত্রের "বাজারদর" ধরে আয় দেখানো নয় — বেচলে মুনাফা তখনই, বেচার দামে।
 * ⓘ ওয়ারেন্টির কাজে যন্ত্রাংশ আগেই খরচে গেছে (`parts_issued_at`) — তখন খরচ শূন্য, আবার বের করা হয় না।
 * ⛔ বিল হয়ে গেলে (কাউন্টারে বিল বসেছে) এখানে নয় — বিলটা আগে মানুষের হাতে বাতিল বা শোধ হোক; আসল কাগজে হাত দেওয়া হয় না।
 * ⛔ একবারই; লোনার বাইরে থাকলে নয়; শাখার গুদামেই।
 */
final class AbandonedToStock
{
    /** ⓘ মজুদ আর খরচের সারির উৎস — কাজের কার্ডটাই (ড্রিল-ডাউনে কাজের পাতা খোলে, [[JobCard::drillSourceType()]]) */
    public const SOURCE = JobParts::SOURCE;

    public function __construct(
        private readonly StockService $stock,
        private readonly CostLayerService $costs,
        private readonly SerialNumberService $serials,
        private readonly JobParts $parts,
        private readonly JobWorkflow $workflow,
        private readonly TradeInService $tradeIns,
    ) {}

    public function take(JobCard $job, int $productId, int $gradeId, int $warehouseId): JobCard
    {
        return DB::transaction(function () use ($job, $productId, $gradeId, $warehouseId): JobCard {
            /** @var JobCard $locked */
            $locked = JobCard::acrossBranches()->lockForUpdate()->findOrFail($job->id);
            $this->assertCanTake($locked);
            // ⭐ ফাঁক ১১৬ — সেটিং চালু থাকলে পরিত্যক্ত যন্ত্র মজুদে ওঠার আগে ডেটা মোছা লেখা থাকতে হবে (আরেকজনের হাতে যাবে)
            if ($locked->wipe_at === null && (bool) app(\App\Core\Services\SettingsService::class)->get('service.wipe_before_stock', false)) {
                throw ValidationException::withMessages(['job' => __('service::validation.wipe_first')]);
            }

            $warehouse = Warehouse::query()->where('is_active', true)
                ->where(fn ($q) => $q->where('branch_id', $locked->branch_id)->orWhereNull('branch_id'))->find($warehouseId);
            $grade = UsedGrade::query()->where('is_active', true)->find($gradeId);
            $model = Product::query()->find($productId);
            if ($warehouse === null) {
                throw ValidationException::withMessages(['warehouse_id' => __('service::validation.abandoned_warehouse')]);
            }
            if ($grade === null) {
                throw ValidationException::withMessages(['grade_id' => __('service::validation.abandoned_grade')]);
            }
            if ($model === null || $model->isService()) {
                throw ValidationException::withMessages(['product_id' => __('service::validation.abandoned_product')]);
            }

            $date = Carbon::now()->toDateString();
            $doc = (string) $locked->document_no;
            $cost = $this->takeOutParts($locked, $warehouse, $date);
            $used = $this->tradeIns->usedTwinOf($model);
            $piece = $this->piece($locked, $used, $grade, $warehouse, $date);

            $this->stock->move(product: $used, warehouse: $warehouse, sourceType: self::SOURCE, sourceId: (int) $locked->id,
                floor: '1', date: $date, documentNo: $doc);
            $this->costs->receive($used, '1', $cost, self::SOURCE, (int) $locked->id, $doc, $date);

            $locked->forceFill(['stocked_at' => Carbon::now(), 'stocked_serial_id' => $piece->id, 'stocked_cost' => $cost]);
            $this->workflow->enter($locked, JobCard::CANCELLED, __('service::field.abandoned_stocked_note', ['product' => $used->name()]));

            return $locked->fresh();
        });
    }

    /**
     * ⭐ ফাঁক ১৪৭ — বিক্রির দামের ইঙ্গিত, গ্রেড ধরে: খরচ (বসানো যন্ত্রাংশ, এখনকার কেনা দামে) × (১ + গ্রেডের %) — দশ টাকায় ওপরে গোল।
     *   ⓘ সেটিং `service.refurb_markup` — প্রতি লাইনে "গ্রেডের কোড:%" (যেমন "A:40"); না থাকলে সেই গ্রেডে ইঙ্গিত নেই।
     *   ⓘ কেবল ইঙ্গিত — কোথাও দাম বসায় না; আসল খরচ মজুদে তোলার সময় স্তরের দামে ([[take()]])।
     *
     * @return array{cost: string, hints: array<int, string|null>} গ্রেডের id => দাম
     */
    public function priceHints(JobCard $job): array
    {
        $cost = '0';
        if ($job->parts_issued_at === null) {
            foreach ($this->parts->partsOf($job) as $productId => $qty) {
                $part = Product::query()->find($productId);
                if ($part !== null && ! $part->isService()) {
                    $cost = bcadd($cost, bcmul((string) ($part->purchase_price ?? '0'), (string) $qty, 4), 4);
                }
            }
        }
        $markup = [];
        foreach (preg_split('/\R/', (string) app(\App\Core\Services\SettingsService::class)->get('service.refurb_markup', '')) ?: [] as $line) {
            if (preg_match('/^\s*([A-Za-z0-9_-]{1,20})\s*:\s*(\d{1,3}(?:\.\d+)?)\s*$/', $line, $m) === 1) {
                $markup[strtoupper($m[1])] = $m[2];
            }
        }
        $hints = [];
        foreach (UsedGrade::query()->where('is_active', true)->orderBy('sort')->get() as $g) {
            $pct = $markup[strtoupper((string) $g->code)] ?? null;
            $hints[(int) $g->id] = $pct === null || bccomp($cost, '0', 4) <= 0 ? null
                : bcmul(self::ceilUp(bcdiv(bcmul($cost, bcadd('1', bcdiv($pct, '100', 6), 6), 6), '10', 6)), '10', 2);
        }

        return ['cost' => bcadd($cost, '0', 2), 'hints' => $hints];
    }

    private function assertCanTake(JobCard $job): void
    {
        $why = match (true) {
            $job->abandoned_at === null || $job->status !== JobCard::READY => 'abandoned_not_marked',
            $job->stocked_at !== null => 'abandoned_already_stocked',
            $job->sales_invoice_id !== null => 'abandoned_billed',
            $job->openLoaner() !== null => 'close_with_loaner_out',
            trim((string) ($job->imei1 ?: $job->serial_no)) === '' => 'abandoned_no_number',
            default => null,
        };
        if ($why !== null) {
            throw ValidationException::withMessages(['job' => __('service::validation.'.$why)]);
        }
    }

    /**
     * ⓘ মেরামতে বসানো যন্ত্রাংশ মজুদ থেকে বের — ধরা থাকলে আগে ছাড়া হয়; ফেরত: তাদের মোট খরচ (স্তরের দামে)।
     */
    private function takeOutParts(JobCard $job, Warehouse $chosen, string $date): string
    {
        $this->parts->release($job);
        if ($job->parts_issued_at !== null) {
            return '0';
        }

        $from = $this->parts->warehouseFor($job) ?? $chosen;
        $total = '0';
        foreach ($this->parts->partsOf($job) as $productId => $qty) {
            $part = Product::query()->find($productId);
            if ($part === null || $part->isService() || bccomp((string) $qty, '0', 4) <= 0) {
                continue;
            }
            $this->stock->issue(product: $part, warehouse: $from, sourceType: self::SOURCE, sourceId: (int) $job->id, qty: (string) $qty,
                date: $date, documentNo: $job->document_no, narration: __('service::field.abandoned_parts_narration', ['no' => $job->document_no]));
            $total = bcadd($total, $this->costs->issue($part, (string) $qty, self::SOURCE, (int) $job->id, $job->document_no, $date)['cost'], 4);
        }

        return $total;
    }

    /**
     * ⓘ পিস — আমাদেরই বিক্রি করা যন্ত্র হলে সেই পিসটাই ফেরে (বদলের একই নিয়ম), নইলে নতুন পিস যন্ত্রের নম্বরে।
     */
    private function piece(JobCard $job, Product $used, UsedGrade $grade, Warehouse $warehouse, string $date): SerialNumber
    {
        $sold = $job->serial_number_id === null ? null
            : SerialNumber::query()->whereKey((int) $job->serial_number_id)->where('status', SerialNumber::SOLD)->lockForUpdate()->first();
        if ($sold !== null) {
            $sold->forceFill([
                'product_id' => $used->id, 'status' => SerialNumber::IN_QC, 'item_condition' => SerialNumber::USED, 'grade_id' => $grade->id,
                'warehouse_id' => $warehouse->id, 'in_source_type' => self::SOURCE, 'in_source_id' => $job->id, 'received_on' => $date,
                'out_source_type' => null, 'out_source_id' => null, 'issued_on' => null, 'sold_to' => null,
                'remarks' => mb_substr(trim(((string) $sold->remarks).' '.__('service::field.abandoned_piece_note', ['no' => $job->document_no])), 0, 500),
            ])->save();

            return $sold;
        }

        $imei = trim((string) $job->imei1);
        $number = $imei !== '' ? $imei : trim((string) $job->serial_no);
        $isImei = $imei !== '' && ctype_digit($imei) && strlen($imei) === 15 && ! $used->usesSerialOnly();
        [$piece] = $this->serials->receive($used, [['no' => $number, 'no2' => $isImei && trim((string) $job->imei2) !== '' ? trim((string) $job->imei2) : null]], [
            'kind' => $isImei ? 'imei' : 'serial', 'item_condition' => SerialNumber::USED, 'grade_id' => $grade->id,
            'warehouse_id' => $warehouse->id, 'source_type' => self::SOURCE, 'source_id' => $job->id, 'received_on' => $date,
        ]);

        return $piece;
    }

    /** ⓘ উপরের পূর্ণ সংখ্যায় (ধনাত্মক) — bcmath-এ, float ছাড়া */
    private static function ceilUp(string $value): string
    {
        $whole = bcadd($value, '0', 0);

        return bccomp($value, $whole, 6) > 0 ? bcadd($whole, '1', 0) : $whole;
    }
}
