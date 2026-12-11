<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\MasterData\Models\EmiPlan;
use App\Modules\MasterData\Models\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ কাউন্টারের একটা EMI-ভাগ — কোন বিল, কোন প্ল্যান, সেদিনের মেয়াদ আর হার, অঙ্ক, চার্জ, দুইটা ভাউচার (১২ ডিসেম্বর ২০২৬)।
 *
 * ⓘ মেয়াদ আর হার প্ল্যান থেকে নকল করে রাখা: প্ল্যানের হার পরে বদলালেও এই বিলের চার্জ যা কাটা হয়েছিল তা-ই থাকে।
 */
class CounterEmi extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'sal_counter_emis';

    protected $fillable = [
        'company_id', 'sales_invoice_id', 'emi_plan_id', 'payment_method_id', 'months', 'merchant_rate',
        'amount', 'charge', 'receipt_voucher_id', 'charge_voucher_id',
    ];

    protected function casts(): array
    {
        return [
            'months' => 'integer',
            'merchant_rate' => 'decimal:4',
            'amount' => 'decimal:4',
            'charge' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<SalesInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    /** @return BelongsTo<EmiPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(EmiPlan::class, 'emi_plan_id');
    }

    /** @return BelongsTo<PaymentMethod, $this> */
    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    /** @return BelongsTo<Voucher, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'receipt_voucher_id');
    }

    /** @return BelongsTo<Voucher, $this> */
    public function chargeVoucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'charge_voucher_id');
    }
}
