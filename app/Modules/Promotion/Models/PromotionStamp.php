<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/** ⭐ স্ট্যাম্প কার্ডের একটা স্ট্যাম্প — এক বিলে এক অফারে একটা ([[CustomerGates]]) */
class PromotionStamp extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use \App\Core\Concerns\ScopedToUserDealers;
    use IsAudited;
    use BelongsToCompany;

    protected $fillable = ['promotion_id', 'customer_id', 'source_type', 'source_id', 'used_at', 'voided_at'];

    protected function casts(): array
    {
        return ['used_at' => 'datetime', 'voided_at' => 'datetime'];
    }
}
