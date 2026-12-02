<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * একজনের এক সময়ের ইনসেনটিভ হিসাব — নিয়মের সেদিনের ছবিসহ (নমুনা v3 পর্দা ১১)।
 *
 * ⓘ আবার হিসাব করলে একই মানুষ/সময়/নিয়মের সারিটাই বদলায় (unique), নতুন সারি জমে না।
 *
 * @property int $id
 * @property int $rule_id
 * @property array<string, mixed> $rule_snapshot
 * @property \Illuminate\Support\Carbon $period_from
 * @property \Illuminate\Support\Carbon $period_to
 * @property string $payee_type
 * @property int $payee_id
 * @property string|null $base_qty
 * @property string|null $base_amount
 * @property string|null $achieved_percent
 * @property int|null $groups
 * @property string $earned
 * @property string $paid
 * @property bool $capped
 * @property \Illuminate\Support\Carbon $calculated_at
 */
class IncentivePayout extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'si_incentive_payouts';

    protected $fillable = ['rule_id', 'rule_snapshot', 'period_from', 'period_to', 'payee_type', 'payee_id', 'base_qty', 'base_amount',
        'achieved_percent', 'groups', 'earned', 'paid', 'capped', 'calculated_at', 'calculated_by'];

    protected function casts(): array
    {
        return [
            'rule_snapshot' => 'array', 'period_from' => 'date', 'period_to' => 'date', 'base_qty' => 'decimal:4', 'base_amount' => 'decimal:4',
            'achieved_percent' => 'decimal:4', 'groups' => 'integer', 'earned' => 'decimal:4', 'paid' => 'decimal:4', 'capped' => 'boolean',
            'calculated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<IncentiveRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(IncentiveRule::class, 'rule_id');
    }
}
