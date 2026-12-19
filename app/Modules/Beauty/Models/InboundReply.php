<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use Illuminate\Database\Eloquent\Model;

/**
 * Beauty plan rows 17/73 - a guest's "1" / "2" reply and what it did ([[\App\Modules\Beauty\Services\Digital\TwoWayReplies]]).
 */
class InboundReply extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const CONFIRM = 'confirm';

    public const CANCEL = 'cancel';

    /** what the reply did */
    public const CONFIRMED = 'confirmed';

    public const CANCELLED = 'cancelled';

    public const ALREADY = 'already';

    /** the desk must look: several bookings, a deposit or clinical check still owed, or the flow refused */
    public const FOR_DESK = 'for_desk';

    /** ⭐ "STOP" — বিজ্ঞাপন বন্ধ ([[\App\Modules\Beauty\Services\Digital\StopReplies]]) */
    public const STOP = 'stop';

    public const OPTED_OUT = 'opted_out';

    public const OUTCOMES = [self::CONFIRMED, self::CANCELLED, self::ALREADY, self::FOR_DESK, self::OPTED_OUT];

    protected $table = 'bw_inbound_replies';

    protected $guarded = ['id', 'public_id', 'company_id'];

    protected function casts(): array
    {
        return ['seen_at' => 'datetime'];
    }
}
