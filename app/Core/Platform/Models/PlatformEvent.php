<?php

declare(strict_types=1);

namespace App\Core\Platform\Models;

use App\Core\Concerns\HasPublicId;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * ⭐ প্ল্যাটফর্মের নিজের খাতা — কে, কখন, কোন কোম্পানিতে, আগে কী, পরে কী, কেন। কেবল যোগ হয়, বদলায় না।
 *
 * @property int $id
 * @property int|null $user_id
 * @property int|null $company_id
 * @property string $action
 * @property string|null $field
 * @property string|null $before
 * @property string|null $after
 * @property string|null $reason
 * @property Carbon|null $created_at
 */
final class PlatformEvent extends Model
{
    use HasPublicId;

    public const UPDATED_AT = null;

    protected $table = 'platform_events';

    protected $fillable = ['user_id', 'company_id', 'action', 'field', 'before', 'after', 'reason', 'ip', 'agent', 'major'];

    /** ⭐ বড় কাজ — কাজের খাতায় লাল দাগ (মালিক, ১৫ ডিসেম্বর ২০২৬: "প্ল্যাটফর্ম কর্মীর কে কি কাজ করলো … খুব স্পেশাল ভাবে") */
    public const MAJOR = ['status', 'price', 'discount', 'discount_revoked', 'invoice_void', 'payment', 'staff_role', 'super_admin', 'plan', 'company_edit', 'export', 'break_glass', 'two_person', 'legal_hold', 'view_as', 'api_key', 'webhook', 'company_setting', 'scim'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime', 'major' => 'boolean'];
    }

    public static function write(?User $by, ?int $companyId, string $action, ?string $field = null, ?string $before = null, ?string $after = null, ?string $reason = null): self
    {
        return self::query()->create([
            'user_id' => $by?->id,
            'company_id' => $companyId,
            'action' => $action,
            'field' => $field,
            'before' => $before === null ? null : mb_substr($before, 0, 191),
            'after' => $after === null ? null : mb_substr($after, 0, 191),
            'reason' => $reason === null ? null : mb_substr($reason, 0, 500),
            // ⓘ কোথা থেকে — কনসোলে চললে খালি
            'ip' => app()->runningInConsole() ? null : request()->ip(),
            'agent' => app()->runningInConsole() ? 'console' : mb_substr((string) request()->userAgent(), 0, 255),
            'major' => in_array($action, self::MAJOR, true),
        ]);
    }

    /** @return BelongsTo<User, $this> */
    public function company(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
