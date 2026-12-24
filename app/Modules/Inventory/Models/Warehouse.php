<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\EmptiesTheReadWindow;
use App\Core\Concerns\HasActiveState;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\IsMasterRecord;
use App\Core\Concerns\ScopedToUserWarehouse;
use App\Core\Contracts\Drillable;
use App\Core\Contracts\MasterRecord;
use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Core\Support\ViewedBranch;
use App\Models\Branch;
use App\Models\User;
use App\Models\UserDataScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * একটা গুদাম।
 *
 * শাখার নিচে, ইচ্ছাকৃতভাবে: একটা ডিপোর তিনটা শাখা থাকলে নেত্রকোনার মাল
 * ময়মনসিংহের তালিকায় দেখানো মানে সেলসম্যান এমন জিনিস বেচবেন যা তার
 * শাখায় নেই — আর সেটা ধরা পড়বে মাল দিতে গিয়ে, ক্রেতার সামনে।
 */
class Warehouse extends Model implements Drillable, MasterRecord
{
    use BelongsToCompany;
    use EmptiesTheReadWindow;
    use HasActiveState;
    use HasFactory;
    use HasPublicId;
    use IsAudited;
    use IsMasterRecord;
    use ScopedToUserWarehouse;
    use SoftDeletes;

    /**
     * গুদামের নিজের তালিকায় ঘরটা `id`, `warehouse_id` নয়।
     *
     * এই একটা লাইন না থাকলে সীমাবদ্ধ ব্যবহারকারীর গুদামের
     * তালিকা ও প্রতিটা ড্রপডাউন সব গুদামই দেখাত — আর ছাঁকনিটা
     * কেবল মজুদের সংখ্যায় খাটত, নামের তালিকায় নয়।
     */
    public function warehouseScopeColumn(): string
    {
        return 'id';
    }

    /**
     * ⭐ কাঁচা মজুদ-কোয়েরির জন্য: এক শাখা বাছা থাকলে সেই শাখার গুদামগুলো, নইলে `null` ("সব শাখা")।
     *
     * ⓘ দেয়াল একটাই — [[ScopedToUserWarehouse]]; এটা কেবল কাঁচা টেবিল-কোয়েরির পথে তার ফল পৌঁছে দেয়,
     * কারণ ওই পথে গ্লোবাল স্কোপ চলে না। ⚠️ খালি তালিকা মানে "কিছুই নয়", "সব" নয়।
     *
     * @return list<int>|null
     */
    /** ⓘ [[self::idsInViewedBranch()]]-এর জমার প্রজন্ম — কোনো গুদাম জমা বা মোছা হলেই বাড়ে। */
    private static int $generation = 0;

    protected static function booted(): void
    {
        $bump = static function (): void {
            self::$generation++;
        };
        static::saved($bump);
        static::deleted($bump);
    }

    public static function idsInViewedBranch(): ?array
    {
        /*
         * ⭐ "সব শাখা"-তেও গুদাম-সীমিত মানুষের কেবল নিজের গুদাম — Inventory অডিট ম১৩, ৫ অক্টোবর ২০২৬।
         * ⛔ আগে "সব শাখা" মানেই `null` ("সব গুদাম"), মানুষটা গুদাম-সীমিত হলেও — কাঁচা মজুদ-কোয়েরিতে তিনি সব গুদামের
         * পরিমাণ আর মূল্য দেখতেন। ⓘ নিচের কোয়েরি নিজেই নাগালের দেয়াল মানে ([[ScopedToUserWarehouse]]), তাই তালিকাটা সেখান থেকেই।
         */
        $user = auth()->user();
        $limited = $user instanceof User
            && app(DataScope::class)->idsFor($user, UserDataScope::WAREHOUSE) !== null;

        /*
         * ⭐ শাখা-সীমিত মানুষ "সব শাখা"-তে — কেবল তাঁর নাগালের শাখার গুদাম (মজুদ লাইন-ধরে নিরীক্ষা, ১৩ অক্টোবর ২০২৬)।
         * ⛔ আগে `null` ("সব গুদাম") ফিরত, কারণ উপরের দেয়াল কেবল এক শাখা বাছা থাকলে কামড়ায়: তিন শাখার দুটোর মানুষ
         * বয়সের পাতা, কম-মজুদ, ধীর-চলা আর শেষ-মজুদের তালিকায় তৃতীয় শাখার মালও দেখতেন। ⓘ [[StockFacts::value()]] এই
         * ঘটনাটা আগে থেকেই আলাদা ধরে ([[DataScope::viewBranchIds()]]); এখন কাঁচা পথগুলোও একই নাগাল মানে।
         */
        $reach = $user instanceof User ? app(DataScope::class)->viewBranchIds($user) : null;
        $allBranches = ViewedBranch::one() === null;

        if ($allBranches && ! $limited && $reach === null) {
            return null;
        }

        /*
         * ⭐ এক অনুরোধে একবার — মজুদের পাতায় একই প্রশ্ন ২৩ বার কোয়েরি হত (লাইভের গতি, ২৪ ডিসেম্বর ২০২৬)। ⓘ জমা থাকে এই অনুরোধেই
         *   (পরের অনুরোধ বা অন্য মানুষ পায় না), আর চাবিতে উত্তরের সব উপাদান: কোম্পানি, মানুষ, দেখা শাখা, নাগাল, সীমা।
         * ⛔ কোনো গুদাম জমা/মোছা হলে [[self::$generation]] বাড়ে — পুরোনো জমা আর মেলে না। ⛔ কিউ-কর্মী (কনসোল) এক অনুরোধ-বস্তু
         *   বহু কাজে বয়ে বেড়ায়, আর অন্য প্রক্রিয়ার নতুন গুদাম সে দেখে না — তাই সেখানে জমা নেই।
         */
        $memoOn = ! app()->runningInConsole() || app()->runningUnitTests();
        $memo = 'warehouse.ids_in_viewed_branch|'.implode('|', [
            self::$generation, CompanyContext::id(), $user?->getAuthIdentifier(), ViewedBranch::one(),
            $reach === null ? '-' : implode(',', $reach), $limited ? 1 : 0,
        ]);
        $attributes = request()->attributes;
        if ($memoOn && $attributes->has($memo)) {
            return $attributes->get($memo);
        }

        $ids = static::query()
            ->when($allBranches && $reach !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('branch_id', $reach === [] ? [0] : $reach)->orWhereNull('branch_id')))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($memoOn) {
            $attributes->set($memo, $ids);
        }

        return $ids;
    }

    /**
     * ⭐ প্রধান গুদাম শাখা-প্রতি একটা — হেডারে যা-ই বাছা থাকুক — Inventory অডিট ম২২, ৫ অক্টোবর ২০২৬।
     *
     * ⛔ সাধারণ [[IsMasterRecord::makeDefault()]] অন্যদের পতাকা নামাত **দেখা যায় এমনগুলোর** মধ্যে, আর গুদাম দেখা হয়
     * হেডারের শাখা আর মানুষের গুদাম-সীমা দিয়ে: এক শাখা বাছা থাকলে প্রধান হত শাখা-প্রতি, "সব শাখা"-য় কোম্পানি-প্রতি,
     * আর গুদাম-সীমিত মানুষ বাছলে অন্য গুদামের পতাকা থেকেই যেত — দুইটা প্রধান। তখন কাগজ কোন গুদামে নামবে, তা নির্ভর করত
     * কে কবে কোন হেডারে টিক দিয়েছিলেন তার উপর।
     * ⓘ এখন নিয়ম একটাই: এই গুদামের নিজের শাখার অন্য প্রধানগুলো নামে (শাখাহীন হলে শাখাহীনগুলো), দেখার দেয়াল ছাড়া;
     * কোম্পানির দেয়াল থাকে। মালিকের *"প্রতিটা শাখা পুরোপুরি আলাদা"* (১ অক্টোবর ২০২৬)।
     */
    public function makeDefault(): static
    {
        DB::transaction(function () {
            static::query()
                ->withoutGlobalScopes(['user-warehouse', self::VIEWED_BRANCH])
                ->where('is_default', true)
                ->whereKeyNot($this->getKey())
                ->when($this->branch_id === null,
                    fn ($q) => $q->whereNull('branch_id'),
                    fn ($q) => $q->where('branch_id', $this->branch_id))
                ->get()
                ->each(fn ($other) => $other->forceFill(['is_default' => false])->save());

            $this->refresh()->forceFill(['is_default' => true, 'is_active' => true])->save();
        });

        return $this->fresh();
    }

    /**
     * ⭐ দেখা শাখার প্রধান গুদাম — না থাকলে সেখানকার একমাত্র চালু গুদাম (লাইভের ত্রুটি, fe, ৬ অক্টোবর ২০২৬)।
     *
     * ⛔ ইউনিভারের সাত শাখার কেবল একটায় প্রধান গুদাম ছিল; বাকি শাখার কাউন্টার গুদাম না পেয়ে খালি লট দেখাত — মালিক:
     * *"লটে কোনো লট দেখায় না, তাই বাছা যায় না, না বাছলে qty বসে না"*। ⓘ একাধিক চালু গুদাম আর কোনোটা প্রধান নয় হলে
     * `null` — কোনটা নেবে তা আন্দাজ করা হয় না; ডাকার জায়গা তখন "প্রধান গুদাম বাছুন" বলে ([[mainMissingMessage()]])।
     */
    public static function defaultInView(): ?self
    {
        $main = static::query()->where('is_default', true)->active()->first();

        if ($main !== null) {
            return $main;
        }

        $active = static::query()->active()->limit(2)->get();

        return $active->count() === 1 ? $active->first() : null;
    }

    /** ⓘ প্রধান গুদাম না পাওয়ার কারণটা মানুষের ভাষায় — একাধিক গুদাম হলে "প্রধান বাছুন", একটাও না থাকলে "গুদাম নেই" */
    public static function mainMissingMessage(): string
    {
        return static::query()->active()->count() > 1
            ? (string) __('inventory::validation.choose_main_warehouse')
            : (string) __('inventory::validation.no_active_warehouse');
    }

    protected $table = 'inv_warehouses';

    protected $fillable = [
        'company_id', 'branch_id', 'code', 'name_en', 'name_bn',
        'address_en', 'address_bn', 'is_default', 'is_active', 'created_by',
        // ⭐ কতটা ধরে, মূল এককে — মজুদের ড্যাশবোর্ডের "জায়গা কতটা ভরা" (মালিকের চূড়ান্ত নমুনা, 10 নভেম্বর 2026 রাত)
        'capacity_qty',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
            'is_active' => 'boolean',
            'capacity_qty' => 'decimal:4',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    // ── Drillable — নিয়ম ১ ────────────────────────────────────────────

    public static function drillSourceType(): string
    {
        return 'warehouse';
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
        return ['inventory.warehouse.index', []];
    }
}
