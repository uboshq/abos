<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * ⭐ বিউটি — একটা আগাম বিক্রি (প্যাকেজ, সদস্যপদ, ওয়ালেটে ভরা): দায়, ভ্যাট, মোট, ভাউচার, উৎস ([[\App\Core\Engines\Prepaid\PrepaidEngine::issue()]])।
 * ⛔ কেবল নতুন সারি — বিক্রির খাতা বদলায় না; ফেরত হলে আলাদা কাগজে।
 */
class PrepaidSale extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;

    protected $table = 'bw_prepaid_sales';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['net' => 'decimal:4', 'vat' => 'decimal:4', 'total' => 'decimal:4'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('bw_prepaid_sales is insert-only.'));
        static::deleting(fn () => throw new LogicException('bw_prepaid_sales is insert-only.'));
    }
}
