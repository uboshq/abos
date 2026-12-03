<?php

declare(strict_types=1);

namespace App\Modules\Pos\Models;

use Illuminate\Database\Eloquent\Builder;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * একটা ব্যবসার ধরন (সুপারশপ, দরজা, টিন, ফার্মেসি …) — সারি, কোড নয় ([[KindCatalogue]] কেবল প্রথম বীজ)।
 * ⓘ company_id ফাঁকা = সবার জন্য; কোম্পানির নিজের ধরন হলে company_id বসে — তাই এখানে কোম্পানির সাধারণ ছাঁকনি নয়, [[visibleTo()]]।
 */
class BusinessKind extends Model
{
    use HasPublicId;
    use IsAudited;
    protected $table = 'pos_business_kinds';

    protected $fillable = ['company_id', 'key', 'group_key', 'name_bn', 'name_en', 'separate_screen', 'sort', 'is_active'];

    protected function casts(): array
    {
        return ['separate_screen' => 'boolean', 'is_active' => 'boolean', 'sort' => 'integer'];
    }

    /** সবার বীজ-ধরন আর এই কোম্পানির নিজের ধরন */
    public function scopeVisibleTo(Builder $query, int $companyId): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('company_id')->orWhere('company_id', $companyId));
    }

    public function fields(): HasMany
    {
        return $this->hasMany(KindField::class, 'business_kind_id')->orderBy('sort');
    }

    public function name(): string
    {
        return app()->getLocale() === 'bn' ? $this->name_bn : $this->name_en;
    }
}
