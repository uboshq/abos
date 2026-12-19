<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * ⭐ বিউটি B3 — আগাম জিনিসের ব্যবহারের খাতা ([[PrepaidEngine]], [[BeautyPrepaidStore]])।
 *
 * ⛔ শুধু নতুন সারি: বদলানো বা মোছা মডেলই ফেরায় — ভুল ব্যবহার ফেরে উল্টো চিহ্নের নতুন সারিতে (`reversal_of`)।
 */
class PrepaidUse extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_prepaid_uses';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['value' => 'decimal:4', 'units' => 'integer', 'net' => 'decimal:4', 'vat' => 'decimal:4'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('bw_prepaid_uses is insert-only.'));
        static::deleting(fn () => throw new LogicException('bw_prepaid_uses is insert-only.'));
    }
}
