<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ⭐ CRM তৃতীয় ফাঁক ১৮ — সম্মতি দেওয়া একজন ওয়েবসাইট-দর্শক ([[SiteTracker]]); চাবি কেবল sha256 */
class SiteVisitor extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    protected $table = 'crm_site_visitors';

    protected $fillable = ['company_id', 'branch_id', 'widget_id', 'key_hash', 'consented_at', 'consent_text', 'conversation_id', 'first_seen_at', 'last_seen_at', 'views'];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return ['consented_at' => 'datetime', 'first_seen_at' => 'datetime', 'last_seen_at' => 'datetime', 'views' => 'integer'];
    }

    public function widget(): BelongsTo
    {
        return $this->belongsTo(ChatWidget::class, 'widget_id');
    }

    public function pages(): HasMany
    {
        return $this->hasMany(SiteView::class, 'visitor_id');
    }
}
