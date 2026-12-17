<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ D7 (29 Dec 2026) — নিজের রাইডার: প্রতি সফল ডেলিভারিতে ঠিক করা পাওনা ([[QuickCommerce::paySheet()]])।
 */
class Rider extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_riders';

    protected $fillable = ['company_id', 'hub_id', 'name', 'phone', 'pay_per_drop', 'is_active'];

    protected function casts(): array
    {
        return ['pay_per_drop' => 'decimal:4', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Hub, $this> */
    public function hub(): BelongsTo
    {
        return $this->belongsTo(Hub::class);
    }
}
