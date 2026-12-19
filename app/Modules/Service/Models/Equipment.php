<?php

declare(strict_types=1);

namespace App\Modules\Service\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/** ⭐ ফাঁক ২৩৬ — গ্রাহকের জায়গায় বসানো যন্ত্র; পরের সার্ভিসের দিন = শেষ সার্ভিস (বা বসানো) + মাসের ব্যবধান। */
class Equipment extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserDealers;

    protected $table = 'svc_equipment';

    /**
     * Dealer wall (ba4, 20 Dec 2026): a machine with no customer (a walk-in name and phone only) is no dealer's paper,
     * so it stays inside the wall - the CRM Contact way; a machine of a customer shows only to that customer's dealer people.
     *
     * @param  Builder<static>  $builder
     */
    public function applyDealerWall(Builder $builder, QueryBuilder $dealerIds): void
    {
        $column = $this->getTable().'.'.$this->dealerScopeColumn();
        $builder->where(fn (Builder $q) => $q->whereNull($column)->orWhereIn($column, $dealerIds));
    }

    protected $fillable = ['company_id', 'customer_id', 'customer_name', 'customer_phone', 'name', 'brand', 'model', 'serial_no', 'location',
        'installed_on', 'interval_months', 'last_service_on', 'next_service_on', 'note', 'is_active', 'created_by', 'warranty_until', 'contract_id'];

    protected function casts(): array
    {
        return ['installed_on' => 'date', 'last_service_on' => 'date', 'next_service_on' => 'date', 'warranty_until' => 'date', 'is_active' => 'boolean', 'interval_months' => 'integer'];
    }

    /** ⭐ ফাঁক ২৪৩ — এই যন্ত্রের কাজ (সব শাখার — যন্ত্র কোম্পানির) */
    public function jobs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(JobCard::class)->withoutGlobalScope('user-branch');
    }

    /** ব্যবধান না থাকলে পরের দিন নেই */
    public static function nextFrom(?Carbon $base, ?int $months): ?Carbon
    {
        return $base === null || $months === null || $months < 1 ? null : $base->copy()->addMonthsNoOverflow($months);
    }

    /** ⭐ ফাঁক ২৫৪ — গায়ের স্টিকারের নম্বর: EQ-<id> (স্ক্যান করে খাতায় খোঁজা যায়) */
    public function tagNo(): string
    {
        return 'EQ-'.$this->id;
    }

    /** ⭐ ফাঁক ২৫১ — কোন সেবা চুক্তিতে */
    public function contract(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /** ⭐ ফাঁক ২৫১ — চুক্তি চালু আর মেয়াদের ভেতরে */
    public function underContract(): bool
    {
        $c = $this->contract;

        return $c !== null && $c->status === Contract::ACTIVE && ($c->ends_on === null || \Illuminate\Support\Carbon::parse($c->ends_on)->gte(Carbon::today()));
    }

    /** ⭐ ফাঁক ২৫০ — আজও ওয়ারেন্টিতে */
    public function underWarranty(): bool
    {
        return $this->warranty_until !== null && $this->warranty_until->gte(Carbon::today());
    }

    public function isDue(int $withinDays = 0): bool
    {
        return $this->is_active && $this->next_service_on !== null && $this->next_service_on->lte(Carbon::today()->addDays($withinDays));
    }
}
