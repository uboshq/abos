<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * দোকান (আউটলেট) — কোন ডিস্ট্রিবিউটরের, কোন রুটে, রুটে কত নম্বরে (পরিকল্পনা §৩)।
 *
 * ⛔ রুট থাকলে সেটা একই ডিস্ট্রিবিউটরের হতে হবে — অন্যের রুটে দোকান বসে না (ফর্মের যাচাই, ধাপ ২-এর পর্দায়)।
 *
 * @property int $id
 * @property int $company_id
 * @property string $code
 * @property string $name
 * @property string|null $keeper_name
 * @property string|null $phone
 * @property string $kind
 * @property string|null $address
 * @property int $distributor_id
 * @property int|null $route_id
 * @property int|null $route_sequence
 * @property bool $is_active
 */
class Outlet extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    public const KINDS = ['grocery', 'supershop', 'pharmacy', 'wholesale', 'other'];

    protected $table = 'si_outlets';

    protected $fillable = ['code', 'name', 'keeper_name', 'phone', 'kind', 'address', 'distributor_id', 'route_id', 'route_sequence', 'is_active'];

    protected function casts(): array
    {
        return ['route_sequence' => 'integer', 'is_active' => 'boolean'];
    }

    /** @return BelongsTo<Distributor, $this> */
    public function distributor(): BelongsTo
    {
        return $this->belongsTo(Distributor::class);
    }

    /** @return BelongsTo<SalesRoute, $this> */
    public function route(): BelongsTo
    {
        return $this->belongsTo(SalesRoute::class, 'route_id');
    }
}
