<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Sales\Models\SalesReturn;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * অনলাইন ফেরতের অনুরোধ (RMA) — D5ক (21 Dec 2026)।
 *
 * @property string $status
 * @property list<array{product_id: int, qty: string}> $lines
 * @property string $reason
 * @property string $asked_by
 * @property int|null $sales_return_id
 * @property int|null $online_refund_id
 */
class OnlineReturn extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const REQUESTED = 'requested';

    public const APPROVED = 'approved';

    public const RECEIVED = 'received';

    public const REJECTED = 'rejected';

    protected $table = 'commerce_returns';

    protected $fillable = [
        'company_id', 'online_order_id', 'status', 'lines', 'reason', 'asked_by', 'answer', 'sales_return_id', 'online_refund_id',
        'decided_by', 'decided_at', 'received_at',
    ];

    protected function casts(): array
    {
        return ['lines' => 'array', 'decided_at' => 'datetime', 'received_at' => 'datetime'];
    }

    /** @return BelongsTo<OnlineOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }

    /** @return BelongsTo<SalesReturn, $this> */
    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }

    /** @return BelongsTo<OnlineRefund, $this> */
    public function refund(): BelongsTo
    {
        return $this->belongsTo(OnlineRefund::class, 'online_refund_id');
    }

    /** ⓘ এখনো খোলা — অনুরোধ বা মানা হয়েছে, মাল আসেনি */
    public function isOpen(): bool
    {
        return in_array($this->status, [self::REQUESTED, self::APPROVED], true);
    }
}
