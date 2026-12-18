<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৯ — কোম্পানির সার্ভিস প্যাকেজ ("৩ বার স্ক্রিন প্রোটেক্টর"): কী ঢাকে, কয়বার, দাম, কত দিন ([[PackageDesk]])।
 */
class Package extends Model
{
    use HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'svc_packages';

    protected $fillable = ['company_id', 'code', 'name_en', 'name_bn', 'price_item_id', 'uses', 'price', 'valid_days', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['uses' => 'integer', 'valid_days' => 'integer', 'is_active' => 'boolean', 'price' => 'decimal:4'];
    }

    /** @return BelongsTo<PriceItem, $this> */
    public function priceItem(): BelongsTo
    {
        return $this->belongsTo(PriceItem::class, 'price_item_id');
    }

    public function name(): string
    {
        return app()->getLocale() === 'bn' && filled($this->name_bn) ? (string) $this->name_bn : (string) $this->name_en;
    }
}
