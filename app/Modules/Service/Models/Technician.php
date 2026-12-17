<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ টেকনিশিয়ান — একজন ব্যবহারকারী, তাঁর দক্ষতা আর বেঞ্চ (সার্ভিস ম্যানেজমেন্ট S3, অংশ ৫)।
 * ⓘ শাখা ঐচ্ছিক — ফাঁকা মানে সব শাখার কাজ পান (কেন্দ্রীয় ওয়ার্কশপ)।
 */
class Technician extends Model
{
    use BelongsToCompany;

    // ⭐ হেডারের শাখা তালিকাও ছাঁকে ([[ListedInViewedBranch]]; Service পাতার ফাঁক, ১৮ ডিসেম্বর ২০২৬)
    use ListedInViewedBranch;
    use HasPublicId;
    use IsAudited;

    protected $table = 'svc_technicians';

    /** ⓘ দক্ষতা — যন্ত্রের ধরন আর কাজের ধরন (RepairDesk-এর "skills" তালিকার মতো) */
    public const SKILLS = ['phone', 'tablet', 'laptop', 'watch', 'board_level', 'screen', 'battery', 'water_damage', 'software'];

    protected $fillable = ['company_id', 'branch_id', 'user_id', 'skills', 'bench', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['skills' => 'array', 'is_active' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(JobCard::class);
    }

    public function name(): string
    {
        return (string) ($this->user?->name ?? '#'.$this->id);
    }
}
