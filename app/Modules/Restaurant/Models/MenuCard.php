<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasActiveState;
use App\Core\Concerns\IsAudited;
use App\Models\Branch;
use App\Core\Services\DataScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ মেনু কার্ড — সকালের নাস্তা, দুপুর, রাত, সারাদিন… (১৭ ডিসেম্বর ২০২৬; [[MenuCardController]])।
 * ⓘ `days` = ISO সপ্তাহের দিন ১ (সোম) … ৭ (রবি); সময় ফাঁকা = সারাদিন; শেষের সময় শুরুর আগে = মাঝরাত পেরোয়।
 *
 * @property int $id
 * @property int|null $branch_id
 * @property string $code
 * @property string|null $name_bn
 * @property string $name_en
 * @property string $channel
 * @property string $days
 * @property string|null $starts_at
 * @property string|null $ends_at
 * @property bool $is_active
 */
class MenuCard extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use BelongsToCompany;
    use HasActiveState;
    use IsAudited;

    /** @var list<string> */
    public const CHANNELS = ['all', 'dine_in', 'takeaway', 'delivery'];

    protected $table = 'rest_menu_cards';

    protected $fillable = ['company_id', 'branch_id', 'code', 'name_bn', 'name_en', 'channel', 'days', 'starts_at', 'ends_at', 'is_active', 'sort'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'sort' => 'integer'];
    }

    public function name(?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'bn' && filled($this->name_bn) ? (string) $this->name_bn : $this->name_en;
    }

    /** ⭐ এই মুহূর্তে, এই পথে কার্ডটা চলে কি না। */
    /**
     * ⓘ সব শাখার কার্ড (branch_id নেই) আর মানুষটার দেখার শাখার কার্ড — অন্য শাখারটা নয়।
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeInReach(Builder $query): Builder
    {
        $ids = app(DataScope::class)->viewBranchIds(auth()->user());

        return $query->when($ids !== null, fn ($q) => $q->where(fn ($w) => $w->whereNull('rest_menu_cards.branch_id')->orWhereIn('rest_menu_cards.branch_id', $ids)));
    }

    public function isOpenAt(CarbonInterface $at, string $channel = 'all'): bool
    {
        if (! $this->is_active || ! str_contains($this->days, (string) $at->isoWeekday())) {
            return false;
        }
        if ($channel !== 'all' && $this->channel !== 'all' && $this->channel !== $channel) {
            return false;
        }
        if ($this->starts_at === null || $this->ends_at === null) {
            return true;
        }

        $now = $at->format('H:i:s');
        $from = substr((string) $this->starts_at, 0, 8);
        $to = substr((string) $this->ends_at, 0, 8);

        return $from <= $to ? ($now >= $from && $now < $to) : ($now >= $from || $now < $to);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<MenuCardItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(MenuCardItem::class)->orderBy('section')->orderBy('sort')->orderBy('id');
    }
}
