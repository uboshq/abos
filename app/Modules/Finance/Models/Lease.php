<?php

declare(strict_types=1);

namespace App\Modules\Finance\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Contracts\Drillable;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Finance\Support\OpensOnlyInReach;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * ⭐ ইজারা (IFRS 16) — যে ভাড়ার চুক্তি কোম্পানি সম্পদ ও দায় হিসেবে দেখায় (২ জানুয়ারি ২০২৭; [[\App\Modules\Finance\Services\LeaseService]])।
 *
 * ⓘ দায় আর সম্পদের এখনকার অঙ্ক কোনো কলামে নেই — খাতায় বসা মাস থেকে গোনা ([[liabilityNow()]], [[assetNow()]])।
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $branch_id
 * @property int $rental_contract_id
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property string $annual_rate
 * @property string $pays_at
 * @property string $first_liability
 * @property string $asset_cost
 * @property string $status
 * @property int|null $voucher_id
 * @property Carbon|null $ended_on
 * @property int|null $end_voucher_id
 */
class Lease extends Model implements Drillable
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ListedInViewedBranch;
    use OpensOnlyInReach;
    use ScopedToUserBranch;

    public const ACTIVE = 'active';

    public const ENDED = 'closed';

    protected $table = 'fin_leases';

    protected $fillable = [
        'company_id', 'branch_id', 'rental_contract_id', 'starts_on', 'ends_on', 'annual_rate', 'pays_at', 'first_liability', 'asset_cost',
        'status', 'voucher_id', 'ended_on', 'end_voucher_id', 'note', 'created_by',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'ended_on' => 'date', 'annual_rate' => 'decimal:4', 'first_liability' => 'decimal:4', 'asset_cost' => 'decimal:4'];
    }

    /** @return BelongsTo<RentalContract, $this> */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(RentalContract::class, 'rental_contract_id')->withoutGlobalScope('user-branch');
    }

    /** @return HasMany<LeaseMonth, $this> */
    public function months(): HasMany
    {
        return $this->hasMany(LeaseMonth::class)->orderBy('for_month');
    }

    /** @return BelongsTo<Voucher, $this> */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(Voucher::class)->withoutGlobalScope('user-branch');
    }

    /** @param Builder<Lease> $query */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::ACTIVE);
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    /** এখনকার দায় — শেষ যে মাস খাতায় বসেছে তার শেষের অঙ্ক; একটাও না বসলে পরের মাসের শুরুর অঙ্ক */
    public function liabilityNow(): string
    {
        if (! $this->isActive()) {
            return '0.00';
        }

        $next = $this->months->first(fn (LeaseMonth $m) => ! $m->isBooked());

        return $next === null ? '0.00' : bcadd($next->opening, '0', 2);
    }

    public function wornSoFar(): string
    {
        return $this->months->filter(fn (LeaseMonth $m) => $m->isBooked())
            ->reduce(fn (string $sum, LeaseMonth $m) => bcadd($sum, $m->depreciation, 2), '0.00');
    }

    public function assetNow(): string
    {
        return $this->isActive() ? bcsub($this->asset_cost, $this->wornSoFar(), 2) : '0.00';
    }

    /** আগামী বারো মাসে যে দায় শোধ হবে (IAS 1.69 — চলতি অংশ) */
    public function dueWithinAYear(): string
    {
        $left = $this->months->reject(fn (LeaseMonth $m) => $m->isBooked())->values();
        $after = $left->get(12);

        return $this->isActive() ? bcsub($this->liabilityNow(), $after === null ? '0' : $after->opening, 2) : '0.00';
    }

    public static function drillSourceType(): string
    {
        return 'finance_lease';
    }

    public function drillDocumentNo(): string
    {
        return $this->contract?->document_no ?? '#'.$this->id;
    }

    public function drillLabel(): string
    {
        return __('finance::lease.title').' — '.$this->drillDocumentNo();
    }

    /** @return array{0: string, 1: array<string, mixed>} */
    public function drillRoute(): array
    {
        return ['finance.lease.show', ['contract' => $this->rental_contract_id]];
    }
}
