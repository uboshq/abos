<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Services;

use App\Core\Engines\Audit\AuditEngine;
use App\Core\Engines\NumberSeries\NumberSeriesEngine;
use App\Core\Support\Actor;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\RmaCase;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\Warehouse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ ওয়ারেন্টি-দাবি (RMA) — IMEI ধরে খোলা থেকে বন্ধ পর্যন্ত (কোঅর্ডিনেটর, POS warranty/RMA, ১২ ডিসেম্বর ২০২৬)।
 *
 * ── নিয়ম ─────────────────────────────────────────────────────────────
 * ১. খোলা যায় কেবল **বিক্রীত** পিসে (`sold`) — গুদামের, ফেরত-আসা বা আগে থেকেই দাবিতে থাকা পিসে নয়;
 *    এক পিসে একসাথে একটাই খোলা দাবি।
 * ২. "ওয়ারেন্টির মধ্যে কি না" খোলার দিনে পিসের `warranty_to` দেখে নিজে বসে ([[SerialNumber::underWarranty()]]) —
 *    নতুন মালে বিক্রির দিন + পণ্যের দিন বা কাউন্টারের মাস, পুরনো মালে + QC-র দোকানের দিন ([[SerialNumberService::issue()]])।
 *    ⓘ বাইরের দাবিও খোলা যায় (দোকান টাকা নিয়ে সারায়), কেবল চিহ্নটা "না" থাকে।
 * ৩. পিস দাবির পুরো সময় `in_rma` — ⛔ বেচা যায় না ([[SerialNumberService::issue()]] কেবল `in_stock` ছাড়ে)।
 * ৪. ধাপ এগোয় কেবল এভাবে: received → sent_out → back; received/back → returned | replaced। উল্টো বা লাফ মানা।
 * ৫. returned: পিস আবার `sold`, একই গ্রাহক, একই ওয়ারেন্টি।
 *    replaced: **একই পণ্যের**, দাবির গুদামের `in_stock` পিস গ্রাহকের নামে `sold` — ওয়ারেন্টি পুরনোটার বাকি মেয়াদ
 *    (নতুন ঘড়ি নয়; বিশ্বের প্রচলিত নিয়ম); পুরনো পিস দোকানে `returned` (দেখে গুদামে বা QC-তে)।
 *    মজুদে দুইটা চলাচল — পুরনোটা ঢুকল, নতুনটা বেরোল — একই পণ্য, একই গুদাম, তাই পরিমাণ আর দাম অপরিবর্তিত।
 *
 * ⓘ টাকা বা খাতার কোনো লেখা নেই — দাবি টাকা নাড়ে না। প্রতিটা ধাপ অডিটে।
 */
final class RmaService
{
    public const SOURCE = 'rma_case';

    public function __construct(
        private readonly NumberSeriesEngine $numbers,
        private readonly StockService $stock,
    ) {}

    /**
     * @param  array{problem?: mixed, received_on?: mixed, warehouse_id?: mixed, customer_phone?: mixed}  $data
     */
    public function open(string $number, array $data): RmaCase
    {
        $problem = trim((string) ($data['problem'] ?? ''));

        if ($problem === '') {
            throw ValidationException::withMessages(['problem' => __('inventory::validation.rma_problem_needed')]);
        }

        $receivedOn = Carbon::parse($data['received_on'] ?? today())->startOfDay();

        if ($receivedOn->gt(today())) {
            throw ValidationException::withMessages(['received_on' => __('inventory::validation.rma_future_date')]);
        }

        $warehouse = $this->warehouse($data['warehouse_id'] ?? null);

        return DB::transaction(function () use ($number, $problem, $receivedOn, $warehouse, $data) {
            $piece = SerialNumber::query()->numbered($number)->lockForUpdate()->first();

            if ($piece === null) {
                throw ValidationException::withMessages(['serial' => __('inventory::validation.serial_unknown', ['no' => $number])]);
            }

            if (RmaCase::query()->where('serial_number_id', $piece->id)->whereIn('status', RmaCase::OPEN)->exists()) {
                throw ValidationException::withMessages(['serial' => __('inventory::validation.rma_already_open', ['no' => $piece->serial_no])]);
            }

            if ($piece->status !== SerialNumber::SOLD) {
                throw ValidationException::withMessages(['serial' => __('inventory::validation.rma_not_sold', ['no' => $piece->serial_no])]);
            }

            if ($piece->issued_on !== null && $receivedOn->lt($piece->issued_on)) {
                throw ValidationException::withMessages(['received_on' => __('inventory::validation.rma_before_sale')]);
            }

            $case = RmaCase::create([
                'case_no' => $this->numbers->next('RMA', $warehouse->branch_id, $receivedOn),
                'serial_number_id' => $piece->id,
                'product_id' => $piece->product_id,
                'warehouse_id' => $warehouse->id,
                'customer_name' => $piece->sold_to,
                'customer_phone' => filled($data['customer_phone'] ?? null) ? trim((string) $data['customer_phone']) : null,
                'sale_source_type' => $piece->out_source_type,
                'sale_source_id' => $piece->out_source_id,
                'sold_on' => $piece->issued_on,
                'problem' => $problem,
                'received_on' => $receivedOn->toDateString(),
                'warranty_to' => $piece->warranty_to,
                'within_warranty' => $piece->underWarranty($receivedOn),
                'status' => RmaCase::RECEIVED,
                'created_by' => Actor::userId(),
            ]);

            $piece->update(['status' => SerialNumber::IN_RMA, 'warehouse_id' => $warehouse->id]);
            app(AuditEngine::class)->recordAction($piece, 'serial_rma_received', $case->case_no);

            return $case->fresh();
        });
    }

    /** received → sent_out: কোম্পানির সার্ভিসে বা সরবরাহকারীর কাছে */
    public function sendOut(RmaCase $case, string $kind, string $to, mixed $on = null): RmaCase
    {
        if (! in_array($kind, RmaCase::SENT_TO, true)) {
            throw ValidationException::withMessages(['sent_to_kind' => __('inventory::validation.rma_sent_to_kind')]);
        }

        $to = trim($to);

        if ($to === '') {
            throw ValidationException::withMessages(['sent_to_name' => __('inventory::validation.rma_sent_to_name')]);
        }

        return $this->step($case, [RmaCase::RECEIVED], RmaCase::SENT_OUT, 'rma_sent_out', function (RmaCase $locked, Carbon $date) use ($kind, $to) {
            $this->notBefore($date, $locked->received_on);
            $locked->update(['status' => RmaCase::SENT_OUT, 'sent_to_kind' => $kind, 'sent_to_name' => $to, 'sent_on' => $date->toDateString()]);
        }, $on);
    }

    /** sent_out → back: সার্ভিস থেকে ফিরল */
    public function back(RmaCase $case, ?string $note = null, mixed $on = null): RmaCase
    {
        return $this->step($case, [RmaCase::SENT_OUT], RmaCase::BACK, 'rma_back', function (RmaCase $locked, Carbon $date) use ($note) {
            $this->notBefore($date, $locked->sent_on);
            $locked->update(['status' => RmaCase::BACK, 'back_on' => $date->toDateString(), 'back_note' => filled($note) ? trim((string) $note) : null]);
        }, $on);
    }

    /** received/back → returned: গ্রাহককে পিসটাই ফেরত — আবার `sold` */
    public function returnToCustomer(RmaCase $case, mixed $on = null): RmaCase
    {
        return $this->step($case, [RmaCase::RECEIVED, RmaCase::BACK], RmaCase::RETURNED, 'rma_returned', function (RmaCase $locked, Carbon $date) {
            $this->notBefore($date, $locked->back_on ?? $locked->received_on);
            $piece = $this->lockedPiece($locked);
            $piece->update(['status' => SerialNumber::SOLD]);
            app(AuditEngine::class)->recordAction($piece, 'serial_rma_returned', $locked->case_no);
            $locked->update(['status' => RmaCase::RETURNED, 'closed_on' => $date->toDateString()]);
        }, $on);
    }

    /** received/back → replaced: একই পণ্যের আরেকটা পিস গ্রাহককে; পুরনোটা দোকানে `returned` */
    public function replace(RmaCase $case, string $newNumber, mixed $on = null): RmaCase
    {
        return $this->step($case, [RmaCase::RECEIVED, RmaCase::BACK], RmaCase::REPLACED, 'rma_replaced', function (RmaCase $locked, Carbon $date) use ($newNumber) {
            $this->notBefore($date, $locked->back_on ?? $locked->received_on);
            $old = $this->lockedPiece($locked);
            $new = SerialNumber::query()->numbered($newNumber)->lockForUpdate()->first();

            if ($new === null) {
                throw ValidationException::withMessages(['replacement' => __('inventory::validation.serial_unknown', ['no' => $newNumber])]);
            }

            if ((int) $new->product_id !== (int) $locked->product_id) {
                throw ValidationException::withMessages(['replacement' => __('inventory::validation.rma_other_product', ['no' => $new->serial_no])]);
            }

            if ($new->status !== SerialNumber::IN_STOCK) {
                throw ValidationException::withMessages(['replacement' => __('inventory::validation.rma_replacement_not_in_stock', ['no' => $new->serial_no])]);
            }

            if ($new->warehouse_id !== null && (int) $new->warehouse_id !== (int) $locked->warehouse_id) {
                throw ValidationException::withMessages(['replacement' => __('inventory::validation.serial_other_warehouse', ['no' => $new->serial_no])]);
            }

            $warehouse = Warehouse::query()->findOrFail($locked->warehouse_id);
            // ⓘ পণ্য নিজের মডেলে — সম্পর্ক ধরে আনলে PHPStan L5 "Model given" দেখত (StockService::move() Product চায়; poswar2 L5, 12 Dec 2026)
            $product = Product::query()->findOrFail($locked->product_id);

            // ⓘ আগে পুরনোটা ঢোকে, তারপর নতুনটা বেরোয় — একই পণ্য, একই গুদাম: পরিমাণ আর দাম অপরিবর্তিত
            $this->stock->move($product, $warehouse, self::SOURCE, $locked->id, floor: '1', date: $date,
                documentNo: $locked->case_no, narration: $old->serial_no, batch: $this->batch($old));
            $this->stock->move($product, $warehouse, self::SOURCE, $locked->id, floor: '-1', date: $date,
                documentNo: $locked->case_no, narration: $new->serial_no, batch: $this->batch($new));

            $new->update([
                'status' => SerialNumber::SOLD,
                'out_source_type' => self::SOURCE,
                'out_source_id' => $locked->id,
                'issued_on' => $date->toDateString(),
                'sold_to' => $old->sold_to,
                // ⭐ পুরনোটার বাকি মেয়াদ — বদলে নতুন ঘড়ি শুরু হয় না
                'warranty_from' => $old->warranty_to !== null ? $date->toDateString() : null,
                'warranty_to' => $old->warranty_to,
            ]);
            $old->update(['status' => SerialNumber::RETURNED, 'warehouse_id' => $warehouse->id]);

            app(AuditEngine::class)->recordAction($new, 'serial_rma_replacement', $locked->case_no);
            app(AuditEngine::class)->recordAction($old, 'serial_rma_replaced', $locked->case_no);

            $locked->update(['status' => RmaCase::REPLACED, 'closed_on' => $date->toDateString(), 'replacement_serial_id' => $new->id]);
        }, $on);
    }

    /**
     * একটা ধাপ — তালাসহ পড়া, ধাপের নিয়ম, অডিট।
     *
     * @param  list<string>  $from
     * @param  callable(RmaCase, Carbon): void  $work
     */
    private function step(RmaCase $case, array $from, string $to, string $action, callable $work, mixed $on): RmaCase
    {
        $date = Carbon::parse($on ?? today())->startOfDay();

        if ($date->gt(today())) {
            throw ValidationException::withMessages(['date' => __('inventory::validation.rma_future_date')]);
        }

        return DB::transaction(function () use ($case, $from, $to, $action, $work, $date) {
            $locked = RmaCase::query()->whereKey($case->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->status, $from, true)) {
                throw ValidationException::withMessages(['status' => __('inventory::validation.rma_wrong_step', [
                    'no' => $locked->case_no,
                    'now' => __('inventory::status.rma_'.$locked->status),
                    'to' => __('inventory::status.rma_'.$to),
                ])]);
            }

            $work($locked, $date);
            app(AuditEngine::class)->recordAction($locked, $action);

            return $locked->fresh();
        });
    }

    private function notBefore(Carbon $date, ?Carbon $earlier): void
    {
        if ($earlier !== null && $date->lt($earlier->copy()->startOfDay())) {
            throw ValidationException::withMessages(['date' => __('inventory::validation.rma_date_before_step')]);
        }
    }

    private function lockedPiece(RmaCase $case): SerialNumber
    {
        $piece = SerialNumber::query()->whereKey($case->serial_number_id)->lockForUpdate()->firstOrFail();

        if ($piece->status !== SerialNumber::IN_RMA) {
            throw ValidationException::withMessages(['serial' => __('inventory::validation.rma_piece_moved', ['no' => $piece->serial_no])]);
        }

        return $piece;
    }

    private function batch(SerialNumber $piece): ?Batch
    {
        return $piece->batch_id === null ? null : Batch::query()->find($piece->batch_id);
    }

    /** ⛔ এই মানুষের নাগালের গুদাম ছাড়া নয় — অন্য শাখার গুদাম "নেই" */
    private function warehouse(mixed $id): Warehouse
    {
        $warehouse = is_numeric($id) ? Warehouse::query()->find((int) $id) : null;

        if ($warehouse === null) {
            throw ValidationException::withMessages(['warehouse_id' => __('inventory::validation.rma_warehouse_needed')]);
        }

        return $warehouse;
    }
}
