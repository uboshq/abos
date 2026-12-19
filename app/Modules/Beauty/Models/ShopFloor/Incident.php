<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models\ShopFloor;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Models\User;
use App\Modules\Beauty\Models\Professional;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ বিউটি — ঘটনার খাতা: দুর্ঘটনা, অভিযোগ, ক্ষতি; কী করা হলো, কে বন্ধ করলেন (সময় UTC-তে, শাখার দেয়ালের ভেতরে) */
class Incident extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    public const KINDS = ['accident', 'complaint', 'damage', 'other'];

    public const SEVERITIES = ['low', 'medium', 'high'];

    protected $table = 'bw_incidents';

    protected $fillable = ['company_id', 'branch_id', 'kind', 'severity', 'occurred_at', 'customer_id', 'professional_id', 'summary', 'action_taken',
        'state', 'reported_by', 'closed_by', 'closed_at'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Professional, $this> */
    public function professional(): BelongsTo
    {
        return $this->belongsTo(Professional::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }
}
