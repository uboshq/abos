<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * এলাকার গাছের একটা ঘর — বিভাগ → অঞ্চল → এলাকা → টেরিটরি (পরিকল্পনা §৩)।
 *
 * ⓘ একটাই টেবিল, `parent_id` দিয়ে গাছ — স্তর বাড়লে (যেমন "উপ-অঞ্চল") টেবিল বাড়ে না, কেবল `LEVELS`।
 * ⛔ স্তর লাফানো যায় না: টেরিটরির বাবা এলাকা, এলাকার বাবা অঞ্চল … ([[canBeChildOf()]])।
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $parent_id
 * @property string $level
 * @property string $code
 * @property string|null $name_bn
 * @property string|null $name_en
 * @property int|null $manager_user_id
 * @property bool $is_active
 */
class GeoUnit extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    /** উপর থেকে নিচে */
    public const LEVELS = ['division', 'region', 'area', 'territory'];

    protected $table = 'si_geo_units';

    protected $fillable = ['parent_id', 'level', 'code', 'name_bn', 'name_en', 'manager_user_id', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<GeoUnit, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<GeoUnit, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return BelongsTo<User, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'manager_user_id');
    }

    /** এই স্তরের ঠিক উপরের স্তর; বিভাগের কেউ নেই */
    public static function parentLevelOf(string $level): ?string
    {
        $i = array_search($level, self::LEVELS, true);

        return $i === false || $i === 0 ? null : self::LEVELS[$i - 1];
    }

    /** `$level`-এর ঘর কি `$parent`-এর নিচে বসতে পারে — ঠিক এক স্তর নিচে হলেই, বিভাগ হলে বাবা ছাড়া */
    public static function canBeChildOf(string $level, ?self $parent): bool
    {
        if (! in_array($level, self::LEVELS, true)) {
            return false;
        }

        $wanted = self::parentLevelOf($level);

        return $wanted === null ? $parent === null : $parent !== null && $parent->level === $wanted;
    }
}
