<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * একজনের "আমার দিন"-এর iCal লিংক ([[CalendarFeeds]]) — চাবি কেবল sha256-এ।
 */
class CalendarFeed extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** ⓘ গোপন বা যন্ত্রের হিসাবের ঘর অডিটে যায় না — চাবি/হ্যাশ ছায়ায় থাকলে ফাঁস, আর সময়-ছাপ প্রতিবার বদলায় */
    public function auditIgnores(): array
    {
        return ['token_hash', 'last_read_at'];
    }

    protected $table = 'crm_calendar_feeds';

    protected $fillable = ['company_id', 'user_id', 'token_hash', 'last_read_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_read_at' => 'datetime'];
    }
}
