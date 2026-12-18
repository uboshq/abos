<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** ⭐ D6 Flow — একটা ঘটনায় একটা flow একবার: done | skipped (শর্ত মেলেনি) | failed */
class FlowRun extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const UPDATED_AT = null;

    protected $table = 'commerce_flow_runs';

    protected $fillable = ['company_id', 'flow_id', 'online_order_id', 'event', 'status', 'note'];

    /** @return BelongsTo<Flow, $this> */
    public function flow(): BelongsTo
    {
        return $this->belongsTo(Flow::class);
    }

    /** @return BelongsTo<OnlineOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(OnlineOrder::class, 'online_order_id');
    }
}
