<?php

declare(strict_types=1);

namespace App\Modules\Sales\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\ScopedToUserBranch;
use App\Core\Concerns\ScopedToUserDealers;
use App\Core\Contracts\Drillable;
use App\Core\Contracts\ShowsItselfForSigning;
use App\Core\Support\Money;
use App\Models\Attachment;
use App\Modules\Customer\Models\Customer;
use App\Modules\Inventory\Models\Product;
use App\Modules\Inventory\Models\SerialNumber;
use App\Modules\Inventory\Models\UsedGrade;
use App\Modules\Sales\Services\SellerRepeats;
use App\Modules\Sales\Services\TradeInService;
use App\Modules\Sales\Support\BuyBackChecks;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;

/**
 * ⭐ বদলের কাগজ (EX-…) — ক্রেতার পুরনো ফোন, নতুন বিলের একটা অংশ শোধ করে (মালিক, ১১ ডিসেম্বর ২০২৬; NEXUS-এর একই হিসাব)।
 *
 * ⓘ খাতায়: ডেবিট মজুদ (পুরনো ফোনের নিজের পণ্যে, দেওয়া দামে) / ক্রেডিট ক্রেতার পাওনা — একই লেনদেনে বিলটা ডেবিট পাওনা,
 *   তাই ক্রেতার খাতা মিলে শূন্য, আর বিলের বাকি থেকে বদলের টাকা বাদ ([[SalesInvoice::tradedAmount()]])।
 * ⓘ ফোনটা ঢোকে `in_qc` — QC পাসের আগে বেচা যায় না ([[SerialNumberService::issue()]])।
 *
 * @property int $id
 * @property int $company_id
 * @property ?int $branch_id
 * @property ?string $document_no
 * @property string $status
 * @property int $customer_id
 * @property int $model_product_id
 * @property int $used_product_id
 * @property ?int $serial_number_id
 * @property int $grade_id
 * @property int $warehouse_id
 * @property string $price
 * @property ?int $sales_invoice_id
 */
class TradeIn extends Model implements Drillable, ShowsItselfForSigning
{
    use BelongsToCompany;
    use HasPublicId;
    use IsAudited;
    use ScopedToUserBranch;
    use ScopedToUserDealers;
    use SoftDeletes;

    public const STOCK_SOURCE = 'trade_in';

    /** বিলে খরচ হয়েছে — কাউন্টারে বদল আর বিল একই লেনদেনে, তাই জন্ম থেকেই */
    public const SPENT = 'spent';

    /** পুরনো কেনা — টাকা ড্রয়ার থেকে গেছে, কোনো বিল নেই */
    public const DONE = 'done';

    public const KIND_TRADE_IN = 'trade_in';

    public const KIND_BUY_BACK = 'buy_back';

    /** বিল বাতিলে বদলও ফিরল; পুরনো কেনায় — ম্যানেজার ফেরালেন */
    public const CANCELLED = 'cancelled';

    /**
     * ⭐ পুরনো কেনা ম্যানেজারের মোবাইলে সইয়ের অপেক্ষায় (CO, ১৯ ডিসেম্বর ২০২৬) — পিস, মজুদ, খাতা, টাকা কিছুই নড়েনি;
     *   সই এলে কাউন্টার শেষ করে ([[TradeInService::finishWaiting()]])।
     */
    public const WAITING = 'waiting';

    /** ⭐ পুরনো কেনায় বিক্রেতাকে টাকা কোন পথে — ড্রয়ার · MFS · ব্যাংক · পাওনা হিসেবে রাখা (নমুনা s4) */
    public const PAY_WAYS = ['cash', 'mfs', 'bank', 'credit'];

    /** ⭐ পুরনো কেনার ছবির জায়গা — NID বাধ্যতামূলক, বাকিগুলো ইচ্ছেমতো ([[TradeInService::assertBuyBackEvidence()]]) */
    public const PHOTOS = ['nid', 'face', 'front', 'back', 'battery'];

    protected $table = 'sal_trade_ins';

    protected $fillable = [
        'company_id', 'branch_id', 'document_no', 'trx_date', 'kind', 'status',
        'customer_id', 'seller_nid', 'declared', 'data_wiped', 'neir_checked_by', 'neir_checked_at',
        'model_product_id', 'used_product_id', 'serial_number_id', 'grade_id', 'warehouse_id', 'accessories',
        'origin_bill_no',
        'price', 'sales_invoice_id', 'voucher_id', 'approved_by', 'created_by',
        // ⭐ পুরনো কেনা, নমুনা s4 (১৮ ডিসেম্বর ২০২৬): বিক্রেতা কত চাইলেন, ১২টা যাচাইয়ের উত্তর, টাকা কোন পথে
        'asked_price', 'checks', 'pay_by', 'pay_method_id', 'pay_ref',
        // ⭐ সইয়ের অপেক্ষায় — IMEI দুটো আর ড্রয়ারের খাতা, পিস তখনো খাতায় নেই ([[WAITING]])
        'held_input',
        // ⭐ NID-র ছবি কোনটা — একবার তোলা ছবি পরের কেনাতেও ([[keptNids()]])
        'nid_photo_id',
    ];

    protected function casts(): array
    {
        return [
            'trx_date' => 'date',
            'declared' => 'boolean',
            'data_wiped' => 'boolean',
            'neir_checked_at' => 'datetime',
            'price' => 'decimal:4',
            'asked_price' => 'decimal:4',
            'checks' => 'array',
            'held_input' => 'array',
        ];
    }

    /**
     * যাচাইয়ের ঘর সবসময় পর্দার ক্রমে — বদলে ছয়টার ক্রম ([[TradeInService::CHECKS]]), পুরনো কেনায় ১২ প্রশ্নের ক্রম ([[BuyBackChecks::QUESTIONS]])।
     * ⛔ MySQL-এর JSON ঘর চাবিগুলো নিজের মতো সাজায় (ছোট নাম আগে): "screen, body" ফিরত "body, screen" হয়ে (ম্যাক tg18b, ১৮ ডিসেম্বর ২০২৬)।
     *
     * @return Attribute<array<string, mixed>|null, array<string, mixed>|null>
     */
    protected function checks(): Attribute
    {
        return Attribute::get(function ($value): ?array {
            $checks = is_string($value) ? json_decode($value, true) : $value;
            if (! is_array($checks)) {
                return null;
            }
            $swap = TradeInService::CHECKS;
            $buy = array_keys(BuyBackChecks::QUESTIONS);
            $order = array_values(array_unique($this->kind === self::KIND_BUY_BACK ? [...$buy, ...$swap] : [...$swap, ...$buy]));
            uksort($checks, fn ($a, $b) => [array_search($a, $order, true) === false ? PHP_INT_MAX : array_search($a, $order, true), $a]
                <=> [array_search($b, $order, true) === false ? PHP_INT_MAX : array_search($b, $order, true), $b]);

            return $checks;
        });
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function modelProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'model_product_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function usedProduct(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'used_product_id');
    }

    /** @return BelongsTo<SerialNumber, $this> */
    public function piece(): BelongsTo
    {
        return $this->belongsTo(SerialNumber::class, 'serial_number_id');
    }

    /** @return BelongsTo<UsedGrade, $this> */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(UsedGrade::class, 'grade_id');
    }

    /** @return BelongsTo<Attachment, $this> */
    public function nidPhoto(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'nid_photo_id');
    }

    /**
     * ⭐ বিক্রেতার রাখা পরিচয় — শেষ যে হয়ে যাওয়া কেনার কাগজে NID আর তার ছবি দুটোই আছে (পুরনো-পণ্য-বিক্রেতা-পরিকল্পনা, ধাপ ২)।
     *
     * ⓘ শাখার দেয়াল পেরিয়ে — একই মানুষ আরেক শাখায় গেলেও পরিচয় কোম্পানিতে একবারই রাখা; পর্দায় কেবল শেষ ৪ অঙ্ক যায়।
     * ⛔ বাতিল বা সইয়ের অপেক্ষার কাগজ নয়, আর ছবিটা মোছা হলে সেটাও নয়।
     *
     * @param  list<int>|null  $customers  null = সবাই
     * @return Collection<int, static> গ্রাহক => কাগজ
     */
    public static function keptNids(?array $customers = null): Collection
    {
        $latest = self::acrossBranches()
            ->where('kind', self::KIND_BUY_BACK)->where('status', self::DONE)
            ->whereNotNull('seller_nid')->where('seller_nid', '!=', '')
            ->whereHas('nidPhoto')
            ->when($customers !== null, fn ($w) => $w->whereIn('customer_id', $customers))
            ->groupBy('customer_id')->selectRaw('MAX(id) AS id');

        return self::acrossBranches()->whereIn('id', $latest->pluck('id'))
            ->get(['id', 'customer_id', 'seller_nid', 'nid_photo_id', 'document_no', 'trx_date'])
            ->toBase()->keyBy(fn (self $t) => (int) $t->customer_id);
    }

    /** ⓘ NID-এর শেষ ৪ অঙ্ক — চেনা যায়, পুরো নম্বর পর্দায় ছড়ায় না */
    public static function maskedNid(?string $nid): string
    {
        $nid = trim((string) $nid);

        return mb_strlen($nid) <= 4 ? str_repeat('•', mb_strlen($nid)) : '••••'.mb_substr($nid, -4);
    }

    /** @return BelongsTo<SalesInvoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(SalesInvoice::class, 'sales_invoice_id');
    }

    /**
     * ⭐ ম্যানেজারের সইয়ের পাতা (মোবাইলেও) — কে বেচছেন, কোন ফোন, কত দাম, গাইড কত, টাকা কোন পথে; নিচে ১২টা যাচাইয়ের উত্তর।
     * ⓘ কলাম key-সহ, সারি key ধরে — সরল লেখার কলামে পাতাটাই ৫০০ ([[ShowsItselfForSigning]])।
     */
    public function signingSheet(): array
    {
        $this->loadMissing(['customer', 'modelProduct', 'grade']);
        $guide = TradeInGuide::priceFor((int) $this->model_product_id, (int) $this->grade_id);
        $held = (array) ($this->held_input ?? []);
        $answers = (array) ($this->checks ?? []);

        return [
            'facts' => array_values(array_filter([
                ['label' => __('sales::trade_in.sheet.doc'), 'value' => (string) $this->document_no],
                ['label' => __('sales::trade_in.sheet.seller'), 'value' => (string) ($this->customer?->name() ?? '')],
                ['label' => __('sales::trade_in.sheet.model'), 'value' => trim(($this->modelProduct?->name() ?? '').' · '.($this->grade?->name() ?? ''), ' ·')],
                ['label' => 'IMEI', 'value' => trim(((string) ($held['imei'] ?? '')).' '.((string) ($held['imei2'] ?? '')))],
                ['label' => __('sales::trade_in.sheet.price'), 'value' => Money::format((string) $this->price, 2)],
                ['label' => __('sales::trade_in.sheet.asked'), 'value' => $this->asked_price === null ? '' : Money::format((string) $this->asked_price, 2)],
                ['label' => __('sales::trade_in.sheet.guide'), 'value' => $guide === null ? (string) __('sales::trade_in.sheet.no_guide') : Money::format($guide, 2)],
                ['label' => __('sales::trade_in.sheet.pay'), 'value' => $this->pay_by === null ? '' : (string) __('sales::trade_in.pay_way.'.$this->pay_by)],
                // ⓘ একই NID বারবার — সই দেওয়ার আগে ম্যানেজার জানেন
                ['label' => __('sales::trade_in.sheet.repeat'), 'value' => (string) app(SellerRepeats::class)->warning($this->seller_nid)],
            ], fn (array $f) => trim($f['value']) !== '')),
            'columns' => [
                ['key' => 'check', 'label' => (string) __('sales::trade_in.sheet.col_check')],
                ['key' => 'answer', 'label' => (string) __('sales::trade_in.sheet.col_answer')],
            ],
            'rows' => collect($answers)->map(fn ($answer, $key) => [
                'check' => (string) __('sales::trade_in.check.'.$key),
                'answer' => is_string($answer) && __('sales::trade_in.answer.'.$answer) !== 'sales::trade_in.answer.'.$answer
                    ? (string) __('sales::trade_in.answer.'.$answer)
                    : (string) $answer,
            ])->values()->all(),
            'party' => ['type' => 'customer', 'id' => (int) $this->customer_id],
        ];
    }

    public static function drillSourceType(): string
    {
        return self::STOCK_SOURCE;
    }

    public function drillDocumentNo(): string
    {
        return (string) ($this->document_no ?? $this->public_id);
    }

    public function drillLabel(): string
    {
        return trim(($this->document_no ?? '').' — '.($this->customer?->name() ?? ''), ' —');
    }

    /**
     * ⓘ বদলের নিজের পাতা এখনো নেই — খাতার সারি থেকে বিলে যায়, যেখানে বদলের সারিটা ছাপা।
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function drillRoute(): array
    {
        return $this->sales_invoice_id !== null
            ? ['sales.invoice.show', ['invoice' => $this->sales_invoice_id]]
            : ['sales.pos.index', ['counter' => 1]];
    }
}
