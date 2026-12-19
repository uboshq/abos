<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * ⭐ বিউটি B4 — একটা তাগিদের ফল (পাঠানো, সম্মতি নেই, ফোন নেই), চাবিতে একবারই ([[\App\Modules\Beauty\Retention\BeautyRetentionSource]])।
 * ⛔ কেবল নতুন সারি — কে কবে কী পেয়েছেন তার খাতা বদলায় না।
 */
class RetentionSend extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_retention_sends';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('bw_retention_sends is insert-only.'));
        static::deleting(fn () => throw new LogicException('bw_retention_sends is insert-only.'));
    }
}
