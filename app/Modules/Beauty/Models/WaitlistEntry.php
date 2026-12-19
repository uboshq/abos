<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ⭐ বিউটি — অপেক্ষার তালিকা — খালি হলে SMS।
 */
class WaitlistEntry extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    protected $table = 'bw_waitlist';

    public const WAITING = 'waiting';

    public const NOTIFIED = 'notified';

    public const BOOKED = 'booked';

    public const CANCELLED = 'cancelled';

    protected $guarded = ['id', 'public_id', 'company_id'];

    // ⓘ সময়গুলো UTC-র ঘড়িতে জমা (বুকিংয়ের মতো) — cast নেই, পড়ার সময় 'UTC' ধরে পার্স

    /**
     * The guest who waits. Company wall (and dealer wall), no branch wall.
     *
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }
}
