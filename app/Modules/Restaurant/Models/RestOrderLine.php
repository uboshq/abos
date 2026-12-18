<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use App\Modules\Inventory\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ অর্ডারের একটা লাইন — কোর্স ধরে, রান্নাঘরে একবারই (`fired_at`); পাঠানোর পর বাতিলে আলাদা চাবি ও কারণ।
 *
 * @property int $id
 * @property int $order_id
 * @property int $product_id
 * @property string $qty
 * @property string $rate
 * @property int $course
 * @property string|null $note
 * @property \Illuminate\Support\Carbon|null $fired_at
 * @property \Illuminate\Support\Carbon|null $voided_at
 */
class RestOrderLine extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'rest_order_lines';

    protected $fillable = ['company_id', 'order_id', 'product_id', 'qty', 'rate', 'course', 'note', 'fired_at', 'voided_at', 'void_reason', 'voided_by', 'added_by'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'rate' => 'decimal:4', 'course' => 'integer', 'fired_at' => 'datetime', 'voided_at' => 'datetime'];
    }

    public function amount(): string
    {
        return bcmul((string) $this->qty, (string) $this->rate, 4);
    }

    /** @return BelongsTo<RestOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(RestOrder::class, 'order_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<User, $this> */
    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}
