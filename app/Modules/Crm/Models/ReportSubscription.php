<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ CRM চতুর্থ ফাঁক ২৩ — একজনের নিজের জন্য একটা রাখা রিপোর্টের নিয়মিত খবর ([[ReportSubscriptions]]) */
class ReportSubscription extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const FREQUENCIES = ['daily', 'weekly', 'monthly'];

    protected $table = 'crm_report_subscriptions';

    protected $fillable = ['company_id', 'report_id', 'user_id', 'frequency', 'weekday', 'monthday', 'hour', 'is_active',
        'last_sent_on', 'last_count', 'last_total', 'stopped_because', 'failures'];

    protected function casts(): array
    {
        return ['weekday' => 'integer', 'monthday' => 'integer', 'hour' => 'integer', 'is_active' => 'boolean',
            'last_sent_on' => 'immutable_date', 'last_count' => 'integer', 'last_total' => 'decimal:2', 'failures' => 'integer'];
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(SavedReport::class, 'report_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
