<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * জেতা চুক্তির এক ছোঁয়ার ভাগ — এক ধরনের (first / last / linear) হিসাবে ([[Attributions]])।
 */
class Attribution extends Model
{
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_attributions';

    public $timestamps = false;

    protected $fillable = ['company_id', 'won_deal_id', 'model', 'touch_type', 'touch_id', 'source_key', 'touched_at', 'share', 'amount'];

    protected function casts(): array
    {
        return ['touched_at' => 'datetime', 'amount' => 'decimal:2', 'share' => 'decimal:4'];
    }
}
