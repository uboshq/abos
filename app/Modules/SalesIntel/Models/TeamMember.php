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
 * বিক্রয় দলের একজন — SR → AM → RSM → DSM/DDSM → NSM → GM → CEO (মালিক, ২৮ নভেম্বর ২০২৬: সব কোম্পানিতে একই)।
 *
 * ⛔ উপরওয়ালা নিজের চেয়ে উঁচু পদের হতেই হবে ([[mayReportTo()]]); DSM আর DDSM একই ধাপ।
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $user_id
 * @property string $code
 * @property string $name
 * @property string|null $phone
 * @property string $position
 * @property int|null $reports_to_id
 * @property int|null $geo_unit_id
 * @property \Illuminate\Support\Carbon|null $joined_on
 * @property bool $is_active
 */
class TeamMember extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    /** পদ → ধাপ (বড় = উঁচু) */
    public const RANKS = ['sr' => 1, 'am' => 2, 'rsm' => 3, 'dsm' => 4, 'ddsm' => 4, 'nsm' => 5, 'gm' => 6, 'ceo' => 7];

    protected $table = 'si_team_members';

    protected $fillable = ['user_id', 'code', 'name', 'phone', 'position', 'reports_to_id', 'geo_unit_id', 'joined_on', 'is_active'];

    protected function casts(): array
    {
        return ['joined_on' => 'date', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<TeamMember, $this> */
    public function boss(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reports_to_id');
    }

    /** @return HasMany<TeamMember, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(self::class, 'reports_to_id');
    }

    /** @return BelongsTo<GeoUnit, $this> */
    public function geoUnit(): BelongsTo
    {
        return $this->belongsTo(GeoUnit::class);
    }

    /** `$position`-এর মানুষ কি `$boss`-এর অধীনে থাকতে পারেন — উপরওয়ালা কড়াভাবে উঁচু ধাপের; CEO-র কেউ নেই */
    public static function mayReportTo(string $position, ?self $boss): bool
    {
        $rank = self::RANKS[$position] ?? null;

        if ($rank === null) {
            return false;
        }

        if ($boss === null) {
            return true;
        }

        return (self::RANKS[$boss->position] ?? 0) > $rank;
    }
}
