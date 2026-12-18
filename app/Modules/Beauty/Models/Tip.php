<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ এক কর্মীর এক টিপ — বিক্রি নয়, ২১৫৮ কর্মীর প্রাপ্য টিপ (বিউটি B0; নমুনা ট্যাব ৫)।
 * ⓘ লেখে কেবল [[\App\Modules\Beauty\Services\BeautyCheckout]]; বেতনের সঙ্গে দেওয়ার পথ HR/কমিশনের (Service Mgt-এর ভাগ)।
 */
class Tip extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    protected $table = 'bw_tips';

    protected $fillable = [
        'company_id', 'branch_id', 'appointment_id', 'queue_ticket_id', 'professional_id', 'professional_name', 'amount',
        'sales_invoice_id', 'voucher_id', 'paid_ref', 'created_by',
    ];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }
}
