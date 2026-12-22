<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ কার্ডের প্রতিটা নড়াচড়া — দেওয়া (issue), খরচ (redeem) — কত, পরে কত রইল, কোন ভাউচার/বিল।
 */
class GiftCardMove extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use IsAudited;
    use BelongsToCompany;

    public const ISSUE = 'issue';

    public const REDEEM = 'redeem';

    /** ⭐ ক্যাশব্যাক/রেফারেলের ক্রেডিট ফেরত নেওয়া — বিল ফেরত বা বাতিলে ([[GiftCardService::clawback()]]) */
    public const CLAWBACK = 'clawback';

    /** ⭐ অনলাইন অর্ডার বাতিলে খরচ হওয়া টাকা কার্ডে ফেরত ([[GiftCardService::restoreForOrder()]]) */
    public const RESTORE = 'restore';

    /** ⭐ কার্ডে আবার টাকা ভরা ([[GiftCardService::reload()]]) */
    public const RELOAD = 'reload';

    /** ⭐ এক কার্ড থেকে আরেক কার্ডে সরানো — দুই দিকে দুই সারি ([[GiftCardService::transfer()]]) */
    public const MOVE_OUT = 'move_out';

    public const MOVE_IN = 'move_in';

    /** ⭐ কার্ড বন্ধে বাকি টাকা ক্রেতাকে ফেরত ([[GiftCardService::close()]]) */
    public const REFUND = 'refund';

    /** ⭐ মেয়াদ শেষে না-খরচ টাকা আয়ে (IFRS 15 B44–B47; [[GiftCardService::breakage()]]) */
    public const BREAKAGE = 'breakage';

    /** ⭐ সব রকম, তালিকা আর ছাঁকনির জন্য */
    public const KINDS = [self::ISSUE, self::RELOAD, self::REDEEM, self::RESTORE, self::MOVE_IN, self::MOVE_OUT, self::REFUND, self::CLAWBACK, self::BREAKAGE];

    /** ⓘ যে নড়াচড়ায় ব্যালান্স বাড়ে */
    public const ADDS = [self::ISSUE, self::RELOAD, self::RESTORE, self::MOVE_IN];

    protected $table = 'pos_gift_card_moves';

    protected $fillable = ['company_id', 'gift_card_id', 'kind', 'amount', 'balance_after', 'voucher_id', 'invoice_id', 'note', 'ref', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'balance_after' => 'decimal:4'];
    }
}
