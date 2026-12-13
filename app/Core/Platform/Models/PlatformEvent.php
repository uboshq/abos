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

    protected $fillable = ['user_id', 'company_id', 'action', 'field', 'before', 'after', 'reason'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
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
        ]);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
