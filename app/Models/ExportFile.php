<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * পেছনে তৈরি হওয়া একটা তালিকার ফাইল — যিনি চেয়েছেন কেবল তাঁর ([[ExportDesk]])।
 *
 * @property array<string, mixed>|null $state
 * @property Carbon|null $expires_at
 */
class ExportFile extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const WAITING = 'waiting';

    public const RUNNING = 'running';

    public const READY = 'ready';

    public const FAILED = 'failed';

    public const OPEN = [self::WAITING, self::RUNNING];

    /** কয় দিন ফাইলটা থাকে */
    public const KEPT_DAYS = 7;

    protected $fillable = [
        'company_id', 'seen_branch_id', 'all_branches', 'user_id', 'url', 'route', 'title', 'format', 'permission', 'status', 'reason',
        'pages_done', 'pages_total', 'row_count', 'state', 'file_name', 'file_path', 'bytes', 'ip_address', 'user_agent',
        'finished_at', 'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'all_branches' => 'boolean',
            'pages_done' => 'integer',
            'pages_total' => 'integer',
            'row_count' => 'integer',
            'bytes' => 'integer',
            'state' => 'array',
            'finished_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    /** @return list<string> ⓘ যন্ত্রের হিসাব — কতদূর হলো; মানুষের সিদ্ধান্ত নয় */
    public function auditIgnores(): array
    {
        return ['state', 'pages_done', 'pages_total', 'row_count', 'bytes'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isReady(): bool
    {
        return $this->status === self::READY && $this->file_path !== null && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    /** কত শতাংশ হলো — শেষ না হওয়া পর্যন্ত ৯৯-এর বেশি নয় */
    public function percent(): int
    {
        return $this->pages_total === 0 ? 0 : min(99, intdiv($this->pages_done * 100, $this->pages_total));
    }
}
