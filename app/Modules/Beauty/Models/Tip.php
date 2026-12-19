<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Builder;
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
        'sales_invoice_id', 'voucher_id', 'money_account_id', 'tip_ref', 'paid_ref', 'created_by', 'posted_on', 'post_failed_reason',
    ];

    /**
     * ⛔ টিপ খাতায় বসে বিল নিশ্চিত হলে (voucher_id) — তার আগে ধরে রাখা বিলের টিপ কমিশন, পুল আর "আমার দিন"-এ গোনা নয়
     *   (ক্যাশিয়ার বিলটা ফেলে দিলে সে টিপ কখনো আসেনি)। Tab3-এর review, ১৯ ডিসেম্বর ২০২৬।
     */
    protected static function booted(): void
    {
        static::addGlobalScope('posted', fn (Builder $q) => $q->whereNotNull($q->getModel()->getTable().'.voucher_id'));
    }

    /** @return Builder<static> খাতায় না-বসা টিপসহ (চেকআউট, নিশ্চিতের কাজ, রসিদ) */
    public static function unposted(): Builder
    {
        return static::query()->withoutGlobalScope('posted')->withoutGlobalScope('user-branch');
    }

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'posted_on' => 'date'];
    }
}
