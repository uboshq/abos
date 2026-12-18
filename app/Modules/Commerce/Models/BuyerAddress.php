<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ক্রেতার সংরক্ষিত ঠিকানা (D5খ, 22 Dec 2026) — গ্রাহক ABOS-এর নিজের [[\App\Modules\Customer\Models\Customer]]।
 *
 * @property int $customer_id
 * @property string $label
 * @property string $name
 * @property string $phone
 * @property string $address
 * @property string|null $area
 * @property bool $is_default
 */
class BuyerAddress extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_buyer_addresses';

    protected $fillable = ['company_id', 'customer_id', 'label', 'name', 'phone', 'address', 'area', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }
}
