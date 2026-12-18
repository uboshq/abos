<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ ফাঁক ১১১ — বাইরের মেরামতকারীর কাছে পাঠানো কাজ (sublet); খরচ কাজের লাভ থেকে বাদ যায় ([[ServiceReports::profit()]])।
 * ⓘ পাঠানো/ফেরত [[JobSublets]] দিয়ে — কাজের সারিতে তালা দিয়ে।
 */
class JobSublet extends Model
{
    use HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'svc_job_sublets';

    protected $fillable = ['company_id', 'job_card_id', 'vendor_name', 'vendor_phone', 'work', 'cost', 'expected_on',
        'sent_at', 'returned_at', 'sent_by', 'received_by', 'voucher_id'];

    protected function casts(): array
    {
        return ['cost' => 'decimal:4', 'expected_on' => 'date', 'sent_at' => 'datetime', 'returned_at' => 'datetime'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(JobCard::class, 'job_card_id');
    }

    public function isBack(): bool
    {
        return $this->returned_at !== null;
    }

    public function isLate(): bool
    {
        return ! $this->isBack() && $this->expected_on !== null && $this->expected_on->lt(now()->startOfDay());
    }

    /** ⭐ ফাঁক ২০৭, ২০৮ — খরচের ভাউচার (খসড়া বা পাকা) */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Accounts\Models\Voucher::class, 'voucher_id');
    }
}
