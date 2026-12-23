<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * ⭐ টেবিল বুকিং ([[TableBookings]]; ১৭ ডিসেম্বর ২০২৬)।
 *
 * @property int $id
 * @property int $branch_id
 * @property int|null $table_id
 * @property string $guest_name
 * @property string $guest_phone
 * @property int $party_size
 * @property Carbon $starts_at
 * @property int $minutes
 * @property string $status
 * @property int|null $order_id
 */
class TableBooking extends Model
{
    use \App\Core\Concerns\HasPublicId;
    use \App\Core\Concerns\ScopedToUserDealers;
    use ListedInViewedBranch;
    // ⭐ শাখার দেয়াল — তালিকায় ছাঁকাই যথেষ্ট ছিল না, সরাসরি ঠিকানায় অন্য শাখার কাগজ খুলত (২২ ডিসেম্বর ২০২৬)
    use ScopedToUserBranch;
    use BelongsToCompany;
    use IsAudited;

    public const BOOKED = 'booked';

    public const SEATED = 'seated';

    public const NO_SHOW = 'no_show';

    public const CANCELLED = 'cancelled';

    /** @var list<string> */
    public const STATUSES = [self::BOOKED, self::SEATED, self::NO_SHOW, self::CANCELLED];

    protected $table = 'rest_bookings';

    protected $fillable = ['company_id', 'branch_id', 'table_id', 'customer_id', 'guest_name', 'guest_phone', 'party_size',
        'starts_at', 'minutes', 'status', 'note', 'order_id', 'created_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'party_size' => 'integer', 'minutes' => 'integer'];
    }

    public function endsAt(): Carbon
    {
        return $this->starts_at->copy()->addMinutes($this->minutes);
    }

    /** @return BelongsTo<DiningTable, $this> */
    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'table_id');
    }

    /** @return BelongsTo<RestOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(RestOrder::class, 'order_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
