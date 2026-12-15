<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * একটা পিস — তার নিজের নম্বর, নিজের ওয়ারেন্টি, নিজের গল্প।
 *
 * ── ⓘ লট থাকতে সিরিয়াল কেন ──────────────────────────────────────────
 * লট একটা **দল**: একসাথে আসা পঞ্চাশ বস্তা, একটাই মেয়াদ। ⚠️ ওতে রিকলের
 * উত্তর মেলে (*"ঐ চালানটা কোথায় গেল"*), ⛔ কিন্তু ওয়ারেন্টির নয়:
 * *"এই একটা পিস কবে কার কাছে গেল"*।
 *
 * ⓘ লট দিয়ে উত্তর দিতে গেলে বলতে হত *"এই পঞ্চাশটার কোনো একটা"*, আর
 * ওটা কোনো উত্তর নয়।
 *
 * ── ⚠️ এখানে কোনো "কত আছে" নেই ──────────────────────────────────────
 * ⓘ প্রতিটা সারি **একটা পিস**, তাই গুনতি মানে সারি গোনা। ⛔ একটা
 * পরিমাণের ঘর রাখলে সেটা একই সত্যের দ্বিতীয় কপি হত — ঠিক যে কারণে
 * [[Batch]]-এও ওরকম কোনো ঘর নেই।
 *
 * @property \Illuminate\Support\Carbon|null $received_on
 * @property \Illuminate\Support\Carbon|null $issued_on
 * @property \Illuminate\Support\Carbon|null $warranty_from
 * @property \Illuminate\Support\Carbon|null $warranty_to
 */
class SerialNumber extends Model
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    protected $table = 'inv_serial_numbers';

    /**
     * ⭐ একটা পিস এখন কোথায়।
     *
     * ── ⓘ তিনটাই, আর তিনটাই আলাদা প্রশ্নের উত্তর ─────────────────────
     *   `in_stock` — গুদামে, বেচা যায়
     *   `sold`     — গ্রাহকের কাছে; ওয়ারেন্টির ঘড়ি চলছে
     *   `returned` — ফেরত এসেছে, আর এখনো সিদ্ধান্ত হয়নি
     *
     * ⚠️ `scrapped` নেই, ইচ্ছাকৃতভাবে: ⛔ নষ্ট হওয়া পিসের সিদ্ধান্তটা
     * গুণমান পরিদর্শনের কাগজে ([[QualityInspection]]), আর একই সিদ্ধান্ত
     * দুই জায়গায় রাখলে একদিন দুইটা আলাদা কথা বলত।
     */
    public const IN_STOCK = 'in_stock';

    public const SOLD = 'sold';

    public const RETURNED = 'returned';

    /**
     * ⭐ পুরনো কেনা যন্ত্র — গুদামে, কিন্তু QC বাকি; ⛔ বেচা যায় না (মালিক, ১১ ডিসেম্বর ২০২৬; NEXUS-এর একই নিয়ম)।
     * ⓘ QC পাস হলে `in_stock` ([[SerialNumberService::passQc()]]), না হলে মেরামতে।
     */
    public const IN_QC = 'in_qc';

    /** ⓘ QC-তে আটকে মেরামতে গেছে — ফিরলে আবার QC; ⛔ বেচা যায় না */
    public const IN_REPAIR = 'in_repair';

    /**
     * ⭐ গ্রাহকের ওয়ারেন্টি-দাবিতে ফিরেছে — দোকানে বা কোম্পানির সার্ভিসে (POS warranty/RMA, ১২ ডিসেম্বর ২০২৬)।
     * ⛔ বেচা যায় না; দাবি বন্ধ হলে আবার `sold` (গ্রাহককে ফেরত) বা `returned` (বদলে দেওয়া হয়েছে) — [[RmaService]]।
     */
    public const IN_RMA = 'in_rma';

    /** @var list<string> */
    public const STATES = [self::IN_STOCK, self::SOLD, self::RETURNED, self::IN_QC, self::IN_REPAIR, self::IN_RMA];

    public const NEW = 'new';

    public const USED = 'used';

    protected $fillable = [
        'company_id', 'product_id', 'batch_id', 'serial_no', 'color', 'warehouse_id',
        'in_source_type', 'in_source_id', 'received_on',
        'out_source_type', 'out_source_id', 'issued_on',
        'sold_to', 'warranty_from', 'warranty_to',
        'status', 'item_condition', 'grade_id', 'qc_passed_at', 'qc_passed_by',
        // ⭐ পুরনো যন্ত্রের নিজের দাম আর দোকানের ওয়ারেন্টি (দিন) — QC পাসে বসে (১১ ডিসেম্বর ২০২৬)
        'sale_price', 'shop_warranty_days',
        'remarks', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'received_on' => 'date',
            'issued_on' => 'date',
            'warranty_from' => 'date',
            'warranty_to' => 'date',
            'qc_passed_at' => 'datetime',
            'sale_price' => 'decimal:4',
            'shop_warranty_days' => 'integer',
        ];
    }

    /**
     * ⛔ প্রতিটা পিসের প্রথম নম্বর নম্বরের টেবিলেও — যে পথেই পিস তৈরি হোক (সেবা, পরীক্ষা, আমদানি)।
     *
     * ⓘ ইউনিক পাহারাটা ঐ টেবিলে ([[SerialIdentifier]]); কোনো পথ সারিটা বাদ দিলে ঐ নম্বর আরেকটা ফোনের IMEI-২ হয়ে
     *   ঢুকে যেত। সেবা দরকারে ধরনটা পরে বদলায় (SERIAL → IMEI1)।
     */
    protected static function booted(): void
    {
        static::created(function (SerialNumber $piece): void {
            SerialIdentifier::query()->create([
                'company_id' => $piece->company_id,
                'serial_number_id' => $piece->id,
                'kind' => SerialIdentifier::SERIAL,
                'value' => SerialIdentifier::normalise((string) $piece->serial_no),
            ]);
        });
    }

    /** @return HasMany<SerialIdentifier, $this> */
    public function identifiers(): HasMany
    {
        return $this->hasMany(SerialIdentifier::class, 'serial_number_id');
    }

    /** @return BelongsTo<UsedGrade, $this> */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(UsedGrade::class, 'grade_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return BelongsTo<Batch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(Batch::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeInStock(Builder $query): Builder
    {
        return $query->where('status', self::IN_STOCK);
    }

    /**
     * ⛔ নাগালের গুদামের পিস — গুদামের দেয়াল ([[Warehouse]]-এর নিজের স্কোপ: দেখার শাখা আর মানুষের গুদাম) মেনে; গুদামহীন পিস
     * (গ্রহণে গুদাম না বলা) সবার। ⓘ বের করা আর ফেরানো আগে থেকেই এই দেয়াল মানত ([[SerialNumberService::issue()]]); তালিকা মানত না
     * — অন্য শাখার পিস আর গ্রাহকের নাম চোখে পড়ত (a5-এর পর্যালোচনা, fe, ১৭ অক্টোবর ২০২৬)।
     */
    public function scopeInReach(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNull('inv_serial_numbers.warehouse_id')
            ->orWhereIn('inv_serial_numbers.warehouse_id', Warehouse::query()->select('inv_warehouses.id')));
    }

    /**
     * নম্বর ধরে খোঁজা — ⚠️ বড়-ছোট হরফ ও ফাঁকা জায়গা বাদ দিয়ে।
     *
     * ⓘ সিরিয়াল নম্বর মানুষ কাগজ দেখে টাইপ করেন, আর কাগজে ওটা প্রায়ই
     * বড় হরফে ছাপা থাকে। ⛔ হুবহু মেলানো চাইলে ওয়ারেন্টির দাবি নিয়ে
     * আসা মানুষটাকে বলতে হত *"এই নম্বরের কিছু নেই"*, অথচ পিসটা
     * খাতাতেই আছে।
     */
    public function scopeNumbered(Builder $query, string $serial): Builder
    {
        $value = SerialIdentifier::normalise($serial);

        /* ⭐ যেকোনো নম্বরে — ফোনের বাক্সে IMEI-২ স্ক্যান হলেও একই পিস মেলে (১১ ডিসেম্বর ২০২৬) */
        return $query->where(fn (Builder $q) => $q->whereRaw('UPPER(serial_no) = ?', [$value])
            ->orWhereIn('inv_serial_numbers.id', SerialIdentifier::query()->where('value', $value)->select('serial_number_id')));
    }

    /**
     * ওয়ারেন্টি এখনো চলছে কি না।
     *
     * ⚠️ তারিখ বসানো না থাকলে উত্তরটা *"না"*, *"হ্যাঁ"* নয়। ⓘ যে
     * পিসের ওয়ারেন্টি কেউ লেখেনি তার দাবি মেনে নেওয়ার কোনো ভিত্তি
     * নেই — ⛔ আর উল্টোটা ধরলে প্রতিটা অলিখিত পিস আজীবন ওয়ারেন্টিতে
     * থাকত।
     */
    public function underWarranty(?Carbon $on = null): bool
    {
        if ($this->warranty_to === null) {
            return false;
        }

        $on = $on ?? Carbon::today();

        return $this->warranty_to->gte($on)
            && ($this->warranty_from === null || $this->warranty_from->lte($on));
    }
}
