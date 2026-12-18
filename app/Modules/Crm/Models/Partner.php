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
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ⭐ CRM তৃতীয় ফাঁক ২০ — একজন চ্যানেল পার্টনার (রিসেলার/এজেন্ট) আর তাঁর নিজের দরজা ([[PartnerDesk]]) */
class Partner extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ListedInViewedBranch;
    use ScopedToUserBranch;

    protected $table = 'crm_partners';

    protected $fillable = ['company_id', 'branch_id', 'name', 'contact_name', 'email', 'phone', 'door_hash', 'password',
        'invite_until', 'is_active', 'last_login_at', 'owner_user_id', 'created_by'];

    protected $hidden = ['door_hash', 'password'];

    protected function casts(): array
    {
        return ['invite_until' => 'datetime', 'last_login_at' => 'datetime', 'is_active' => 'boolean'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function registrations(): HasMany
    {
        return $this->hasMany(DealRegistration::class);
    }

    /** পাসওয়ার্ড বসানো বাকি আর আমন্ত্রণ এখনো খোলা */
    public function awaitsPassword(): bool
    {
        return $this->password === null && $this->invite_until !== null && $this->invite_until->isFuture();
    }
}
