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
 *
 * @property string|null $buyer_name
 * @property string|null $recipient_name
 * @property string|null $recipient_mobile
 * @property string|null $reason
 */
class GiftCard extends Model implements \App\Core\Contracts\ShowsItselfForSigning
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

    /** ⭐ বিনামূল্যের কার্ড সইয়ের অপেক্ষায় — খরচ করা যায় না, খাতায় তখনো কিছু নেই ([[GiftCardService::giveFree()]]) */
    public const PENDING = 'pending';

    /** ⭐ আটকানো (হারানো/চুরি/সন্দেহ) — খরচ চলে না, ব্যালান্স থাকে; খুলে দিলে আবার চলে */
    public const BLOCKED = 'blocked';

    /** ⭐ বন্ধ — বাকি টাকা ফেরত/অন্য কার্ডে/মেয়াদ শেষের আয়ে গেছে; আর খোলে না */
    public const CLOSED = 'closed';

    /** ⭐ সই না পাওয়া বিনামূল্যের কার্ড — কখনো চালু হয়নি */
    public const VOID = 'void';

    /** ⓘ কার্ড কোথা থেকে এল */
    public const SOLD = 'sold';

    public const FREE = 'free';

    public const BULK = 'bulk';

    public const DELIVERIES = ['print', 'email', 'sms'];

    protected $table = 'pos_gift_cards';

    protected $fillable = ['company_id', 'branch_id', 'kind', 'code', 'customer_id', 'amount', 'balance', 'status', 'expires_on', 'note', 'created_by',
        'origin', 'batch_no', 'buyer_name', 'buyer_mobile', 'buyer_email', 'recipient_name', 'recipient_mobile', 'recipient_email',
        'message', 'delivery', 'reason', 'approval_id', 'blocked_at', 'closed_at'];

    /** ⛔ গোপন কোডের হ্যাশ কখনো JSON/অ্যারেতে নয় */
    protected $hidden = ['pin_hash'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'balance' => 'decimal:4', 'expires_on' => 'date', 'blocked_at' => 'datetime', 'closed_at' => 'datetime'];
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

    /**
     * ⭐ কার্ডটা কি ছাপা যায় — কেবল চালু, টাকা-থাকা, মেয়াদের ভেতরের কার্ড (stateKey() === 'active')।
     * ⛔ বন্ধ/বাতিল/আটকানো/সইয়ের-অপেক্ষার/শূন্য/মেয়াদ-শেষ কার্ড ছাপলে কাগজটা চালু কার্ডের মতোই দেখাত — হাতে দিলে ক্রেতা ভাবত টাকা আছে
     *   (ACancelledPaperLooksValidTest, ২২ ডিসেম্বর ২০২৬)।
     */
    public function printable(): bool
    {
        return $this->stateKey() === 'active';
    }

    /**
     * ⭐ তালিকা আর পাতার এক অবস্থা — চালু / শূন্য / মেয়াদ শেষ / আটকানো / বন্ধ / সইয়ের অপেক্ষা।
     * ⓘ মেয়াদ পেরোনো চালু কার্ডও "মেয়াদ শেষ" (খাতায় তখনো দায়, যতক্ষণ না মেয়াদ শেষের আয়ে যায়)।
     */
    public function stateKey(): string
    {
        return match (true) {
            $this->status === self::CLOSED, $this->status === self::VOID => 'closed',
            $this->status === self::PENDING => 'pending',
            $this->status === self::BLOCKED => 'blocked',
            bccomp((string) $this->balance, '0', 4) <= 0 => 'zero',
            $this->isExpired() => 'expired',
            default => 'active',
        };
    }

    public function stateTone(): string
    {
        return match ($this->stateKey()) {
            'active' => 'success', 'pending' => 'pending', 'expired', 'blocked' => 'danger', default => 'draft', // ⓘ মেয়াদোত্তীর্ণ সবখানে লাল ([[StatusTone::MAP]])
        };
    }

    /** ⓘ কার্ড যাঁর হাতে — নামের ক্রেতা, নয়তো প্রাপক, নয়তো "বাহক" */
    public function holderName(): string
    {
        return $this->customer?->name() ?? ($this->recipient_name ?: ($this->buyer_name ?: __('pos::gift.bearer')));
    }

    /** ⓘ সইয়ের ইনবক্সে কাগজের নম্বর */
    public function drillDocumentNo(): string
    {
        return (string) $this->code;
    }

    public function drillLabel(): string
    {
        return __('pos::gift.free_paper');
    }

    public function signingSheet(): array
    {
        $facts = array_values(array_filter([
            ['label' => __('pos::gift.col.code'), 'value' => (string) $this->code],
            ['label' => __('pos::gift.amount'), 'value' => '৳'.\App\Core\Support\Money::format((string) $this->amount, 2)],
            ['label' => __('pos::gift.reason'), 'value' => (string) $this->reason],
            ['label' => __('pos::gift.recipient'), 'value' => trim((string) $this->recipient_name.' '.(string) $this->recipient_mobile)],
            ['label' => __('pos::gift.expires_on'), 'value' => (string) $this->expires_on?->format('d-m-Y')],
        ], fn (array $f) => $f['value'] !== ''));

        return ['facts' => $facts, 'columns' => [], 'rows' => [], 'party' => $this->customer_id ? ['type' => 'customer', 'id' => (int) $this->customer_id] : null];
    }
}
