<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ সীমার বেশি অর্ডার, প্রতিষ্ঠানের অনুমোদনের অপেক্ষায় ([[TradeMembers::decide()]])।
 *
 * @property int $id
 * @property int $storefront_id
 * @property int $customer_id
 * @property int $member_id
 * @property array<string, mixed> $payload
 * @property list<array{product_id: int, qty: string}> $lines
 * @property string $total
 * @property string $status
 * @property int|null $decided_by
 * @property string|null $decided_note
 * @property \Illuminate\Support\Carbon|null $decided_at
 * @property int|null $online_order_id
 */
class TradeRequest extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    // ⓘ ডিলারের দেয়াল — দেয়ালের বিক্রয়কর্মী কেবল নিজের ডিলারের সারি (ba1 লাল, 20 Dec 2026)
    use ScopedToUserDealers;

    public const WAITING = 'waiting';

    public const APPROVED = 'approved';

    public const REFUSED = 'refused';

    /** ⓘ এক লোকের একসাথে কয়টা অপেক্ষায় থাকতে পারে */
    public const MAX_WAITING = 10;

    protected $table = 'commerce_trade_requests';

    protected $fillable = ['company_id', 'storefront_id', 'customer_id', 'member_id', 'payload', 'lines', 'total', 'status',
        'decided_by', 'decided_note', 'decided_at', 'online_order_id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'lines' => 'array', 'total' => 'decimal:2', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<TradeMember, $this> */
    public function member(): BelongsTo
    {
        return $this->belongsTo(TradeMember::class, 'member_id');
    }

    /** @return BelongsTo<TradeMember, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(TradeMember::class, 'decided_by');
    }

    /** @return BelongsTo<OnlineOrder, $this> */
    public function onlineOrder(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class);
    }
}
