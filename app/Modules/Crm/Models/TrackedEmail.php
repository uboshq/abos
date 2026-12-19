<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;
use App\Core\Concerns\ScopedToUserDealers;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** রেকর্ড থেকে পাঠানো একটা ১:১ মেইল — কখন খোলা, কতবার, কোন লিংকে ক্লিক ([[SalesEmails]], [[CampaignTracking]])। */
class TrackedEmail extends Model
{
    use ScopedToUserDealers;

    /**
     * ⓘ ডিলারের দেয়াল — গ্রাহক ছাড়া সারি (লিড বা কোম্পানির নিজের) কারও ডিলারের কাগজ নয়, তাই দেয়ালের ভিতরেও থাকে।
     *
     * @param  Builder<static>  $builder
     */
    public function applyDealerWall(Builder $builder, QueryBuilder $dealerIds): void
    {
        $column = $this->getTable().'.'.$this->dealerScopeColumn();
        $builder->where(fn (Builder $q) => $q->whereNull($column)->orWhereIn($column, $dealerIds));
    }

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
