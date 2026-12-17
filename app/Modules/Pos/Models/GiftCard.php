<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ListedInViewedBranch;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ গিফট কার্ড / স্টোর ক্রেডিট — কার্ডের নম্বর, শুরুর টাকা আর বাকি ব্যালান্স (মালিক, ১৮ ডিসেম্বর ২০২৬; [[GiftCardService]])।
 * ⛔ ব্যালান্স কেবল [[GiftCardService]] বদলায়, তালা দিয়ে, প্রতিবার একটা [[GiftCardMove]] লিখে।
 */
class GiftCard extends Model
{
    use \App\Core\Concerns\ScopedToUserDealers;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ListedInViewedBranch;

    public const GIFT = 'gift';

    public const CREDIT = 'credit';

    public const ACTIVE = 'active';

    public const USED = 'used';

    protected $table = 'pos_gift_cards';

    protected $fillable = ['company_id', 'branch_id', 'kind', 'code', 'customer_id', 'amount', 'balance', 'status', 'expires_on', 'note', 'created_by'];

    /** ⛔ গোপন কোডের হ্যাশ কখনো JSON/অ্যারেতে নয় */
    protected $hidden = ['pin_hash'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'balance' => 'decimal:4', 'expires_on' => 'date'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    /** @return HasMany<GiftCardMove, $this> */
    public function moves(): HasMany
    {
        return $this->hasMany(GiftCardMove::class, 'gift_card_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_on !== null && $this->expires_on->lt(today());
    }
}
