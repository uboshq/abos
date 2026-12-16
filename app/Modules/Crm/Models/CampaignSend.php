<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * প্রচারণার একজন প্রাপক — পাঠানো, নাকি কেন বাদ (সম্মতি নেই, ঠিকানা নেই)। প্রতি জনে একবারই।
 */
class CampaignSend extends Model
{
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'crm_campaign_sends';

    public $timestamps = false;

    protected $fillable = ['company_id', 'campaign_id', 'customer_id', 'variant', 'address', 'status', 'skip_reason', 'sms_outbox_id', 'at'];

    protected function casts(): array
    {
        return ['at' => 'datetime'];
    }
}
