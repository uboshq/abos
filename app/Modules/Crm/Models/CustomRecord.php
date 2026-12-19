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
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * নিজের ধরনের একটা রেকর্ড ([[CustomObjects]])।
 *
 * ⓘ drillSourceType() উদাহরণের — প্রতিটা ধরনের ঘর আলাদা ('crm_obj_{id}'); নিজস্ব ঘরের ইঞ্জিন উদাহরণ ধরেই ডাকে
 *   ([[CustomFieldService::entityOf()]])। তাই x-ui.custom-fields (স্থির ডাক) এখানে নয় — পর্দা নিজে আঁকে।
 */
class CustomRecord extends Model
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
    use IsAudited;
    use HasPublicId;
    /* ⛔ শাখার দেয়াল */
    use ScopedToUserBranch;

    protected $table = 'crm_custom_records';

    protected $fillable = ['company_id', 'branch_id', 'object_id', 'title', 'customer_id', 'lead_id', 'owner_user_id', 'created_by'];

    /** @return BelongsTo<CustomObject, $this> */
    public function object(): BelongsTo
    {
        return $this->belongsTo(CustomObject::class, 'object_id');
    }

    public function drillSourceType(): string
    {
        return 'crm_obj_'.$this->object_id;
    }
}
