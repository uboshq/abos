<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ সার্ভিসের ফাঁক ১৩৩ — এক টেকনিশিয়ানকে এক সময়ের কমিশন দেওয়ার চিহ্ন ([[CommissionPayouts]])।
 *   ⓘ এটা খাতায় কিছু লেখে না — টাকা দেওয়া হয় হিসাবের ভাউচারে; এখানে কেবল কোন কাজগুলোর কমিশন মিটল।
 */
class CommissionPayout extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_commission_payouts';

    protected $fillable = ['company_id', 'technician_id', 'period_from', 'period_to', 'jobs', 'amount', 'note', 'paid_by', 'paid_at', 'voucher_id', 'branch_id'];

    protected function casts(): array
    {
        return ['period_from' => 'date', 'period_to' => 'date', 'amount' => 'decimal:4', 'jobs' => 'integer', 'paid_at' => 'datetime'];
    }

    /** @return BelongsTo<Technician, $this> */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    /** @return BelongsTo<User, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /** ⭐ ফাঁক ২০৭, ২০৮ — খরচের ভাউচার (খসড়া বা পাকা) */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Accounts\Models\Voucher::class, 'voucher_id');
    }
}
