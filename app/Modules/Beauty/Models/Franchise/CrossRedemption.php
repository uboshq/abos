<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\Franchise;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ বিউটি ফ্র্যাঞ্চাইজ — ক্রস-রিডেম্পশন: আমাদের বিক্রি করা অগ্রিম অন্য কোম্পানির দোকানে ব্যবহার, চুক্তির হারে তাদের পাওনা; মাসের বিবরণীতে বন্ধ। */
class CrossRedemption extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_cross_redemptions';

    protected $fillable = ['company_id', 'to_company_id', 'to_branch_id', 'kind', 'source_id', 'reference', 'value', 'rate_percent', 'payable', 'period', 'redeemed_at', 'statement_no', 'settled_at', 'created_by'];

    protected function casts(): array
    {
        return ['value' => 'decimal:4', 'rate_percent' => 'decimal:4', 'payable' => 'decimal:4', 'redeemed_at' => 'datetime', 'settled_at' => 'datetime'];
    }

    public const KINDS = ['package', 'gift', 'membership'];

    public function toCompany(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Company::class, 'to_company_id');
    }
}
