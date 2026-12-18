<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Accounts\Models\Voucher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * settlement কাগজের একটা সারি — একটা কাউন্টার-রসিদ (clearing-এ বসা), তার টাকা আর স্লিপের কোড (approval code / RRN / TrxID)।
 *
 * @property string $amount
 */
class CardSettlementLine extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    /** ⓘ টাকা আসার রসিদ, আর গেটওয়ের কেটে রাখা ফেরত (17 Dec 2026) */
    public const RECEIPT = 'receipt';

    public const REFUND = 'refund';

    protected $table = 'sal_card_settlement_lines';

    protected $fillable = ['company_id', 'card_settlement_id', 'receipt_id', 'kind', 'amount', 'reference'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }

    /** @return BelongsTo<CardSettlement, $this> */
    public function settlement(): BelongsTo
    {
        return $this->belongsTo(CardSettlement::class, 'card_settlement_id');
    }

    /** @return BelongsTo<Voucher, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Voucher::class, 'receipt_id');
    }
}
