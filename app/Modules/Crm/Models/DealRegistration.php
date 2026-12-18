<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ CRM তৃতীয় ফাঁক ২০ — পার্টনারের আনা একটা সম্ভাব্য বিক্রি; অনুমোদনে লিড আর সুরক্ষা ([[PartnerDesk]]) */
class DealRegistration extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ListedInViewedBranch;
    use ScopedToUserBranch;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const STATUSES = [self::PENDING, self::APPROVED, self::REJECTED];

    /** অনুমোদনের পরে পার্টনারের সুরক্ষা — এই সময়ে একই ক্রেতা অন্য পার্টনারের নামে যায় না */
    public const PROTECTED_DAYS = 90;

    protected $table = 'crm_deal_registrations';

    protected $fillable = ['company_id', 'branch_id', 'partner_id', 'prospect', 'contact_person', 'phone', 'phone_digits', 'email',
        'expected_value', 'expected_close', 'notes', 'status', 'clash', 'decided_by', 'decided_at', 'decision_note',
        'protected_until', 'lead_id'];

    protected function casts(): array
    {
        return ['expected_value' => 'decimal:2', 'expected_close' => 'date', 'decided_at' => 'datetime', 'protected_until' => 'date'];
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Partner::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** ব্যাজের আসল রং */
    public function tone(): string
    {
        return match ($this->status) {
            self::APPROVED => 'success',
            self::REJECTED => 'danger',
            default => 'pending',
        };
    }
}
