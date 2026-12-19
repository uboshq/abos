<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * একজনের Google বা Outlook ক্যালেন্ডারের জোড়া ([[CalendarSync]]) — ⛔ টোকেন এনক্রিপ্ট করা, কখনো পর্দায় বা লগে নয়।
 */
class CalendarLink extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** ⓘ গোপন বা যন্ত্রের হিসাবের ঘর অডিটে যায় না — চাবি/হ্যাশ ছায়ায় থাকলে ফাঁস, আর সময়-ছাপ প্রতিবার বদলায় */
    public function auditIgnores(): array
    {
        return ['credentials', 'last_synced_at', 'last_pulled_at', 'last_error'];
    }

    protected $table = 'crm_calendar_links';

    protected $fillable = ['company_id', 'user_id', 'provider', 'calendar_id', 'credentials', 'enabled', 'last_synced_at', 'last_pulled_at', 'last_error'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['credentials' => 'encrypted:array', 'enabled' => 'boolean', 'last_synced_at' => 'datetime', 'last_pulled_at' => 'datetime'];
    }
}
