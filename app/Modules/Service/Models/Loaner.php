<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\Branch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ⭐ S6 — দোকানের লোনার যন্ত্র (মেরামতের সময় গ্রাহককে ধার) */
class Loaner extends Model
{
    use BelongsToCompany;

    // ⭐ হেডারের শাখা তালিকাও ছাঁকে ([[ListedInViewedBranch]]; Service পাতার ফাঁক, ১৮ ডিসেম্বর ২০২৬)
    use ListedInViewedBranch;
    // ⭐ শাখার দেয়াল — তালিকায় ছাঁকাই যথেষ্ট ছিল না, সরাসরি ঠিকানায় অন্য শাখার কাগজ খুলত (২২ ডিসেম্বর ২০২৬)
    use ScopedToUserBranch;
    use HasPublicId;
    use IsAudited;

    public const AVAILABLE = 'available';

    public const OUT = 'out';

    public const RETIRED = 'retired';

    public const STATES = [self::AVAILABLE, self::OUT, self::RETIRED];

    protected $table = 'svc_loaners';

    protected $fillable = ['company_id', 'branch_id', 'name', 'imei', 'condition_note', 'status', 'deposit_amount', 'created_by'];

    protected function casts(): array
    {
        return ['deposit_amount' => 'decimal:4'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function issues(): HasMany
    {
        return $this->hasMany(LoanerIssue::class);
    }

    public function current(): ?LoanerIssue
    {
        return $this->issues()->whereNull('returned_at')->latest('issued_at')->first();
    }
}
