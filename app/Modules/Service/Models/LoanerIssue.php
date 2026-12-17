<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ S6 — লোনারের এক দেওয়া-ফেরা: কোন জবে, কবে, কত জামানত, কবে ফেরত, নষ্ট কি না */
class LoanerIssue extends Model
{
    use HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'svc_loaner_issues';

    protected $fillable = ['company_id', 'loaner_id', 'job_card_id', 'issued_at', 'deposit_amount', 'issued_by',
        'returned_at', 'return_note', 'damaged', 'received_by', 'money_account_id', 'deposit_voucher_id', 'settle_voucher_id'];

    protected function casts(): array
    {
        return ['issued_at' => 'datetime', 'returned_at' => 'datetime', 'deposit_amount' => 'decimal:4', 'damaged' => 'boolean'];
    }

    public function loaner(): BelongsTo
    {
        return $this->belongsTo(Loaner::class);
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
