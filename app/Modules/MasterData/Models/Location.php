<?php

declare(strict_types=1);

namespace App\Modules\MasterData\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasActiveState;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Concerns\IsMasterRecord;
use App\Core\Contracts\Drillable;
use App\Core\Contracts\MasterRecord;
use App\Core\Services\DataScope;
use App\Core\Services\SettingsService;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * এলাকার একটাই গাছ।
 *
 * দেশ › বিভাগ › অঞ্চল › এরিয়া › টেরিটরি › পয়েন্ট › রুট — সাতটা স্তর,
 * একটাই টেবিল।
 *
 * দুইটা টেবিল (এলাকা ও রুট) বানানোর প্রলোভনটা আসল, কারণ রুট দেখতে
 * আলাদা জিনিস মনে হয়। কিন্তু তখন "এই রুটটা কোন টেরিটরিতে" প্রশ্নের
 * উত্তর দুই জায়গা জোড়া দিয়ে বের করতে হত, আর একটা স্তর যোগ করতে গেলে
 * দুইটাই বদলাতে হত। এক গাছে সেই দুইটাই মিটে যায়।
 *
 * অঞ্চল ও টেরিটরি সুইচযোগ্য: ছোট প্রতিষ্ঠানে ওই দুই স্তর অর্থহীন, আর
 * বাধ্যতামূলক করলে সবাই একটা ভুয়া "মূল অঞ্চল" বানিয়ে রাখত — আর ভুয়া
 * সারি একবার ঢুকলে আর কখনো বেরোয় না।
 */
class Location extends Model implements Drillable, MasterRecord
{
    use BelongsToCompany;
    use HasActiveState;
    use HasFactory;
    use HasPublicId;
    use IsAudited;
    use IsMasterRecord;
    use SoftDeletes;

    protected $table = 'mdm_locations';

    public const COUNTRY = 'country';

    public const DIVISION = 'division';

    public const REGION = 'region';

    public const AREA = 'area';

    public const TERRITORY = 'territory';

    public const POINT = 'point';

    public const ROUTE = 'route';

    /**
     * উপর থেকে নিচে — এই ক্রমটাই মইয়ের সংজ্ঞা।
     *
     * @var list<string>
     */
    public const LADDER = [
        self::COUNTRY, self::DIVISION, self::REGION, self::AREA,
        self::TERRITORY, self::POINT, self::ROUTE,
    ];

    /**
     * যে দুইটা স্তর বন্ধ করা যায়।
     *
     * বাকি পাঁচটা নয়: দেশ ও বিভাগ ছাড়া ঠিকানা অসম্পূর্ণ, আর এরিয়া,
     * পয়েন্ট ও রুট ছাড়া ডেলিভারির পরিকল্পনা করা যায় না।
     *
     * @var list<string>
     */
    public const OPTIONAL_LEVELS = [self::REGION, self::TERRITORY];

    /**
     * ⭐ যে স্তরগুলো একটা শাখার নিজের — মালিক, ৬ অক্টোবর ২০২৬ (*"এলাকা ও রুট সব ব্রাঞ্চে একই দেখায় কেন?"*)।
     *
     * ⓘ দেশ, বিভাগ আর অঞ্চল সব শাখার (`branch_id` null) — ময়মনসিংহ বিভাগ দুই শাখারই।
     *
     * @var list<string>
     */
    public const BRANCHED_LEVELS = [self::AREA, self::TERRITORY, self::POINT, self::ROUTE];

    protected $fillable = [
        'company_id', 'branch_id', 'parent_id', 'code', 'name_en', 'name_bn',
        'level', 'assigned_to', 'is_active', 'created_by',
    ];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<self, $this> */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('code');
    }

    /**
     * রুটে কে যায় — ডেলিভারি ও আদায়ের দায়িত্ব।
     *
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function scopeAtLevel(Builder $query, string|array $level): Builder
    {
        return $query->whereIn('level', (array) $level);
    }

    /**
     * ⭐ দেখার শাখার এলাকা — তালিকা, বাছাই, রুটের সময়সূচি, রিপোর্টের ছাঁকনি, খোঁজা (৬ অক্টোবর ২০২৬)।
     *
     * ⓘ হেডারে একটা শাখা বাছা থাকলে সেটা আর শাখাহীন (সব শাখার) এলাকা; "সব শাখা"-তে নাগাল আর
     * শাখাহীন; সীমাহীন মানুষ (মালিক "সব শাখা"-তে) সব।
     *
     * ── ⚠️ কেন global scope নয় ─────────────────────────────────────────────
     * দোকানের দাম ([[SalesPrice::chainOf()]]), স্কিম, চালান আর বিলের কাগজের পয়েন্ট-নাম, এলাকা ধরে বিক্রির
     * রিপোর্ট ([[SalesArea]]) — সবাই গ্রাহকের এলাকা থেকে **উপরে** হাঁটে। ⛔ দেখার মানুষের শাখা ধরে সারি লুকালে
     * ঐ হাঁটা মাঝপথে থামত: দামের তালিকা নীরবে বাদ, কাগজে পয়েন্টের নাম ফাঁকা। ⭐ তাই ছাঁকনি কেবল
     * **বাছাইয়ের** জায়গায়, নাম ধরে; কাগজ আর দাম পুরো গাছই পড়ে।
     */
    public function scopeInViewedBranch(Builder $query): Builder
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return $query;
        }

        $ids = app(DataScope::class)->viewBranchIds($user);
        $column = $this->qualifyColumn('branch_id');

        return $query->when($ids !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn($column, $ids)->orWhereNull($column)));
    }

    /**
     * ⭐ নতুন এলাকার শাখা — বাবার শাখা থাকলে সেটা, নইলে হেডারে বাছা শাখা; "সব শাখা"-তে বা উপরের
     * স্তরে (দেশ, বিভাগ, অঞ্চল) null।
     */
    public static function branchForNew(string $level, ?self $parent): ?int
    {
        if (! in_array($level, self::BRANCHED_LEVELS, true)) {
            return null;
        }

        if ($parent?->branch_id !== null) {
            return (int) $parent->branch_id;
        }

        $user = auth()->user();
        $scope = app(DataScope::class);

        return $user instanceof User && $scope->viewsOneBranch($user) ? ($scope->viewBranchIds($user)[0] ?? null) : null;
    }

    /**
     * ⭐ ঠিকানায় অন্য শাখার এলাকা — দেখা নেই, বদলানো নেই (৪০৪)।
     *
     * ⓘ পর্দার প্রতিটা দরজা (`show`, `edit`, `update`, নিষ্ক্রিয়, মোছা) এই পথেই মডেল পায়।
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return $this->resolveRouteBindingQuery($this->newQuery()->inViewedBranch(), $value, $field)->first();
    }

    /**
     * এই প্রতিষ্ঠানে যে স্তরগুলো চালু।
     *
     * সেটিংস থেকে আসে, কোড থেকে নয় — একই ইনস্টলেশনে এক কোম্পানি
     * টেরিটরি ব্যবহার করতে পারে আর অন্যটা না।
     *
     * @return list<string>
     */
    public static function activeLadder(): array
    {
        $settings = app(SettingsService::class);

        return array_values(array_filter(self::LADDER, fn (string $level) => match ($level) {
            self::REGION => $settings->enabled('master_data.region_enabled'),
            self::TERRITORY => $settings->enabled('master_data.territory_enabled'),
            default => true,
        }));
    }

    /**
     * এই স্তরের ঠিক উপরের চালু স্তর।
     *
     * অঞ্চল বন্ধ থাকলে এরিয়ার বাবা হয় বিভাগ, অঞ্চল নয় — বন্ধ স্তরটা
     * এড়িয়ে যেতে হয়, নাহলে গাছে একটা ফাঁক তৈরি হত যেখানে কিছু বসানো
     * যেত না।
     */
    public static function parentLevelOf(string $level): ?string
    {
        $ladder = self::activeLadder();
        $index = array_search($level, $ladder, true);

        if ($index === false || $index === 0) {
            return null;
        }

        return $ladder[$index - 1];
    }

    public static function childLevelOf(string $level): ?string
    {
        $ladder = self::activeLadder();
        $index = array_search($level, $ladder, true);

        if ($index === false || $index === count($ladder) - 1) {
            return null;
        }

        return $ladder[$index + 1];
    }

    /**
     * পূর্বপুরুষ থেকে নিজে পর্যন্ত পথ।
     *
     * @return Collection<int, self>
     */
    public function ancestors(): Collection
    {
        $chain = new Collection;
        $node = $this->parent;

        // গভীরতার সীমা: তথ্য নষ্ট হয়ে চক্র তৈরি হলে এই লুপটা কখনো
        // থামত না। মই সাত স্তরের, তাই দশ যথেষ্ট।
        for ($depth = 0; $node !== null && $depth < 10; $depth++) {
            $chain->prepend($node);
            $node = $node->parent;
        }

        return $chain;
    }

    /** "ময়মনসিংহ › ত্রিশাল › রুট-৩" — ঠিকানার পুরো পথ। */
    public function path(string $separator = ' › '): string
    {
        return $this->ancestors()
            ->map(fn (self $node) => $node->name())
            ->push($this->name())
            ->implode($separator);
    }

    /**
     * নিজে ও নিচের সব।
     *
     * @return Collection<int, self>
     */
    public function selfAndDescendants(): Collection
    {
        /*
         * এক কোয়েরিতে সবাই — গাছ বেয়ে ধাপে ধাপে নয়।
         *
         * সম্পাদনার পর্দা এটাকে ডাকে ("নিজে ও নিজের নিচের কেউ বাবা হতে
         * পারে না")। আগে প্রতিটা ধাপে একটা কোয়েরি যেত, আর এলাকার মই
         * সাতটা ধাপ গভীর — দেশ খুলতে গেলে শাখা যত, কোয়েরিও তত।
         * [[Account::selfAndDescendants()]]-এ একই সমস্যা, একই সমাধান।
         */
        /** @var \Illuminate\Support\Collection<int|string, Collection<int, self>>|null $pool */
        $pool = $this->relationLoaded('children')
            ? null
            : static::query()->select(['id', 'parent_id'])->get()->groupBy('parent_id');

        return $this->gather($pool);
    }

    /**
     * নিজে ও নিচের সবাই — আগে থেকে আনা তালিকা ধরে।
     *
     * @param  \Illuminate\Support\Collection<int|string, Collection<int, self>>|null  $pool
     * @return Collection<int, self>
     */
    private function gather(?\Illuminate\Support\Collection $pool): Collection
    {
        // ⓘ $this-এর ধরন self-ই (PHPStan-এর Collection অপরিবর্তনীয়, তাই নাম ধরে বলা)
        /** @var Collection<int, self> $all */
        $all = new Collection([$this]);

        $children = $pool === null
            ? $this->children
            : ($pool->get($this->getKey()) ?? new Collection);

        foreach ($children as $child) {
            $all = $all->merge($child->gather($pool));
        }

        return $all;
    }

    /** এটাই কি সবচেয়ে নিচের স্তর — যেখানে ডেলিভারি হয়। */
    public function isRoute(): bool
    {
        return $this->level === self::ROUTE;
    }

    // ── Drillable — নিয়ম ১ ────────────────────────────────────────────

    public static function drillSourceType(): string
    {
        return 'location';
    }

    public function drillDocumentNo(): string
    {
        return $this->code;
    }

    public function drillLabel(): string
    {
        return $this->path();
    }

    /**
     * লেবেল বানাতে যা যা লাগে — খোঁজা এটা আগে থেকেই তোলে।
     *
     * ⓘ `path()` উপরের দিকে হেঁটে যায়, তাই `parent` ছাড়া ওটা প্রতিটা
     * সারিতে একটা করে কোয়েরি করত (উন্নয়নে ব্যতিক্রম, চালু সার্ভারে N+1)।
     *
     * ── ⛔ এক স্তর যথেষ্ট নয় — মেপে দেখা, ১৪ সেপ্টেম্বর ২০২৬ ─────────
     * প্রথম চেষ্টায় এখানে কেবল `['parent']` ছিল, আর **তবু ৫০০ আসত**:
     *
     *     LazyLoadingViolationException: Attempted to lazy load [parent]
     *     on model [MasterData\Models\Location]
     *
     * ⓘ কারণ [[ancestors()]] এক স্তরে থামে না — সে `$node->parent` ধরে
     * **উপরে উঠতেই থাকে** (দশ স্তরের নিরাপত্তা-সীমা পর্যন্ত)। ⚠️ এক
     * স্তর তুললে দ্বিতীয় স্তরেই আবার lazy load।
     *
     * ⭐ তাই শিকলটা পূর্ণ: সাতটা স্তর, কারণ `ancestors()`-এর নিজের
     * মন্তব্যেই লেখা *"মই সাত স্তরের"*। ⓘ Eloquent নেস্টেড `with`-এ
     * প্রতি স্তরে **একটা** কোয়েরি করে, সারি প্রতি নয় — অর্থাৎ খরচ
     * সাতটা কোয়েরি, যত সারিই মিলুক।
     *
     * ⚠️ মই যেদিন আট স্তরের হবে, সেদিন এখানে একটা `parent` যোগ করতে
     * হবে। লক্ষণ: উন্নয়নে আবার ঐ ব্যতিক্রম, চালু সার্ভারে নীরব N+1।
     *
     * @return list<string>
     */
    public static function drillRelations(): array
    {
        return ['parent.parent.parent.parent.parent.parent.parent'];
    }

    public function drillRoute(): array
    {
        return ['master_data.location.show', ['location' => $this->id]];
    }
}
