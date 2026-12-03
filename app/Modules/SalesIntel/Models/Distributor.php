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
 * ডিস্ট্রিবিউটর — একটা টেরিটরিতে বাঁধা (পরিকল্পনা §৩)।
 *
 * ⓘ `credit_limit` null = সীমা বসানো নেই; শূন্য = এক টাকাও বাকি নয় — দুটো আলাদা।
 *
 * @property int $id
 * @property int $company_id
 * @property string $code
 * @property string $name
 * @property string|null $owner_name
 * @property string|null $phone
 * @property string|null $address
 * @property int $territory_id
 * @property bool $abos_linked
 * @property string|null $abos_link_ref
 * @property string $opening_due
 * @property string|null $credit_limit
 * @property bool $is_active
 */
class Distributor extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    protected $table = 'si_distributors';

    protected $fillable = ['code', 'name', 'owner_name', 'phone', 'address', 'territory_id', 'abos_linked', 'abos_link_ref', 'opening_due', 'credit_limit', 'is_active'];

    protected function casts(): array
    {
        return ['abos_linked' => 'boolean', 'is_active' => 'boolean', 'opening_due' => 'decimal:4', 'credit_limit' => 'decimal:4'];
    }

    /** @return BelongsTo<GeoUnit, $this> */
    public function territory(): BelongsTo
    {
        return $this->belongsTo(GeoUnit::class, 'territory_id');
    }

    /** @return HasMany<SalesRoute, $this> */
    public function routes(): HasMany
    {
        return $this->hasMany(SalesRoute::class);
    }

    /** @return HasMany<Outlet, $this> */
    public function outlets(): HasMany
    {
        return $this->hasMany(Outlet::class);
    }
}
