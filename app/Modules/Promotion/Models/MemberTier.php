<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\IsAudited;
use App\Core\Support\CompanyContext;
use Illuminate\Database\Eloquent\Model;

/**
 * ⭐ সদস্যপদের স্তর — ১২ মাসের কেনাকাটার সীমা, পয়েন্টের গুণ, ছাড় % (১৫ ডিসেম্বরের নমুনা, [[MemberTiers]])।
 *
 * @property string $min_spend
 * @property string $points_multiplier
 * @property string $discount_percent
 */
class MemberTier extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use BelongsToCompany;
    use IsAudited;

    /**
     * ⓘ শুরুর চারটা — মাইগ্রেশনে একই তালিকা হাতে লেখা; নতুন কোম্পানিতে [[ensureFor()]] বসায়।
     *
     * @var list<array<string, mixed>>
     */
    /** ⓘ রং না বাছলে — পর্দায় হাতে লেখা রং নিষেধ ([[EveryScreenObeysTheThemeTest]]), তাই এখানে। */
    public const DEFAULT_COLOUR = '#94a3b8';

    public const DEFAULTS = [
        ['code' => 'REGULAR', 'name_bn' => 'সাধারণ', 'name_en' => 'Regular', 'min_spend' => 0, 'points_multiplier' => 1, 'colour' => '#cbd5e1', 'sort' => 1],
        ['code' => 'SILVER', 'name_bn' => 'সিলভার', 'name_en' => 'Silver', 'min_spend' => 50000, 'points_multiplier' => 1.5, 'colour' => '#94a3b8', 'sort' => 2],
        ['code' => 'GOLD', 'name_bn' => 'গোল্ড', 'name_en' => 'Gold', 'min_spend' => 150000, 'points_multiplier' => 2, 'colour' => '#d4a017', 'sort' => 3],
        ['code' => 'PLATINUM', 'name_bn' => 'প্লাটিনাম', 'name_en' => 'Platinum', 'min_spend' => 300000, 'points_multiplier' => 3, 'colour' => '#6366f1', 'sort' => 4],
    ];

    protected $table = 'promotion_member_tiers';

    protected $fillable = ['company_id', 'code', 'name_bn', 'name_en', 'min_spend', 'points_multiplier', 'discount_percent', 'colour', 'sort', 'is_active'];

    protected function casts(): array
    {
        return ['min_spend' => 'decimal:4', 'points_multiplier' => 'decimal:2', 'discount_percent' => 'decimal:2', 'sort' => 'integer', 'is_active' => 'boolean'];
    }

    public function swatch(): string
    {
        return filled($this->colour) ? (string) $this->colour : self::DEFAULT_COLOUR;
    }

    public function name(): string
    {
        return app()->getLocale() === 'bn' ? ($this->name_bn ?: $this->name_en) : $this->name_en;
    }

    /** ⓘ এই কোম্পানির স্তর না থাকলে শুরুর চারটা — ⚠️ একটাও থাকলে কিছু করে না (দোকান যা মুছেছে তা ফেরে না) */
    public static function ensureFor(?int $companyId = null): void
    {
        $companyId ??= CompanyContext::id();

        if ($companyId === null || static::query()->withoutGlobalScopes()->where('company_id', $companyId)->exists()) {
            return;
        }

        foreach (self::DEFAULTS as $tier) {
            static::query()->create($tier + ['company_id' => $companyId, 'discount_percent' => 0, 'is_active' => true]);
        }
    }
}
