<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Accounts\Models\Voucher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * ইজারার এক মাস — শুরুর দায়, ভাড়া, সুদ, শেষের দায় আর অবচয়; ভাউচার থাকলে মাসটা খাতায় ([[Lease]])।
 *
 * @property int $id
 * @property int $lease_id
 * @property Carbon $for_month
 * @property string $opening
 * @property string $rent
 * @property string $interest
 * @property string $closing
 * @property string $depreciation
 * @property int|null $voucher_id
 */
class LeaseMonth extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'fin_lease_months';

    protected $fillable = ['company_id', 'lease_id', 'for_month', 'opening', 'rent', 'interest', 'closing', 'depreciation', 'voucher_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['for_month' => 'date', 'opening' => 'decimal:4', 'rent' => 'decimal:4', 'interest' => 'decimal:4', 'closing' => 'decimal:4', 'depreciation' => 'decimal:4'];
    }

    /** @return BelongsTo<Lease, $this> */
    public function lease(): BelongsTo
    {
        return $this->belongsTo(Lease::class);
    }

    /** @return BelongsTo<Voucher, $this> */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('user-branch');
    }

    /** ⛔ ভাউচার হিসাব থেকে একা বাতিল হলে মাসটা আর খাতায় নেই — আবার বসানো যায় */
    public function isBooked(): bool
    {
        return $this->voucher_id !== null && $this->voucher !== null && $this->voucher->isPosted();
    }
}
