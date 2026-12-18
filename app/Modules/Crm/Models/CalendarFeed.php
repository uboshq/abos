<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/**
 * একজনের "আমার দিন"-এর iCal লিংক ([[CalendarFeeds]]) — চাবি কেবল sha256-এ।
 */
class CalendarFeed extends Model
{
    use BelongsToCompany;
    use HasPublicId;

    protected $table = 'crm_calendar_feeds';

    protected $fillable = ['company_id', 'user_id', 'token_hash', 'last_read_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return ['last_read_at' => 'datetime'];
    }
}
