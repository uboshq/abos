<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * পার্সেলের একটা খবর (D4, 20 Dec 2026) — কেবল যোগ হয়, বদলায় না।
 *
 * @property string $status
 * @property string|null $said
 * @property string $via
 */
class ShipmentEvent extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const UPDATED_AT = null;

    protected $table = 'commerce_shipment_events';

    protected $fillable = ['company_id', 'shipment_id', 'status', 'said', 'via', 'raw'];

    protected function casts(): array
    {
        return ['raw' => 'array'];
    }
}
