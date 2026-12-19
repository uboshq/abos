<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** কোন কাজ ক্যালেন্ডারের কোন ঘটনা ([[CalendarSync]]) — আর শেষ যা পাঠানো হয়েছিল তার ছাপ */
class CalendarEvent extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** ⓘ গোপন বা যন্ত্রের হিসাবের ঘর অডিটে যায় না — চাবি/হ্যাশ ছায়ায় থাকলে ফাঁস, আর সময়-ছাপ প্রতিবার বদলায় */
    public function auditIgnores(): array
    {
        return ['pushed_hash'];
    }

    protected $table = 'crm_calendar_events';

    protected $fillable = ['company_id', 'link_id', 'activity_id', 'external_id', 'pushed_hash'];
}
