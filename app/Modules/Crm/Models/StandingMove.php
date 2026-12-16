<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * স্তরের একটা বদল — রাতের হিসাবে (by_rule) বা মানুষের হাতে।
 *
 * ⛔ খাতার সারি কখনো বদলায় না, মোছে না: গ্রাহকের কার্ডে "কে, কবে, কোন অঙ্কে" সরাল, তার প্রমাণ।
 *
 * @property bool $by_rule
 * @property bool $pinned
 * @property int|null $from_tier_id
 * @property int|null $to_tier_id
 */
class StandingMove extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    /* ⓘ বিক্রয়কর্মী কেবল নিজের ডিলারের সারি দেখেন (⛔১৬) */
    use ScopedToUserDealers;

    protected $table = 'crm_customer_standing_moves';

    protected $fillable = [
        'company_id', 'customer_id', 'from_tier_id', 'to_tier_id', 'by_rule', 'pinned', 'sales', 'bills', 'note', 'moved_at', 'moved_by',
    ];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new LogicException('A tier move is never edited — the next move is a new row.');
        });

        static::deleting(function (): void {
            throw new LogicException('A tier move is never deleted.');
        });
    }

    protected function casts(): array
    {
        return [
            'by_rule' => 'boolean',
            'pinned' => 'boolean',
            'sales' => 'decimal:4',
            'bills' => 'integer',
            'moved_at' => 'datetime',
        ];
    }
}
