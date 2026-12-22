<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\ListedInViewedBranch;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * ⭐ রেস্টুরেন্টের অর্ডার — টেবিলের খোলা হিসাব, নিয়ে যাওয়া বা ডেলিভারি ([[RestaurantOrders]]; ১৭ ডিসেম্বর ২০২৬)।
 *
 * @property int $id
 * @property int $branch_id
 * @property string|null $order_no
 * @property string $kind
 * @property int|null $table_id
 * @property int $covers
 * @property int|null $customer_id
 * @property int|null $waiter_id
 * @property int|null $menu_card_id
 * @property string $status
 * @property string|null $delivery_state
 * @property int|null $sales_invoice_id
 * @property \Illuminate\Support\Carbon|null $billed_at
 * @property \Illuminate\Support\Carbon|null $paid_at
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class RestOrder extends Model
{
    use \App\Core\Concerns\ScopedToUserDealers;
    use ListedInViewedBranch;
    // ⭐ শাখার দেয়াল — তালিকায় ছাঁকাই যথেষ্ট ছিল না, সরাসরি ঠিকানায় অন্য শাখার কাগজ খুলত (২২ ডিসেম্বর ২০২৬)
    use ScopedToUserBranch;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;

    public const DINE_IN = 'dine_in';

    public const TAKEAWAY = 'takeaway';

    public const DELIVERY = 'delivery';

    /** @var list<string> */
    public const KINDS = [self::DINE_IN, self::TAKEAWAY, self::DELIVERY];

    public const OPEN = 'open';

    public const BILLED = 'billed';

    public const PAID = 'paid';

    public const CANCELLED = 'cancelled';

    /** @var list<string> */
    public const STATUSES = [self::OPEN, self::BILLED, self::PAID, self::CANCELLED];

    /** ⓘ টেবিল দখলে রাখে যে অবস্থাগুলো */
    public const LIVE = [self::OPEN, self::BILLED];

    /** ⓘ "কিচেনের টিকিট" কোন উৎস থেকে — প্রতিটা লাইন একবারই রান্নাঘরে যায় */
    public const KITCHEN_SOURCE = 'rest_order_line';

    protected $table = 'rest_orders';

    protected $fillable = ['company_id', 'branch_id', 'order_no', 'kind', 'table_id', 'covers', 'customer_id', 'guest_name', 'guest_phone',
        'waiter_id', 'menu_card_id', 'status', 'note', 'delivery_address', 'rider_name', 'rider_phone', 'delivery_state',
        'dispatched_at', 'delivered_at', 'sales_invoice_id', 'billed_at', 'paid_at', 'cancel_reason', 'opened_by',
        // ⭐ ভাগ করা বিল আর টিপ (মালিক, ২২ ডিসেম্বর ২০২৬)
        'split_of_id', 'tip_amount', 'tip_voucher_id'];

    protected function casts(): array
    {
        return ['covers' => 'integer', 'tip_amount' => 'decimal:4', 'billed_at' => 'datetime', 'paid_at' => 'datetime', 'dispatched_at' => 'datetime', 'delivered_at' => 'datetime'];
    }

    public function isLive(): bool
    {
        return in_array($this->status, self::LIVE, true);
    }

    /** ⓘ বাতিল না-হওয়া লাইনের মোট (ভ্যাট/ছাড় কাউন্টারের বিলে) */
    public function total(): string
    {
        $sum = '0';
        foreach ($this->lines as $line) {
            if ($line->voided_at === null) {
                $sum = bcadd($sum, bcmul((string) $line->qty, (string) $line->rate, 4), 4);
            }
        }

        return $sum;
    }

    /** the whole filtered list's money (every page): the live (not voided) lines of its orders */
    public static function grandOf(\Illuminate\Database\Eloquent\Builder $orders): array
    {
        $ids = (clone $orders)->reorder()->select('rest_orders.id');

        return ['total' => (string) (\App\Modules\Restaurant\Models\RestOrderLine::query()->whereIn('order_id', $ids)->whereNull('voided_at')
            ->selectRaw('COALESCE(SUM(qty * rate), 0) as t')->value('t') ?? '0')];
    }

    public function minutesOpen(): int
    {
        return $this->created_at === null ? 0 : (int) $this->created_at->diffInMinutes(now());
    }

    /** @return HasMany<RestOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(RestOrderLine::class, 'order_id')->orderBy('course')->orderBy('id');
    }

    /** @return BelongsTo<DiningTable, $this> */
    public function table(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'table_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function waiter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'waiter_id');
    }

    /** @return BelongsTo<MenuCard, $this> */
    public function card(): BelongsTo
    {
        return $this->belongsTo(MenuCard::class, 'menu_card_id');
    }

    /** @return BelongsTo<SalesInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }
}
