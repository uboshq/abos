<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ সার্ভিসের ফাঁক ১০৯ — প্যাকেজের একবার ব্যবহার: কোন কাজের কোন সারি, কতটা আয়ে গেল ([[PackageDesk::use()]]) */
class PackageUse extends Model
{
    use HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    protected $table = 'svc_package_uses';

    protected $fillable = ['company_id', 'package_sale_id', 'job_card_id', 'quote_line_id', 'value', 'voucher_id', 'reversed_at', 'reverse_voucher_id', 'used_by'];

    protected function casts(): array
    {
        return ['reversed_at' => 'datetime', 'value' => 'decimal:4'];
    }

    /** @return BelongsTo<PackageSale, $this> */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(PackageSale::class, 'package_sale_id')->withoutGlobalScope('user-branch');
    }
}
