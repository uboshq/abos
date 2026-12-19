<?php

declare(strict_types=1);

namespace App\Modules\Crm\Models;

use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Eloquent\Builder;
use App\Core\Concerns\ScopedToUserDealers;
use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** ⭐ CRM তৃতীয় ফাঁক ১১ — গ্রাহক বা লিডের একজন মানুষ ([[Contacts]]) */
class Contact extends Model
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

    /** ⭐ চতুর্থ ফাঁক ২৮ — প্রভাব আর পক্ষ */
    public const INFLUENCE = ['high', 'medium', 'low'];

    public const ATTITUDE = ['supporter', 'neutral', 'opponent'];

    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;
    use SoftDeletes;

    protected $table = 'crm_contacts';

    protected $fillable = ['company_id', 'branch_id', 'customer_id', 'lead_id', 'name', 'job_title', 'reports_to_id', 'influence', 'attitude', 'phone', 'email', 'is_primary', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'reports_to_id' => 'integer'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes();
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class)->withoutGlobalScopes();
    }
}
