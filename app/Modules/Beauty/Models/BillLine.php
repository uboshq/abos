<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Sales\Models\SalesInvoiceLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ বিউটি — বিলের একটা লাইন কোন কর্মীর (সেবা করলেন বা পণ্য বেচলেন) — [[BeautyCheckout]] লেখে, Commission-এর খাওয়ানো পড়ে।
 *
 * ⓘ সারি চেনে বিল + লাইনের ক্রম (line_no); লাইনের id কাউন্টার বিল নতুন করে লিখলে খালি হয় (nullOnDelete) — [[rebind()]] আবার বাঁধে।
 */
class BillLine extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const SERVICE = 'service';

    public const PRODUCT = 'product';

    protected $table = 'bw_bill_lines';

    protected $guarded = ['id', 'public_id', 'company_id'];

    /**
     * ⭐ লাইনের id হারানো সারি বিলের এখনকার লাইনে আবার বাঁধা — আগে একই ক্রম আর একই পণ্য, না মিললে একই পণ্যের প্রথম ফাঁকা লাইন
     *   (কাউন্টারে একটা লাইন বাদ দিলে ক্রম সরে যায়)। কিছুই না মিললে সারি খালিই থাকে (লাইনটা বিলে আর নেই)।
     * ⓘ বারবার ডাকা নিরাপদ (idempotent) — বাঁধা সারি ছোঁয় না। বিল নিশ্চিতের listener সবার আগে ডাকে
     *   ([[\App\Modules\Beauty\Listeners\RebindWhoDidItWhenTheBillIsConfirmed]]), আর যে কেউ পড়ার আগে নিজেও ডাকতে পারে
     *   (কমিশনের feed, রসিদ)।
     *
     * @return int কয়টা সারি বাঁধা হলো
     */
    public static function rebind(int $invoiceId): int
    {
        $loose = self::query()->where('sales_invoice_id', $invoiceId)->whereNull('sales_invoice_line_id')->orderBy('line_no')->orderBy('id')->get();
        if ($loose->isEmpty()) {
            return 0;
        }

        return DB::transaction(function () use ($invoiceId, $loose): int {
            $taken = self::query()->where('sales_invoice_id', $invoiceId)->whereNotNull('sales_invoice_line_id')->lockForUpdate()->pluck('sales_invoice_line_id')->map(fn ($id) => (int) $id)->all();
            $lines = SalesInvoiceLine::query()->where('sales_invoice_id', $invoiceId)->orderBy('line_no')->orderBy('id')->get(['id', 'product_id', 'line_no'])
                ->reject(fn ($l) => in_array((int) $l->id, $taken, true))->values();
            $n = 0;
            foreach ($loose as $row) {
                $match = $lines->first(fn ($l) => (int) $l->line_no === (int) $row->line_no && (int) $l->product_id === (int) $row->product_id)
                    ?? $lines->first(fn ($l) => (int) $l->product_id === (int) $row->product_id);
                if ($match === null) {
                    continue;
                }
                $lines = $lines->reject(fn ($l) => (int) $l->id === (int) $match->id)->values();
                // ⓘ নতুন ক্রম অন্য খালি সারির সাথে ঠোকাঠুকি না করে — আগে সরিয়ে রাখা, তারপর বসানো
                self::query()->where('sales_invoice_id', $invoiceId)->where('line_no', $match->line_no)->whereKeyNot($row->id)->whereNull('sales_invoice_line_id')
                    ->update(['line_no' => null]);
                $row->forceFill(['sales_invoice_line_id' => (int) $match->id, 'line_no' => (int) $match->line_no])->save();
                $n++;
            }

            return $n;
        });
    }
}
