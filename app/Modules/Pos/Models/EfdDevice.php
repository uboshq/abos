<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Models\Branch;
use App\Modules\Accounts\Models\CashTill;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ NBR-এর EFD/SDC যন্ত্র — শাখার (till ফাঁকা) বা এক কাউন্টারের ([[EfdLink::deviceFor()]]; ১৭ ডিসেম্বর ২০২৬)।
 *
 * @property int $id
 * @property int $branch_id
 * @property int|null $cash_till_id
 * @property string $device_no
 * @property string $driver
 * @property bool $is_active
 */
class EfdDevice extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'pos_efd_devices';

    protected $fillable = ['company_id', 'branch_id', 'cash_till_id', 'device_no', 'name', 'driver', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<CashTill, $this> */
    public function till(): BelongsTo
    {
        return $this->belongsTo(CashTill::class, 'cash_till_id');
    }
}
