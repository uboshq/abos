<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;
use App\Core\Concerns\ScopedToUserDealers;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ CRM দ্বিতীয় ফাঁক ১০ — সুযোগের বা গ্রাহকের দলের একজন ([[Teams]]) */
class TeamMember extends Model
{
    use ScopedToUserDealers;

    /**
     * ⓘ ডিলারের দেয়াল — গ্রাহক ছাড়া সারি (লিড বা কোম্পানির নিজের) কারও ডিলারের কাগজ নয়, তাই দেয়ালের ভিতরেও থাকে।
     *
     * @param  Builder<static>  $builder
     */
    public function applyDealerWall(Builder $builder, QueryBuilder $dealerIds): void
    {
        $column = $this->getTable().'.'.$this->dealerScopeColumn();
        $builder->where(fn (Builder $q) => $q->whereNull($column)->orWhereIn($column, $dealerIds));
    }

    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const ROLES = ['sales_engineer', 'executive_sponsor', 'pre_sales', 'support', 'finance', 'other'];

    public const ACCESS = ['read', 'edit'];

    protected $table = 'crm_team_members';

    protected $fillable = ['company_id', 'opportunity_id', 'customer_id', 'user_id', 'role', 'access', 'added_by'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
