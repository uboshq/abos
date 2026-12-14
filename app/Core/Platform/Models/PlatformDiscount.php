<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * ⭐ বিশেষ ছাড় — কোম্পানি ধরে, মেয়াদসহ (মালিক, ১৫ ডিসেম্বর ২০২৬: "কাউকে কতদিন কতক্ষণের জন্য কিভাবে ডিসকাউন্টটা দেওয়া হবে")।
 * ⓘ শতাংশ বা টাকা; `ends_on` খালি = তোলা না পর্যন্ত। ⛔ মোছা নয় — তোলা (revoked), কারণসহ; ইতিহাস থাকে।
 */
final class PlatformDiscount extends Model
{
    use HasPublicId;
    use IsAudited;

    public const PERCENT = 'percent';

    public const AMOUNT = 'amount';

    protected $table = 'platform_discounts';

    protected $fillable = ['company_id', 'kind', 'value', 'starts_on', 'ends_on', 'reason', 'created_by'];

    protected function casts(): array
    {
        return ['value' => 'decimal:2', 'starts_on' => 'date', 'ends_on' => 'date', 'revoked_at' => 'datetime'];
    }

    /** ⓘ এই দিনে চালু কি না — তোলা নয়, শুরু হয়েছে, শেষ হয়নি */
    public function activeOn(Carbon $day): bool
    {
        return $this->revoked_at === null
            && $this->starts_on->lte($day)
            && ($this->ends_on === null || $this->ends_on->gte($day));
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function auditCompanyId(): ?int
    {
        return (int) $this->company_id;
    }

    public function auditBranchId(): ?int
    {
        return null;
    }
}
