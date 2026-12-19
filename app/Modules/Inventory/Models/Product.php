<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\EmptiesTheReadWindow;
use App\Core\Concerns\HasActiveState;
use App\Core\Concerns\HasDocumentStatus;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Contracts\Drillable;
use App\Core\Contracts\IsAMasterRecord;
use App\Core\Support\ViewedBranch;
use App\Models\Attachment;
use App\Models\Branch;
use App\Models\User;
use App\Modules\MasterData\Models\Brand;
use App\Modules\MasterData\Models\ProductCategory;
use App\Modules\MasterData\Models\Tax;
use App\Modules\MasterData\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * একটা পণ্য।
 *
 * এখানে কোনো "স্টক" কলাম নেই, আর সেটাই এই মডিউলের সবচেয়ে গুরুত্বপূর্ণ
 * সিদ্ধান্ত। পরিমাণ আসে চলাচলের যোগফল থেকে — StockMovement। একটা কলাম
 * রাখলে সেটা একদিন সারির যোগফলের সাথে মিলত না, আর তখন "খাতায় ৫০, তাকে
 * ৪৭" প্রশ্নের কোনো উত্তর থাকত না।
 */
class Product extends Model implements Drillable, IsAMasterRecord
{
    /** ⭐ পিসের নম্বরের ধরন — কেনা, কাউন্টার, রসিদ এটাই মানে; IMEI-তে ১৫ অঙ্ক আর শেষ অঙ্ক যাচাই, সিরিয়ালে একটাই ঘর */
    public const SERIAL_KINDS = ['imei', 'serial'];

    /** ⭐ শ্রেণির নামে মোবাইল/ফোন থাকলে পিসের নম্বর IMEI — পণ্যের ফর্ম আর ফাইল থেকে তোলা একই নিয়মে ([[isPhoneCategory()]]) */
    public const PHONE_CATEGORY = '/mobile|phone|মোবাইল|ফোন/iu';

    /** শ্রেণিটা কি মোবাইল/ফোনের — নামের যেকোনো ভাষায় */
    public static function isPhoneCategory(?object $category): bool
    {
        return $category !== null
            && preg_match(self::PHONE_CATEGORY, (string) ($category->name_en ?? '').' '.(string) ($category->name_bn ?? '')) === 1;
    }

    /** ⓘ নম্বর রাখা পণ্যে কেবল সিরিয়াল চাইবে কি না */
    public function usesSerialOnly(): bool
    {
        return (bool) $this->track_serial && $this->serial_kind === 'serial';
    }

    use BelongsToCompany;
    use EmptiesTheReadWindow;
    use HasActiveState;
    use HasDocumentStatus;
    use HasFactory;
    use HasPublicId;
    use IsAudited;
    use SoftDeletes;

    protected $table = 'inv_products';

    protected $fillable = [
        'company_id', 'code', 'name_en', 'name_bn', 'barcode', 'primary_image_id',
        // ⭐ কমার্স গ্যাপ ৬৬ — ওজন (গ্রাম), ডেলিভারির ওজনের ধাপে
        'weight_grams',
        // ⭐ ওষুধের তথ্য — জেনেরিক, শক্তি, MRP, নিয়ন্ত্রিত, পাতার মাপ (18 Dec 2026; ফার্মেসি কাউন্টার)
        'generic_name', 'strength', 'mrp', 'rx_required', 'pack_size',
        // ⭐ রঙের ভ্যারিয়েন্ট — কোন মডেলের রং, রঙের নাম, ফিতার রং (12 Dec 2026; [[ProductVariants]])
        'variant_of_id', 'variant_label', 'variant_swatch',
        // ⭐ কোন ক্যাটালগ-সংস্করণ থেকে এল (13 Dec 2026; [[CatalogCopy]])
        'catalog_version_id',
        'brand', 'category', 'brand_id', 'category_id', 'unit_id', 'tax_id',
        // ⭐ সাব-ক্যাটাগরি আর প্রস্তুতকারক কোম্পানি (মালিক, ১৬ ডিসেম্বর ২০২৬) — ঐচ্ছিক
        'sub_category_id', 'manufacturer_id', 'importer_id', 'dosage_form_id',
        // ⭐ HS কোড আর উৎপত্তির দেশ — আমদানি, শুল্ক, ভ্যাটের কাগজে (আন্তর্জাতিক মাস্টার ডাটা, ১৬ ডিসেম্বর ২০২৬)
        'hs_code_id', 'origin_country_id',

        /*
         * ⭐ লট ধরা হবে কি না — ২৩ সেপ্টেম্বর ২০২৬।
         *
         * ⚠️ ঘরটা আগস্ট থেকেই আছে, কিন্তু `fillable`-এ ছিল না — অর্থাৎ
         * **চালু করার কোনো পথই ছিল না**, না ফর্মে, না কোথাও। ⓘ ধরা
         * পড়েছে ফ্রি মালের অনুপাতের কাজ করতে গিয়ে: পরীক্ষায়
         * `update(['track_batch' => true])` নীরবে কিছুই করত না।
         *
         * ⓘ মালিকের নিয়ম: *"লট ছাড়া মাল ঢুকবেও না, বেরোবেও না"*।
         */
        'track_batch',

        /*
         * ⭐ এই পণ্যে পরিদর্শন লাগে কি না — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ⚠️ উপরের `track_batch`-এর হুবহু যমজ, আর একই ফাঁদ: ঘরটা
         * মাইগ্রেশনে থাকলেও `fillable`-এ না থাকলে চালু করার কোনো
         * পথই থাকত না, আর ভুলটা **নীরব** — ফর্ম সেভ হত, টিকটা
         * বসত না।
         */
        'qc_required',

        /*
         * ⭐ পিস ধরে ধরে নম্বর — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ উপরের দুইটার তৃতীয় যমজ। ⚠️ সব পণ্যে চাইলে চাল-ডালের
         * প্রতিটা বস্তার নম্বর বসাতে হত, আর গুদাম থেমে যেত।
         */
        'track_serial',
        // ⭐ পিসের নম্বরের ধরন — 'imei' বা 'serial' ([[SERIAL_KINDS]], মালিক ১৭ ডিসেম্বর ২০২৬)
        'serial_kind',
        // ⭐ সেবা পণ্য — মজুদ, খরচের স্তর, সংরক্ষণ, গুদাম কিছুই নেই; আয় আর ভ্যাট স্বাভাবিক (CO সিদ্ধান্ত ক, ১৬ ডিসেম্বর ২০২৬)
        'is_service',
        // ⭐ নতুন মালের ওয়ারেন্টি, দিনে — কাউন্টারে মাস না লিখলে বিক্রির দিন থেকে এটাই (POS warranty/RMA, ১২ ডিসেম্বর ২০২৬)
        'warranty_days',
        'purchase_price', 'sale_price', 'wholesale_price', 'pricing_anchor', 'pricing_pct', 'reorder_level',
        // ⭐ কার্টনপ্রতি আনলোড দর — বড় কার্টনের নিজের দর (মালিক, ১৮ নভেম্বর ২০২৬; [[UnloadingSplit]])
        'unload_rate',

        /*
         * ⭐ পরিকল্পনার তিনটা ঘর — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ `reorder_level` বলে **কখন** কিনতে হবে; এই তিনটা বলে
         * **কতটা** আর **কত আগে**। ⚠️ তিনটাই ঐচ্ছিক — বাধ্যতামূলক
         * করলে হাজার পণ্যে তিন হাজার সংখ্যা বসাতে হত, আর কেউ
         * বসাত না।
         */
        'max_level', 'reorder_qty', 'lead_days',
        'status', 'is_active', 'created_by',
    ];

    /** ⭐ মজুদ নেই এমন পণ্য — মজুরি, ফি, সেবা ([[StockService::move()]] এমন পণ্যে মাল নাড়ে না)। */
    public function isService(): bool
    {
        return (bool) $this->is_service;
    }

    /**
     * ⭐ MRP বদলালে আগেরটা `old_mrp`-এ, তারিখসহ — কাউন্টারে পুরনো/নতুন MRP দেখায় (অ্যাপোলো, ১৮ ডিসেম্বর ২০২৬)।
     * ⓘ হাতে লেখা যায় না (fillable নয়) — কেবল MRP বদলের সাথে।
     */
    protected static function booted(): void
    {
        static::saving(function (Product $product): void {
            if (! $product->exists || ! $product->isDirty('mrp')) {
                return;
            }

            $before = $product->getOriginal('mrp');
            if ($before !== null && $product->mrp !== null && bccomp((string) $before, (string) ($product->mrp ?? '0'), 4) !== 0) {
                $product->old_mrp = $before;
                $product->mrp_changed_on = now()->toDateString();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'purchase_price' => 'decimal:4',
            'weight_grams' => 'integer',
            'sale_price' => 'decimal:4',
            'wholesale_price' => 'decimal:4',
            'mrp' => 'decimal:4',
            'old_mrp' => 'decimal:4',
            'mrp_changed_on' => 'date',
            'rx_required' => 'boolean',
            'pack_size' => 'integer',
            'pricing_pct' => 'decimal:4',
            'reorder_level' => 'decimal:4',
            'unload_rate' => 'decimal:4',
            'warranty_days' => 'integer',

            /*
             * ⭐ পরিকল্পনার দুইটা ঘরও `decimal:4` — ২৪ সেপ্টেম্বর ২০২৬।
             *
             * ⚠️ cast ছাড়া DECIMAL কলাম **string** হয়ে ফেরে, আর কেউ
             * `+` লিখলেই PHP ওটাকে float বানিয়ে ফেলে। ⓘ টাকার হিসাবে
             * float মানে পয়সা হারানো, আর ভুলটা মাসের পর মাস চুপ থাকে।
             *
             * ⓘ ধরেছে [[EveryDecimalColumnIsCastAsADecimalOnItsModelTest]]।
             */
            'max_level' => 'decimal:4',
            'reorder_qty' => 'decimal:4',
            'is_active' => 'boolean',
            'is_service' => 'boolean',
        ];
    }

    /**
     * ⭐ কোন শাখাগুলোয় বিক্রি হয় — মালিকের সিদ্ধান্ত (খ), ৩০ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ খালি মানে **সব শাখায়**; ভরা মানে কেবল সেগুলোয়। পণ্য একটাই — দাম, লট আর খরচের
     * স্তর ভাগ হয় না ([[each_branch_sells_its_own_goods]] মাইগ্রেশন)।
     *
     * @return BelongsToMany<Branch, $this>
     */
    public function branches(): BelongsToMany
    {
        // ⓘ প্রতিটা নতুন সারি নিজের বাইরের নাম পায় ([[ProductBranch]], ৬ অক্টোবর ২০২৬)
        return $this->belongsToMany(Branch::class, 'inv_product_branches')->using(ProductBranch::class)->withTimestamps();
    }

    /**
     * ⭐ হেডারে বাছা শাখায় বিক্রি হয় এমন পণ্য — তালিকা আর পিকারের জন্য।
     *
     * এক শাখা বাছা থাকলে: যেসব পণ্যের কোনো শাখা বাঁধা নেই (সবার) আর যেগুলো ওই শাখায় বাঁধা।
     * "সব শাখা"-য় সবগুলো। ⚠️ গ্লোবাল স্কোপ নয় — কাগজের পুরনো লাইন, মজুদ, খরচ আর পোস্টিং
     * পণ্যটা সবসময় খুঁজে পায় ([[Customer::scopeInViewedBranch()]]-এর একই কারণ)।
     */
    public function scopeSoldInViewedBranch(Builder $query): Builder
    {
        $branch = ViewedBranch::one();

        if ($branch === null) {
            return $query;
        }

        $table = $query->getModel()->getTable();

        return $query->where(fn (Builder $q) => $q
            ->whereNotExists(fn ($s) => $s->from('inv_product_branches')->whereColumn('inv_product_branches.product_id', $table.'.id'))
            ->orWhereExists(fn ($s) => $s->from('inv_product_branches')
                ->whereColumn('inv_product_branches.product_id', $table.'.id')
                ->where('inv_product_branches.branch_id', $branch)));
    }

    /**
     * ⭐ রঙ-আছে এমন মূল মডেল বাদ — বেচা হয় রঙটা, মডেল নয় ([[ProductVariants]], ১২ ডিসেম্বর ২০২৬)।
     *
     * ⛔ মডেলের নিজের মজুদ থাকে না (ক্রয় ঢোকে রঙ ধরে), তাই কাউন্টারে মডেল বসলে বিলে এমন পণ্য উঠত যার মাল নেই, আর
     *   কোন রঙের IMEI গেল তা জানা যেত না। ⓘ মুছে ফেলা রঙ গোনা হয় না — শেষ রঙ মুছলে মডেল আবার নিজে বিক্রয়যোগ্য।
     */
    public function scopeNotAColourModel(Builder $query): Builder
    {
        $table = $query->getModel()->getTable();

        return $query->whereNotExists(fn ($s) => $s->from('inv_products as colour_row')
            ->whereColumn('colour_row.variant_of_id', $table.'.id')
            ->whereNull('colour_row.deleted_at'));
    }

    /** @return BelongsTo<Unit, $this> */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'unit_id');
    }

    /**
     * এই পণ্যের প্যাকগুলো — base সহ, বড়টা আগে।
     *
     * ⓘ [[ProductUnit]] দেখুন: কার্টনের মাপ পণ্যের, এককের মাস্টারের নয়।
     *
     * @return HasMany<ProductUnit, $this>
     */
    public function packs(): HasMany
    {
        return $this->hasMany(ProductUnit::class)->orderByDesc('factor');
    }

    /**
     * পণ্যের মুখ — তালিকায় ও কাউন্টারে যেটা দেখা যায়।
     *
     * ── কেন এটা "প্রধান ছবি", "ছবি" নয় ──────────────────────────────
     * একটা পণ্যের একাধিক ছবি থাকতে পারে (সামনে, লেবেল, কার্টন), আর
     * সেগুলো থাকে [[AttachmentEngine]]-এ। এই সম্পর্কটা কেবল বলে
     * **কোনটা মুখ**। বাকিগুলো পেতে হলে কাগজপত্রের সাধারণ পথ।
     *
     * ⓘ ছবিটা `storage/app/private`-এ, আর দেখা যায় কেবল
     * [[AttachmentController::download()]] দিয়ে — সে আগে অনুমতি
     * যাচাই করে। তাই `<img src>` ওই রুটেই যায়, কোনো public পথে নয়:
     * public হলে URL অনুমান করেই অন্য কোম্পানির লোক পণ্যের ছবি দেখতে
     * পারতেন।
     *
     * @return BelongsTo<Attachment, $this>
     */
    /** @return BelongsTo<Product, $this> এই রংটা কোন মডেলের — মডেল নিজে হলে null */
    public function variantOf(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'variant_of_id');
    }

    /** @return HasMany<Product, $this> মডেলের রংগুলো, নাম ধরে */
    public function variants(): HasMany
    {
        return $this->hasMany(Product::class, 'variant_of_id')->orderBy('variant_label');
    }

    public function primaryImage(): BelongsTo
    {
        return $this->belongsTo(Attachment::class, 'primary_image_id');
    }

    /*
     * নামটা `brandRow`, `brand` নয়।
     *
     * পুরনো `brand` ঘরটা (মুক্ত লেখা) টেবিলে রয়ে গেছে — মুছে ফেললে
     * বানানভেদগুলো জোড়া লাগানোর সময় আসল লেখাটা আর দেখা যেত না।
     * সম্পর্কটার নাম `brand` রাখলে Eloquent ওই কলামটাই ঢেকে দিত, আর
     * পুরনো মানটা পড়ার কোনো উপায় থাকত না।
     *
     * @return BelongsTo<Brand, $this>
     */
    public function brandRow(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    /** @return BelongsTo<ProductCategory, $this> */
    public function categoryRow(): BelongsTo
    {
        return $this->belongsTo(ProductCategory::class, 'category_id');
    }

    /** @return BelongsTo<Tax, $this> */
    public function tax(): BelongsTo
    {
        return $this->belongsTo(Tax::class, 'tax_id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** ব্যবহারকারীর ভাষায় নাম — বাংলা না থাকলে ইংরেজি (সেকশন ১৮.৩)। */
    public function name(?string $locale = null): string
    {
        $locale = $locale ?? app()->getLocale();

        if ($locale === 'bn' && filled($this->name_bn)) {
            return $this->name_bn;
        }

        return $this->name_en;
    }

    /**
     * নাম, কোড বা বারকোড দিয়ে খোঁজা।
     *
     * বারকোডও, কারণ কাউন্টারে দাঁড়ানো মানুষ নামটা নয়, স্ক্যানারের
     * পাঠানো সংখ্যাটাই দেখেন — আর ওটা দিয়ে খুঁজতে না পারলে স্ক্যানার
     * থাকার কোনো মানে নেই।
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        if (blank($term)) {
            return $query;
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], trim($term)).'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('name_en', 'like', $like)
                ->orWhere('name_bn', 'like', $like)
                ->orWhere('code', 'like', $like)
                ->orWhere('barcode', 'like', $like)
                ->orWhere('brand', 'like', $like);
        });
    }

    // ── Drillable — নিয়ম ১ ────────────────────────────────────────────

    public static function drillSourceType(): string
    {
        return 'product';
    }

    public function drillDocumentNo(): string
    {
        return $this->code;
    }

    public function drillLabel(): string
    {
        return $this->name();
    }

    public function drillRoute(): array
    {
        return ['inventory.product.show', ['product' => $this->id]];
    }
}
