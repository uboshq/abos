<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** রেকর্ড থেকে পাঠানো একটা ১:১ মেইল — কখন খোলা, কতবার, কোন লিংকে ক্লিক ([[SalesEmails]], [[CampaignTracking]])। */
class TrackedEmail extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'crm_tracked_emails';

    protected $fillable = ['company_id', 'user_id', 'lead_id', 'customer_id', 'opportunity_id', 'template_id', 'to_email', 'subject', 'body',
        'message_id', 'track_token', 'sent_at', 'opened_at', 'open_count', 'clicked_at', 'click_count', 'last_clicked_url'];

    protected $hidden = ['track_token'];

    protected $casts = ['sent_at' => 'datetime', 'opened_at' => 'datetime', 'clicked_at' => 'datetime', 'open_count' => 'integer', 'click_count' => 'integer'];

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
