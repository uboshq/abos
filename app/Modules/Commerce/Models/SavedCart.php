<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ E5 — ক্রেতার নাম-দেওয়া কার্ট ([[SavedCarts]])। lines = [{product_id, qty}] — দাম রাখা হয় না, খোলার সময়ের দাম খাটে।
 *
 * @property int $id
 * @property int $storefront_id
 * @property int $customer_id
 * @property string $name
 * @property list<array{product_id: int, qty: string}> $lines
 */
class SavedCart extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_saved_carts';

    protected $fillable = ['company_id', 'storefront_id', 'customer_id', 'name', 'lines'];

    protected function casts(): array
    {
        return ['lines' => 'array'];
    }
}
