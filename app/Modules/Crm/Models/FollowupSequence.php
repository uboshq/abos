<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ফলো-আপের একটা ধারা ([[FollowUps]])।
 */
class FollowupSequence extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_followup_sequences';

    protected $fillable = ['company_id', 'name', 'is_active'];

    /** ⓘ ডাটাবেজের ডিফল্টের মতো চালু — নইলে create()-এর ফেরত মডেলে null, আর start() তাকে 'বন্ধ' ভাবত (rt21v2) */
    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
