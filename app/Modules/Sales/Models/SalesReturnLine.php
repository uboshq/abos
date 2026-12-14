<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Inventory\Concerns\HasEnteredPack;
use App\Modules\Inventory\Models\Batch;
use App\Modules\Inventory\Models\Product;
use App\Modules\MasterData\Models\ReasonCode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ফেরতের একটা লাইন — কোন পণ্য, কতটা, আর সেটা আবার বিক্রি করা যাবে কি না।
 *
 * @property numeric-string|null $entered_qty   ⓘ HasEnteredPack পড়ে (decimal:4)
 * @property int|null $entered_unit_id
 */
class SalesReturnLine extends Model
{
    use BelongsToCompany;
    use HasEnteredPack;
    use HasPublicId;
    use IsAudited;

    protected $table = 'sal_return_lines';

    protected $fillable = [
        'company_id', 'sales_return_id', 'product_id', 'sales_invoice_line_id',
        'qty', 'entered_qty', 'entered_unit_id',
        'rate', 'tax', 'amount', 'to_hold', 'line_no',

        /*
         * ⭐ NEXUS §২৪ — লাইনের নিজের কারণ, নোট আর লট।
         * ⚠️ তালিকায় না থাকলে সেবা পাঠালেও Eloquent নীরবে ফেলে দিত।
         */
        'reason_code_id', 'reason_note', 'batch_id',

        // ⭐ ফ্রি বা উপহারের মাল — ফ্রি ভাণ্ডারে ফেরে, শূন্য দামে (২৭ সেপ্টেম্বর ২০২৬)
        'free_qty',

        // ⭐ কোন পিস ফিরল — IMEI/সিরিয়াল, বিলের সারিতে বেচা পিসই ([[ReturnedPieces]], ১১ ডিসেম্বর ২০২৬)
        'serials',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'decimal:4',
            'free_qty' => 'decimal:4',
            'entered_qty' => 'decimal:4',
            'rate' => 'decimal:4',
            'tax' => 'decimal:4',
            'amount' => 'decimal:4',
            'to_hold' => 'boolean',
            'serials' => 'array',
        ];
    }

    /** @return BelongsTo<SalesReturn, $this> */
    public function return(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class, 'sales_return_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * লাইনের নিজের কারণ — খালি মানে হেডারেরটাই।
     *
     * @return BelongsTo<ReasonCode, $this>
     */
    public function reasonCode(): BelongsTo
    {
        return $this->belongsTo(ReasonCode::class, 'reason_code_id');
    }

    /**
     * কোন লটের মাল ফিরল — মেয়াদোত্তীর্ণ মালে সরবরাহকারীর দাবি আর রিকল এটা ধরেই।
     *
     * @return BelongsTo<Batch, $this>
     */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** @return BelongsTo<SalesInvoiceLine, $this> */
    public function invoiceLine(): BelongsTo
    {
        return $this->belongsTo(SalesInvoiceLine::class, 'sales_invoice_line_id');
    }
}
