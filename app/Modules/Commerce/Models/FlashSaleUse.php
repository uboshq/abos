<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ D5চ — কোন অর্ডারে কোন ক্রেতা সেলের কতটা নিলেন; বাতিলে `released_at` ([[FlashSales::release()]])।
 *
 * @property int $id
 * @property int $flash_sale_line_id
 * @property int $online_order_id
 * @property int $customer_id
 * @property string $qty
 */
class FlashSaleUse extends Model
{
    use HasPublicId;

    protected $table = 'commerce_flash_sale_uses';

    protected $fillable = ['flash_sale_line_id', 'online_order_id', 'customer_id', 'qty', 'released_at'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'released_at' => 'datetime'];
    }
}
