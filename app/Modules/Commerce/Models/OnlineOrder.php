<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserDealers;
use App\Core\Support\ViewedBranch;
use App\Models\Branch;
use App\Modules\Commerce\Support\Fulfilment;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\Sales\Models\SalesOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * অনলাইন অর্ডার — বিক্রয় আদেশের অনলাইন খোলস (D2, 18 Dec 2026)।
 *
 * ⛔ মাল, দাম, অঙ্ক আর মজুদ ধরা এখানে নেই — সব [[SalesOrder]]-এ; এখানে কেবল দোকান, পৌঁছানো, ঠিকানা, ঝুঁকি আর ধাপ।
 *
 * @property OnlineOrderStatus $status
 * @property Fulfilment $fulfilment
 * @property string|null $pay_token
 * @property string $payment_state
 * @property string $pay_mode prepaid|cod|account
 * @property string|null $buyer_ref ক্রেতার নিজের PO নম্বর (D5গ)
 * @property int|null $zone_id
 * @property string $delivery_charge D4 — জোনের ডেলিভারি চার্জ, অর্ডার নেওয়ার সময়ের
 */
class OnlineOrder extends Model
{
    use \App\Core\Concerns\ScopedToUserDealers;
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    // ⛔ ডিলারের দেয়াল — বিক্রয়কর্মী কেবল নিজের ডিলারের অনলাইন অর্ডার দেখেন, বিক্রয় আদেশের মতোই (sv23 লাল)
    use ScopedToUserDealers;

    protected $table = 'commerce_orders';

    public const PREPAID = 'prepaid';

    public const COD = 'cod';

    /** ⭐ D5গ — প্রাতিষ্ঠানিক ক্রেতার বাকিতে অর্ডার; বাকির সীমা সবসময় দেখা হয়, কুরিয়ারে COD নেই */
    public const ON_ACCOUNT = 'account';

    protected $fillable = [
        'company_id', 'storefront_id', 'sales_order_id', 'customer_id', 'warehouse_id', 'fulfilment', 'channel', 'source', 'click_ids', 'status',
        'ship_name', 'ship_phone', 'ship_address', 'ship_area', 'zone_id', 'delivery_charge', 'free_delivery_rule_id', 'delivery_waived', 'pickup_branch_id', 'risk_score', 'risk_reasons', 'note',
        'ready_at', 'handed_over_at', 'cancelled_at', 'cancel_reason', 'held_at', 'hold_reason', 'held_by', 'pickup_code', 'pickup_code_misses', 'pickup_code_renewals', 'pickup_code_renewed_on', 'pay_token', 'payment_state', 'pay_mode', 'buyer_ref', 'created_by',
        // ⭐ D7 — কুইক কমার্স: হাব, কথা দেওয়া সময়, তোলা
        'hub_id', 'promised_at', 'pick_started_at', 'picked_at', 'picked_by',
        // ⭐ D6 Flow — নিয়মের বসানো ট্যাগ
        'tags', 'kits', 'slot_date', 'slot_window', 'expected_on', 'terms_slug', 'terms_accepted_at', 'terms_hash', 'unpaid_reminded_at', 'coupon_code', 'coupon_discount', 'points_used', 'points_discount', 'is_gift', 'gift_message', 'gift_wrap',
        // ⭐ D6 মাল্টি-কারেন্সি — ক্রেতা কোন মুদ্রা/হারে দেখেছিলেন
        'shown_currency', 'shown_rate',
        // ⭐ ক্রেতার BIN ([[BuyerBin]])
        'buyer_bin',
        // ⭐ গ্যাপ ৫০ — কোন কর্মী দেখভাল করছেন
        'assigned_to', 'assigned_at',
    ];

    /** ⛔ লিংকের গোপন অংশ কোনো JSON-এ (API, webhook) যায় না */
    // ⭐ গ্যাপ ৩২ — নেওয়ার কোডও গোপন ([[PickupCodes]])
    protected $hidden = ['pay_token', 'pickup_code'];

    /** ⛔ লিংকের গোপন অংশ অডিটের ঘর-ধরা ইতিহাসেও নয় — AuditEngine $hidden দেখে না */
    public function auditIgnores(): array
    {
        return ['pay_token', 'pickup_code'];
    }

    /**
     * ⭐ হেডারের শাখার অর্ডারগুলোর id — অর্ডার ধরে চলা তালিকার whereIn('online_order_id', …)-এ।
     *
     * @return Builder<static>
     */
    public static function viewedIds(): Builder
    {
        return static::query()->inViewedBranch()->select('commerce_orders.id');
    }

    /**
     * ⭐ হেডারের শাখা: দোকানের শাখার অর্ডার, আর এই শাখা থেকে নিতে আসা (pickup) অর্ডার — অন্য শাখার দোকানের হলেও।
     * ⓘ মুছে ফেলা দোকানের অর্ডারও থাকে (withTrashed)।
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeInViewedBranch(Builder $query): Builder
    {
        return $query->where(fn ($w) => $w
            ->whereHas('storefront', fn ($s) => $s->withTrashed()->inViewedBranch())
            ->orWhere(fn ($p) => $p->whereNotNull('commerce_orders.pickup_branch_id')
                ->where(fn ($x) => ViewedBranch::narrow($x, 'commerce_orders.pickup_branch_id'))));
    }

    protected function casts(): array
    {
        return [
            'fulfilment' => Fulfilment::class,
            'status' => OnlineOrderStatus::class,
            'risk_score' => 'integer',
            'coupon_discount' => 'decimal:4',
            'points_discount' => 'decimal:4',
            'points_used' => 'decimal:4',
            'risk_reasons' => 'array',
            // ⭐ দোকানের রাখা দর ("line_no:product_id" => দর) — [[ShopAgreedRates]]
            'placed_rates' => 'array',
            // ⭐ D6গ — বিজ্ঞাপনের ক্লিকের চিহ্ন
            'click_ids' => 'array',
            'tags' => 'array',
            'assigned_to' => 'integer',
            'assigned_at' => 'datetime',
            'kits' => 'array',
            'slot_date' => 'date',
            'expected_on' => 'date',
            'terms_accepted_at' => 'datetime',
            'unpaid_reminded_at' => 'datetime',
            // ⭐ বুকিংয়ের উত্তর হারিয়েছে ([[Shipments::settleUnsure()]])
            'ship_unsure_at' => 'datetime',
            // ⭐ E7 — উপহার ([[GiftOptions]])
            'is_gift' => 'boolean',
            'gift_wrap' => 'boolean',
            'ready_at' => 'datetime',
            'handed_over_at' => 'datetime',
            'cancelled_at' => 'datetime',
            // ⭐ ফ্রি ডেলিভারি ([[FreeDelivery]])
            'delivery_waived' => 'decimal:4',
            'delivery_charge' => 'decimal:4',
            // ⓘ বিদেশি মুদ্রার হার — কলামের মতোই ছয় ঘর
            'shown_rate' => 'decimal:6',
            // ⭐ গ্যাপ ৪৬ — ক্রেতার ঠিকানা বদল ([[BuyerAddressFix]])
            'address_changed_at' => 'datetime',
            'address_changes' => 'integer',
            // ⭐ গ্যাপ ২৯ — আটকে রাখা ([[OrderHolds]])
            'held_at' => 'datetime',
            // ⭐ গ্যাপ ৩২ — নেওয়ার কোড এনক্রিপ্ট করা
            'pickup_code' => 'encrypted',
            'pickup_code_misses' => 'integer',
            'pickup_code_renewals' => 'integer',
            'pickup_code_renewed_on' => 'date',
            'promised_at' => 'datetime',
            'pick_started_at' => 'datetime',
            'picked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Hub, $this> */
    public function hub(): BelongsTo
    {
        return $this->belongsTo(Hub::class);
    }

    /** @return BelongsTo<Storefront, $this> */
    public function storefront(): BelongsTo
    {
        return $this->belongsTo(Storefront::class);
    }

    /** @return BelongsTo<SalesOrder, $this> */
    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    /**
     * ⭐ চালান বাকি — বাতিল নয়, আর আদেশের মাল পুরো চালানে যায়নি (CO, 20 Dec 2026: হাতে দেওয়া চালান ছাড়াই চাপা যেত, পাতায় কোনো চিহ্ন ছিল না)।
     * ⓘ চালান আর বিল Sales-এর পর্দায়, আদেশ ধরে ([[OnlineOrders::handOver()]]); আদেশের অগ্রগতি Sales নিজে লেখে।
     */
    public function challanPending(): bool
    {
        if ($this->status === OnlineOrderStatus::CANCELLED) {
            return false;
        }

        $progress = $this->salesOrder()->value('delivery_status');

        return $progress !== null && $progress !== \App\Modules\Sales\Support\SalesOrderStatus::FULL;
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** ⭐ গ্যাপ ৫০ — যে কর্মীকে অর্ডারটা দেওয়া @return BelongsTo<\App\Models\User, $this> */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'assigned_to');
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function pickupBranch(): BelongsTo
    {
        return $this->belongsTo(Branch::class, 'pickup_branch_id');
    }
}
