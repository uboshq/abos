<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** ⭐ সাপোর্ট টিকিট — কোম্পানি লেখে, প্ল্যাটফর্ম উত্তর দেয়; প্রথম উত্তরের সময় ধরে রাখা (SLA) */
final class PlatformTicket extends Model
{
    use \App\Core\Concerns\IsAudited;

    public const CATEGORIES = ['question', 'problem', 'billing', 'request'];

    public const PRIORITIES = ['low', 'normal', 'high', 'urgent'];

    public const STATUSES = ['open', 'answered', 'waiting', 'closed'];

    protected $fillable = ['number', 'company_id', 'opened_by', 'subject', 'category', 'priority', 'status', 'assigned_to', 'first_reply_at', 'closed_at'];

    protected function casts(): array
    {
        return ['first_reply_at' => 'datetime', 'closed_at' => 'datetime'];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(PlatformTicketMessage::class)->orderBy('id');
    }

    public static function nextNumber(): string
    {
        $prefix = 'T-'.now()->format('ym').'-';
        $last = self::query()->where('number', 'like', $prefix.'%')->lockForUpdate()->max('number');
        $n = $last === null ? 1 : ((int) substr((string) $last, strlen($prefix))) + 1;

        return $prefix.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }
}
