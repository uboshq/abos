<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Contracts\OnlineGiftCards;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ D5ঘ — অনলাইন অর্ডারে কার্ডে দেওয়া টাকা ([[OrderGiftCards]])।
 *
 * @property int $id
 * @property int $online_order_id
 * @property int $gift_card_id
 * @property int $spend_move_id
 * @property int|null $restore_move_id
 * @property string $amount
 */
class OrderGiftCard extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'commerce_order_gift_cards';

    protected $fillable = ['company_id', 'online_order_id', 'gift_card_id', 'spend_move_id', 'restore_move_id', 'amount', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }

    /**
     * ⓘ কার্ডের নম্বর আর ধরন — Pos-এর মডেল নয়, চুক্তি থেকে ([[OnlineGiftCards::cardFacts()]]); পাতায় `$row->card?->code` আগের মতোই।
     */
    public function getCardAttribute(): ?object
    {
        $facts = app(OnlineGiftCards::class)->cardFacts((int) $this->gift_card_id);

        return $facts === null ? null : (object) $facts;
    }

    /** @return BelongsTo<OnlineOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }
}
