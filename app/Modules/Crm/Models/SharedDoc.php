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
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** বিক্রয়কর্মীর ভাগ করা PDF — লিংকের চাবি (sha256), মেয়াদ, বাতিল; প্রতিটি দেখা [[DocView]] ([[DocViews]])। */
class SharedDoc extends Model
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
    use ScopedToUserBranch;

    protected $table = 'crm_shared_docs';

    protected $fillable = ['company_id', 'branch_id', 'title', 'lead_id', 'customer_id', 'opportunity_id', 'token_hash', 'expires_at', 'revoked_at', 'created_by'];

    protected $hidden = ['token_hash'];

    protected $casts = ['expires_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function isLive(): bool
    {
        return $this->revoked_at === null && $this->expires_at->isFuture();
    }

    public function views(): HasMany
    {
        return $this->hasMany(DocView::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
