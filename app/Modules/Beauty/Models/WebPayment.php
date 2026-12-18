<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Beauty D3 - one try at a gateway for a pay link. (gateway, gateway_ref) unique: one gateway transaction is booked once.
 */
class WebPayment extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const STARTED = 'started';

    public const PAID = 'paid';

    public const FAILED = 'failed';

    protected $table = 'bw_web_payments';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:4', 'raw' => 'array', 'paid_at' => 'datetime'];
    }

    /** @return list<string> */
    public function auditIgnores(): array
    {
        return ['raw'];
    }

    /** @return BelongsTo<PayLink, $this> */
    public function payLink(): BelongsTo
    {
        return $this->belongsTo(PayLink::class);
    }
}
