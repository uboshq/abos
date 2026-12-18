<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ গ্যাপ ২১ — এক ক্রেতার ক্যাশ অন ডেলিভারি বন্ধ ([[CodBlocks]])।
 *
 * @property int $customer_id
 * @property string $reason
 * @property bool $is_active
 */
class CodBlock extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_cod_blocks';

    protected $fillable = ['company_id', 'customer_id', 'reason', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
