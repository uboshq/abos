<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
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
    use IsAudited;

    protected $table = 'commerce_flash_sale_uses';

    protected $fillable = ['flash_sale_line_id', 'online_order_id', 'customer_id', 'qty', 'released_at'];

    protected function casts(): array
    {
        return ['qty' => 'decimal:4', 'released_at' => 'datetime'];
    }

    /** ⓘ নিজের company_id নেই — অর্ডারটা যে কোম্পানির, অডিটের সারিও তার খাতায় */
    public function auditCompanyId(): ?int
    {
        $id = OnlineOrder::query()->whereKey($this->online_order_id)->value('company_id');

        return $id === null ? null : (int) $id;
    }

    /** ⓘ অর্ডারের বিক্রয় আদেশের শাখা — নেই তো null (কোম্পানির খাতায়) */
    public function auditBranchId(): ?int
    {
        $id = OnlineOrder::query()->whereKey($this->online_order_id)->first()?->salesOrder?->branch_id;

        return $id === null ? null : (int) $id;
    }
}
