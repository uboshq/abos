<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\ScopedToUserDealers;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * হাতে বাছা ভাগের একজন গ্রাহক।
 */
class SegmentMember extends Model
{
    use ScopedToUserDealers;
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_segment_members';

    protected $fillable = ['company_id', 'segment_id', 'customer_id'];
}
