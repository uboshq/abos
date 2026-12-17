<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ S6 — চুক্তিতে ঢাকা একটা যন্ত্র: IMEI বা সিরিয়াল (মিলানোর আগে স্বাভাবিক করা), ব্র্যান্ড, মডেল, কোথায় বসানো */
class ContractItem extends Model
{
    use HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'svc_contract_items';

    protected $fillable = ['company_id', 'contract_id', 'code', 'device_type', 'brand', 'model', 'location'];

    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }
}
