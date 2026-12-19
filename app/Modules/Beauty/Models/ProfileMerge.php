<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ দুটো প্রোফাইল এক করা — কোনটা রইল, কোনটা মিশল, কী কী সরল, কেন, কে ([[CustomerProfiles::merge()]])।
 * ⓘ মেশানো প্রোফাইল ফোনে খুঁজলে রেখে-দেওয়াটা আসে ([[CustomerByPhoneLookup]])।
 */
class ProfileMerge extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_profile_merges';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['moved' => 'array'];
    }
}
