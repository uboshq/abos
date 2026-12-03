<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\Voucher;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * শিফটের ড্রয়ার থেকে টাকা বের হওয়া — মাঝপথে তোলা (pickup, সেফে) বা দিনশেষে ব্যাংকে জমা ([[ShiftMovements]];
 * POS পরিকল্পনার ধাপ ২, ৪ ডিসেম্বর ২০২৬)। ⓘ প্রতিটা একটা পাকা কন্ট্রা ভাউচার, সাক্ষীর পিনে।
 *
 * @property int $id
 * @property int $counter_shift_id
 * @property string $kind
 * @property string $amount
 * @property int $to_account_id
 * @property int|null $voucher_id
 * @property string|null $reference
 * @property int|null $witnessed_by
 */
class ShiftMovement extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const PICKUP = 'pickup';

    public const BANK_DEPOSIT = 'bank_deposit';

    /** @var list<string> */
    public const KINDS = [self::PICKUP, self::BANK_DEPOSIT];

    protected $table = 'sal_shift_movements';

    protected $fillable = ['branch_id', 'counter_shift_id', 'kind', 'amount', 'to_account_id', 'voucher_id', 'reference', 'witnessed_by',
        'narration', 'created_by', 'updated_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4'];
    }

    /** @return BelongsTo<CounterShift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(CounterShift::class, 'counter_shift_id');
    }

    /** @return BelongsTo<Account, $this> */
    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }

    /** @return BelongsTo<Voucher, $this> */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class);
    }

    /** @return BelongsTo<User, $this> */
    public function witness(): BelongsTo
    {
        return $this->belongsTo(User::class, 'witnessed_by');
    }
}
