<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use App\Modules\Accounts\Models\CashTill;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * একটা শিফট — এই ড্রয়ারে এই মানুষটা, এই সময়টুকু।
 *
 * ── অবস্থা দুইটাই, DocumentStatus নয় ─────────────────────────────────
 * শিফট কোনো ডকুমেন্ট নয়: খাতায় কিছু বসে না, বাতিল হয় না, অনুমোদন
 * লাগে না। খোলা বা বন্ধ — এর বেশি অবস্থা নেই, আর ডকুমেন্টের ছয়টা
 * অবস্থার ছাঁচে ঢোকালে বাকি চারটার মানে কী তা কেউ বলতে পারত না।
 *
 * @property \Illuminate\Support\Carbon|null $opened_at
 * @property \Illuminate\Support\Carbon|null $closed_at
 * @property \Illuminate\Support\Carbon|null $z_at
 */
class CounterShift extends Model
{
    use ScopedToUserBranch;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    public const OPEN = 'open';

    public const CLOSED = 'closed';

    protected $table = 'sal_counter_shifts';

    protected $fillable = [
        'company_id', 'branch_id', 'cash_till_id', 'user_id',
        'opened_at', 'opening_counted', 'closed_at', 'closing_counted',
        'opening_ledger_id', 'closing_ledger_id',
        'status', 'narration', 'created_by',

        /*
         * খোলা কিনা তার চিহ্ন — ডাটাবেজের ইউনিক ইনডেক্সের জন্য।
         *
         * খোলা শিফটে ১, বন্ধ শিফটে NULL। MySQL-এ NULL সংঘর্ষ করে না,
         * তাই এক টিলে একটার বেশি খোলা শিফট ডাটাবেজেই আটকায়।
         */
        'open_marker',
    ];

    protected function casts(): array
    {
        return [
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'opening_counted' => 'decimal:4',
            'closing_counted' => 'decimal:4',
            // ⓘ POS ধাপ ২ (৪ ডিসেম্বর ২০২৬): না-দেখে গোনার পাশে খাতার অঙ্ক, Z-এর সময়, কতবার X ([[CounterDesk]])
            'opening_expected' => 'decimal:4',
            'closing_expected' => 'decimal:4',
            'z_at' => 'datetime',
            'x_count' => 'integer',
        ];
    }

    /** @return BelongsTo<User, $this> যিনি ড্রয়ারের টাকা হাতে দিলেন — পিনে */
    public function handedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handed_by');
    }

    /** @return BelongsTo<CashTill, $this> */
    public function till(): BelongsTo
    {
        return $this->belongsTo(CashTill::class, 'cash_till_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', self::OPEN);
    }
}
