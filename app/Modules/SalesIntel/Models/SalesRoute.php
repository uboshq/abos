<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * রুট — কোন ডিস্ট্রিবিউটরের, কোন SR-এর, সপ্তাহের কোন দিন (পরিকল্পনা §৩)।
 *
 * ⓘ নাম `SalesRoute`, `Route` নয় — Laravel-এর Route facade-এর সাথে গুলিয়ে না যায়।
 * ⓘ `weekday` ISO-8601: 1 = সোমবার … 7 = রবিবার; null = নির্দিষ্ট দিন নেই।
 *
 * @property int $id
 * @property int $company_id
 * @property int $distributor_id
 * @property int|null $sr_member_id
 * @property string $code
 * @property string $name
 * @property int|null $weekday
 * @property bool $is_active
 */
class SalesRoute extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    protected $table = 'si_routes';

    protected $fillable = ['distributor_id', 'sr_member_id', 'code', 'name', 'weekday', 'is_active'];

    protected function casts(): array
    {
        return ['weekday' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Distributor, $this> */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /** @return BelongsTo<TeamMember, $this> */
    public function sr(): BelongsTo
    {
        return $this->belongsTo(TeamMember::class, 'sr_member_id');
    }

    /** @return HasMany<Outlet, $this> */
    public function outlets(): HasMany
    {
        return $this->hasMany(Outlet::class, 'route_id')->orderBy('route_sequence');
    }
}
