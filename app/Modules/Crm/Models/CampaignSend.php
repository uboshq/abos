<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\ScopedToUserDealers;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * প্রচারণার একজন প্রাপক — পাঠানো, নাকি কেন বাদ (সম্মতি নেই, ঠিকানা নেই)। প্রতি জনে একবারই।
 */
class CampaignSend extends Model
{
    use ScopedToUserDealers;
    use BelongsToCompany;
    use IsAudited;
    use HasPublicId;

    protected $table = 'crm_campaign_sends';

    public $timestamps = false;

    protected $fillable = ['company_id', 'campaign_id', 'customer_id', 'variant', 'address', 'status', 'skip_reason', 'sms_outbox_id', 'track_token', 'opened_at', 'open_count', 'clicked_at', 'click_count', 'at'];

    /* ⛔ বাইরের লিংকের চাবি — JSON-এ নয় */
    protected $hidden = ['track_token'];

    protected function casts(): array
    {
        return ['at' => 'datetime', 'opened_at' => 'datetime', 'clicked_at' => 'datetime', 'open_count' => 'integer', 'click_count' => 'integer'];
    }

    /** ⛔ বাইরের লিংকের চাবি অডিটে নয় — AuditEngine $hidden মানে না */
    public function auditIgnores(): array
    {
        return ['track_token'];
    }
}
