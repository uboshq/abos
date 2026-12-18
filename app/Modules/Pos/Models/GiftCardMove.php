<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use App\Core\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ কার্ডের প্রতিটা নড়াচড়া — দেওয়া (issue), খরচ (redeem) — কত, পরে কত রইল, কোন ভাউচার/বিল।
 */
class GiftCardMove extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use \App\Core\Concerns\IsAudited;
    use BelongsToCompany;

    public const ISSUE = 'issue';

    public const REDEEM = 'redeem';

    /** ⭐ ক্যাশব্যাক/রেফারেলের ক্রেডিট ফেরত নেওয়া — বিল ফেরত বা বাতিলে ([[GiftCardService::clawback()]]) */
    public const CLAWBACK = 'clawback';

    /** ⭐ অনলাইন অর্ডার বাতিলে খরচ হওয়া টাকা কার্ডে ফেরত ([[GiftCardService::restoreForOrder()]]) */
    public const RESTORE = 'restore';

    protected $table = 'pos_gift_card_moves';

    protected $fillable = ['company_id', 'gift_card_id', 'kind', 'amount', 'balance_after', 'voucher_id', 'invoice_id', 'note', 'ref', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'balance_after' => 'decimal:4'];
    }
}
