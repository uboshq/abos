<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasDocumentStatus;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Contracts\Drillable;
use App\Core\Support\DocumentStatus;
use App\Models\Branch;
use App\Models\User;
use App\Modules\Inventory\Models\Warehouse;
use App\Modules\MasterData\Models\Location;
use App\Modules\MasterData\Models\Vehicle;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * শিপমেন্ট — একটা গাড়ির একটা দিন।
 *
 * খসড়া মানে গাড়ি লোড হচ্ছে, নিশ্চিত মানে বেরিয়ে গেছে, সম্পন্ন মানে
 * ফিরেছে ও প্রতিটা চালানের হিসাব বুঝে নেওয়া হয়েছে।
 *
 * স্টকে বা খতিয়ানে এই কাগজ কিছুই বসায় না — মাল আগেই চালানে বেরিয়েছে।
 * এটার কাজ একটাই, আর সেটা কম নয়: **যা ফেরেনি তার নাম বলা**।
 *
 * @property \Illuminate\Support\Carbon $trx_date
 * @property \Illuminate\Support\Carbon|null $dispatched_at
 * @property \Illuminate\Support\Carbon|null $returned_at
 * @property \Illuminate\Support\Carbon|null $cancelled_at
 */
class Shipment extends Model implements \App\Core\Contracts\ExplainsItsCostVoucher, Drillable
{
    use BelongsToCompany;
    use HasDocumentStatus;
    use HasPublicId;
    use IsAudited;
    // ⭐ বিক্রয়কর্মী কেবল নিজের বাঁধা ডিলারের কাগজ দেখেন — ⛔১৬, ২ অক্টোবর ২০২৬ ([[DealerScope]])
    use \App\Core\Concerns\ScopedToUserDealers;
    use ScopedToUserBranch;
    use SoftDeletes;
    use \App\Modules\Sales\Models\Concerns\TellsTheDeliveryStage;

    protected $table = 'sal_shipments';

    /**
     * ⭐ ট্রিপের নিজের ডিলার নেই — যে ট্রিপে দেখা ডিলারের অন্তত একটা চালান, কেবল সেটা (⛔১৬)।
     * ⓘ ট্রিপের ভিতরের চালান-তালিকা চালানের নিজের দেয়ালে ছাঁকা, তাই অন্যের চালান সেখানেও নেই।
     */
    public function applyDealerWall(Builder $builder, \Illuminate\Database\Query\Builder $dealerIds): void
    {
        $builder->whereExists(fn ($q) => $q->selectRaw('1')
            ->from('sal_shipment_lines as dw_l')
            ->whereColumn('dw_l.shipment_id', $this->getTable().'.id')
            ->whereIn('dw_l.delivery_challan_id', self::challansOfDealers($dealerIds)));
    }

    protected $fillable = [
        'company_id', 'branch_id', 'financial_year_id', 'document_no',
        'trx_date', 'warehouse_id', 'vehicle_id', 'vehicle_no',
        // ⭐ চালকের ফোন আর বাহক — ধাপ ৪ (৬ অক্টোবর ২০২৬)
        'driver_name', 'driver_phone', 'helper_name', 'carrier_name',
        'route_location_id', 'opening_km', 'closing_km',
        'dispatched_at', 'returned_at',
        'status', 'narration', 'created_by',
        'cancelled_by', 'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'trx_date' => 'date',
            'dispatched_at' => 'datetime',
            'returned_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'opening_km' => 'decimal:4',
            'closing_km' => 'decimal:4',
            /* টাকা float নয় — [[MoneyIsNeverAFloatTest]] */
            'transport_cost' => 'decimal:4',
        ];
    }

    /** @return HasMany<ShipmentLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(ShipmentLine::class)->orderBy('line_no');
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<Location, $this> */
    public function route(): BelongsTo
    {
        return $this->belongsTo(Location::class, 'route_location_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * ⭐ ট্রিপের ভাড়া — বাহক আর ভাড়ার ভাউচার (মালিক, ৭ অক্টোবর ২০২৬; সিদ্ধান্ত ঘ; [[FarePayment]])।
     * ⓘ ভাড়ার ঘরগুলো fillable নয়: কেবল সেবা বসায় (forceFill), অনুরোধের ভর-বসানো দিয়ে নয়।
     *
     * @return BelongsTo<\App\Modules\Supplier\Models\Supplier, $this>
     */
    public function carrier(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Supplier\Models\Supplier::class, 'carrier_id');
    }

    /** @return BelongsTo<\App\Modules\Accounts\Models\Voucher, $this> */
    public function fareVoucher(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\Accounts\Models\Voucher::class, 'fare_voucher_id');
    }

    /**
     * কাগজে যে নম্বরটা ছাপা হবে।
     *
     * বহরের গাড়ির নম্বর মাস্টার থেকে, কারণ নম্বরপ্লেট বদলালে একবার
     * শোধরালেই পুরনো ট্রিপগুলোও ঠিক নম্বর দেখায় — চালানে ঠিক এই একই
     * যুক্তি।
     */
    public function vehiclePlate(): string
    {
        return $this->vehicle?->registration_no ?? (string) $this->vehicle_no;
    }

    /**
     * চালকের নাম।
     *
     * ── কেন কর্মী তালিকার সারি নয় ───────────────────────────────────
     * প্রথমে `hr_employees`-এ FK ছিল, যাতে চালক ধরে যোগ করা যায়।
     * সীমানার পরীক্ষা ধরল — বিক্রয় Hr-এর ভেতরে হাত দিচ্ছে, অঘোষিত।
     * ঘোষণা করলে সেটা একটা মিথ্যা কথা হত: বিক্রয় করতে বেতনের খাতা
     * লাগে না। আর ভাড়ার গাড়ির চালক কর্মীই নন।
     *
     * চালান ও গাড়ির মাস্টার দুইটাই চালককে নাম হিসেবেই রাখে; ট্রিপও
     * তাই রাখে।
     */
    public function driverName(): string
    {
        return (string) $this->driver_name;
    }

    /**
     * পথে থাকা গাড়ি — বেরিয়েছে, ফেরেনি।
     *
     * এটাই "এখন কোন কোন গাড়ি বাইরে" প্রশ্নটার উত্তর, আর ওটাই দিনের
     * মাঝামাঝি সবচেয়ে বেশি জিজ্ঞাসিত।
     */
    public function scopeOnTheRoad(Builder $query): Builder
    {
        return $query->where('status', DocumentStatus::CONFIRMED);
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('document_no', 'like', "%{$term}%")
                ->orWhere('vehicle_no', 'like', "%{$term}%")
                ->orWhere('driver_name', 'like', "%{$term}%")
                ->orWhereHas('vehicle', fn (Builder $v) => $v->where('registration_no', 'like', "%{$term}%"));
        });
    }

    // ── Drillable ───────────────────────────────────────────────────────

    public static function drillSourceType(): string
    {
        return 'shipment';
    }

    public function drillDocumentNo(): string
    {
        return $this->document_no;
    }

    public function drillLabel(): string
    {
        $plate = $this->vehiclePlate();

        return $plate === '' ? $this->document_no : $plate;
    }

    public function drillRoute(): array
    {
        return ['sales.shipment.show', ['shipment' => $this->id]];
    }

    /** ⭐ ট্রাকের ভাড়ার ভাউচার খুললে — সব চালান আর সব পয়েন্টসহ (মালিক, ২১ নভেম্বর ২০২৬; [[CostNarration::facts()]]) */
    public function costVoucherFacts(): array
    {
        return app(\App\Modules\Sales\Services\CostNarration::class)->facts($this);
    }
}
