<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/** কোন কাজ ক্যালেন্ডারের কোন ঘটনা ([[CalendarSync]]) — আর শেষ যা পাঠানো হয়েছিল তার ছাপ */
class CalendarEvent extends Model
{
    use BelongsToCompany;
    use HasPublicId;

    protected $table = 'crm_calendar_events';

    protected $fillable = ['company_id', 'link_id', 'activity_id', 'external_id', 'pushed_hash'];
}
