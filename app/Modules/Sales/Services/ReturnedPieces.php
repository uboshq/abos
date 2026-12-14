<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Engines\Audit\AuditEngine;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialIdentifier;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ ফেরতে কোন পিস ফিরল — IMEI/সিরিয়াল ধরে (কোঅর্ডিনেটর, POS তালিকার ৭, ১১ ডিসেম্বর ২০২৬)।
 *
 * ── ⛔ ধরা পড়েছে ──────────────────────────────────────────────────────
 * বিক্রি-ফেরত পিসের খাতা ছুঁতই না: ফোন তাকে ফিরত, মজুদ বাড়ত, কিন্তু পিস "বিক্রীত" থেকে যেত — আবার বেচা যেত না,
 * আর ওয়ারেন্টির দাবিতে ফেরত দেওয়া ফোনও "ক্রেতার কাছে" দেখাত।
 *
 * ── ⭐ নিয়ম ────────────────────────────────────────────────────────────
 * ১. যে বিলে এই পণ্যের পিস বেরিয়েছিল (কাউন্টার, [[PosService::issueSerials()]]), তার ফেরতে নম্বর বাধ্যতামূলক — যত পিস
 *    ফিরছে তত নম্বর, আর প্রতিটা **ঐ বিলেই বেচা** পিস। ⛔ অন্য বিলের, অন্য পণ্যের, বা এখনো তাকে থাকা পিস — মানা।
 * ২. যে বিলে পিস বেরোয়নি (অফিসের বিল, চালান — পিস ধরা হয়নি), সেখানে নম্বর লাগে না, আর দিলেও মানা: ঐ বিলের কোনো
 *    পিসই নেই, তাই যেকোনো নম্বর "অন্য" পিস।
 * ৩. পাকা হলে পিস `returned` — "ফেরত এসেছে, সিদ্ধান্ত বাকি" ([[SerialNumber::RETURNED]]); দেখে গুদামে
 *    ([[SerialNumberService::backToStock()]]) বা QC-তে ([[SerialNumberService::returnedToQc()]])। বাতিলে আবার `sold`।
 *
 * ⓘ এই সেবা মজুদ নাড়ে না — পরিমাণ [[SalesReturnService]]-এর [[StockService]] চলাচলে; এখানে কেবল পরিচয়।
 */
final class ReturnedPieces
{
    /**
     * খসড়ার সময় নম্বরগুলো যাচাই — পিসের নিজের নম্বরে (`serial_no`) ফেরত দেয়, IMEI-২ দিয়ে লিখলেও।
     *
     * @return list<string>
     */
    public function clean(Product $product, mixed $given, string $qty, ?int $billId): array
    {
        $numbers = $this->numbers($given);
        $billPieces = $billId === null ? 0 : $this->billPieces($billId, (int) $product->id)->count();

        // ⓘ বিলে এই পণ্যের পিস বেরোয়নি — নম্বর লাগে না; দিলে প্রথমটাই "অন্য বিলের"
        if ($billPieces === 0) {
            if ($numbers !== []) {
                throw ValidationException::withMessages(['lines' => __('sales::validation.return_piece_other_bill', ['no' => $numbers[0]])]);
            }

            return [];
        }

        if (bccomp($qty, (string) count($numbers), 4) !== 0) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.return_pieces_count', [
                'product' => $product->name(), 'need' => rtrim(rtrim($qty, '0'), '.'), 'got' => count($numbers),
            ])]);
        }

        // ⛔ একই ফোনের IMEI-১ আর IMEI-২ দুই নম্বর, কিন্তু পিস একটাই — দুবার গোনা মানা
        $out = [];

        foreach ($numbers as $no) {
            $own = (string) $this->soldOn($no, $product, (int) $billId, lock: false)->serial_no;

            if (in_array($own, $out, true)) {
                throw ValidationException::withMessages(['lines' => __('sales::validation.return_piece_twice', ['no' => $own])]);
            }

            $out[] = $own;
        }

        return $out;
    }

    /** পাকা হলো — প্রতিটা পিস `returned`, ফেরতের গুদামে; অডিটে `serial_returned` (তালাসহ আবার দেখা) */
    public function takeBack(SalesReturn $return): void
    {
        $return->loadMissing(['lines.product', 'lines.invoiceLine']);

        foreach ($return->lines as $line) {
            foreach ((array) ($line->serials ?? []) as $no) {
                $piece = $this->soldOn((string) $no, $line->product, (int) ($line->invoiceLine?->sales_invoice_id ?? $return->sales_invoice_id), lock: true);
                $piece->update(['status' => SerialNumber::RETURNED, 'warehouse_id' => $return->warehouse_id ?? $piece->warehouse_id]);
                app(AuditEngine::class)->recordAction($piece, 'serial_returned', $return->document_no);
            }
        }
    }

    /**
     * ফেরত বাতিল — পিস আবার `sold`। ⛔ পিস ইতিমধ্যে গুদামে/QC-তে গেছে বা আবার বিক্রি হয়েছে — বাতিল মানা: নাহলে একই ফোন
     *   দুইজন ক্রেতার নামে থাকত।
     */
    public function undo(SalesReturn $return): void
    {
        $return->loadMissing('lines');

        foreach ($return->lines as $line) {
            foreach ((array) ($line->serials ?? []) as $no) {
                $piece = SerialNumber::query()->numbered((string) $no)->lockForUpdate()->first();

                if ($piece === null || $piece->status !== SerialNumber::RETURNED) {
                    throw ValidationException::withMessages(['status' => __('sales::validation.return_piece_moved_on', ['no' => $no])]);
                }

                $piece->update(['status' => SerialNumber::SOLD]);
                app(AuditEngine::class)->recordAction($piece, 'serial_return_undone', $return->document_no);
            }
        }
    }

    /** ⛔ পিসটা এই পণ্যের, বিক্রীত, আর ঠিক এই বিলেই বেচা — নাহলে মানা */
    private function soldOn(string $no, Product $product, int $billId, bool $lock): SerialNumber
    {
        $query = SerialNumber::query()->numbered($no);
        $piece = ($lock ? $query->lockForUpdate() : $query)->first();

        if ($piece === null) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.return_piece_unknown', ['no' => $no])]);
        }

        if ((int) $piece->product_id !== (int) $product->id) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.return_piece_other_product', ['no' => $no])]);
        }

        if ($piece->status !== SerialNumber::SOLD) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.return_piece_not_sold', ['no' => $no])]);
        }

        if ($piece->out_source_type !== SalesInvoice::drillSourceType() || (int) $piece->out_source_id !== $billId) {
            throw ValidationException::withMessages(['lines' => __('sales::validation.return_piece_other_bill', ['no' => $no])]);
        }

        return $piece;
    }

    /** @return \Illuminate\Database\Eloquent\Builder<SerialNumber> */
    private function billPieces(int $billId, int $productId)
    {
        return SerialNumber::query()
            ->where('out_source_type', SalesInvoice::drillSourceType())
            ->where('out_source_id', $billId)
            ->where('product_id', $productId);
    }

    /**
     * ⓘ খালি বাদ, বড় হরফে ([[SerialIdentifier::normalise()]]); ⛔ একই নম্বর দুবার মানা।
     *
     * @return list<string>
     */
    private function numbers(mixed $given): array
    {
        // ⚠️ তালিকা, চাবি নয় — ১৫ অঙ্কের IMEI অ্যারের চাবি হলে PHP সেটাকে int বানাত
        $out = [];

        foreach (is_array($given) ? $given : [] as $no) {
            $no = SerialIdentifier::normalise((string) $no);

            if ($no === '') {
                continue;
            }

            if (in_array($no, $out, true)) {
                throw ValidationException::withMessages(['lines' => __('sales::validation.return_piece_twice', ['no' => $no])]);
            }

            $out[] = $no;
        }

        return $out;
    }
}
