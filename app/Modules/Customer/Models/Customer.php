<?php

declare(strict_types=1);

namespace App\Modules\Customer\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\HasActiveState;
use App\Core\Concerns\HasDocumentStatus;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Contracts\CreditHolds;
use App\Core\Contracts\Drillable;
use App\Core\Contracts\IsAMasterRecord;
use App\Core\Services\DataScope;
use App\Core\Support\PartySearch;
use App\Core\Support\ViewedBranch;
use App\Models\Branch;
use App\Models\LedgerEntry;
use App\Models\User;
use App\Models\UserDataScope;
use App\Modules\Customer\Support\ConductType;
use App\Modules\MasterData\Models\Location;
use App\Modules\MasterData\Models\PartyType;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * একজন গ্রাহক।
 *
 * Phase 2-এর কাজ: এই মডিউলটা দিয়েই ভিত্তিটা প্রমাণ করা (সেকশন ২.৩)।
 * তাই এখানে কোনো নতুন কৌশল নেই — যা যা Phase 1-এ বানানো হয়েছে সেগুলোই
 * ব্যবহার করা হচ্ছে: company scope, status, drill-down, নম্বর সিরিজ,
 * সেটিংস, অনুমতি। কোথাও কিছু আলাদা করে লিখতে হলে সেটাই ভিত্তির ফাঁক।
 */
/*
 * পোর্টালে ঢোকার জন্য গ্রাহক নিজেই প্রমাণীকরণযোগ্য।
 *
 * ── কেন আলাদা টেবিল নয় ──────────────────────────────────────────────
 * যিনি ঢোকেন তিনিই গ্রাহক। মাঝখানে একটা "পোর্টাল ব্যবহারকারী" টেবিল
 * বসালে "কোন লগইন কোন গ্রাহকের" প্রশ্নটা একটা জোড়ের উপর নির্ভর করত,
 * আর ওই জোড়ে একদিন ভুল হত — আর সেই একটা ভুলে এক গ্রাহক আরেকজনের
 * খাতা দেখে ফেলতেন।
 *
 * এখানে ভুল হওয়ার জায়গাই নেই: সারিটাই গ্রাহক।
 */
class Customer extends Model implements AuthenticatableContract, Drillable, IsAMasterRecord
{
    /**
     * ⓘ বাকির সীমার সইয়ের ছাপে না-সংরক্ষিত প্রস্তাব থাকে ([[CustomerService::withProposedLimit()]]) — সারি থেকে আবার মেলানো যায় না
     * ([[DocumentFingerprint::canRecheck()]], ১৩ অক্টোবর ২০২৬)।
     */
    public function fingerprintCarriesAProposal(): bool
    {
        return true;
    }

    use Authenticatable;
    use BelongsToCompany;
    use HasActiveState;
    use HasDocumentStatus;
    use HasFactory;
    use HasPublicId;
    use IsAudited;
    // ⭐ বিক্রয়কর্মী কেবল নিজের বাঁধা ডিলারের কাগজ দেখেন — ⛔১৬, ২ অক্টোবর ২০২৬ ([[DealerScope]])
    use \App\Core\Concerns\ScopedToUserDealers;
    use SoftDeletes;

    // ⭐ আদায় আর ভাউচারের বাছাইয়ে জের-থাকা নিষ্ক্রিয় গ্রাহকও ([[PickableWhileOwing]])
    use \App\Core\Concerns\PickableWhileOwing;

    protected $fillable = [
        'company_id', 'branch_id', 'location_id', 'code', 'name_en', 'name_bn', 'owner_name',
        'phone', 'email', 'address_en', 'address_bn', 'customer_type', 'party_type_id', 'channel_id',
        'credit_limit', 'credit_days', 'opening_balance', 'opening_date',
        'receivable_account_id', 'status', 'is_active', 'created_by',
        // ⭐ কাগজের ভাষা — বাংলা · English · দুই ভাষা; ফাঁকা = কোম্পানির (চেকলিস্ট ভা-১৬; [[PaperLanguage]])
        'paper_language',
        // ⭐ লয়্যালটি — জন্মদিনের অফার আর রেফারেল (Retail, ১৮ ডিসেম্বর ২০২৬)
        'birth_date', 'referred_by_id',
    ];

    /*
     * পাসওয়ার্ডটা কখনো `fillable`-এ নয়।
     *
     * গ্রাহক তৈরি বা সম্পাদনার ফর্ম থেকে ওটা বসানো যাবে না; বসে কেবল
     * পোর্টাল সার্ভিস থেকে, hash করে। fillable-এ থাকলে একটা সাধারণ
     * সম্পাদনার অনুরোধেই কেউ অন্যের পোর্টাল পাসওয়ার্ড বদলে দিতে
     * পারতেন।
     */
    protected $hidden = ['portal_password', 'remember_token'];

    /**
     * ⭐ সীমা আর বাকির দিনের প্রতিটা বদল নিজের ইতিহাসে — যে পথেই বদলাক (বাকি নিয়ন্ত্রণ ধাপ ১.৪, [[CustomerCreditChange]])।
     */
    protected static function booted(): void
    {
        static::updated(fn (self $customer) => CustomerCreditChange::recordFor($customer));
    }

    /**
     * অডিটে যা কখনো বসবে না।
     *
     * ── কেন hash-টাও নয় ────────────────────────────────────────────
     * bcrypt hash পড়ে পাসওয়ার্ড বলা যায় না, তাই প্রথমে মনে হয়
     * ওটা লিখে রাখায় ক্ষতি নেই। কিন্তু নিরীক্ষার পর্দা যিনি দেখতে
     * পান তিনি তখন প্রতিটা গ্রাহকের hash হাতে পান — আর অফলাইনে
     * hash ভাঙা যায়, সময় নিয়ে, কেউ না জেনে।
     *
     * কোরের `NEVER_LOGGED` তালিকায় `password` আছে, কিন্তু ঘরটার নাম
     * এখানে `portal_password` (কেন, তা নিচে লেখা) — তাই ওই তালিকাটা
     * একে চেনে না। মডেলকেই বলতে হয়।
     *
     * ঘটনাটা হারায় না: `CustomerPortalService` কাজটা আলাদা করে
     * খাতায় তোলে, মান ছাড়া।
     *
     * @return list<string>
     */
    public function auditIgnores(): array
    {
        return ['portal_password'];
    }

    /**
     * পাসওয়ার্ডের ঘরটা `password` নয়, `portal_password`।
     *
     * ── কেন নামটা আলাদা ─────────────────────────────────────────────
     * `customers` টেবিলটা প্রথমে একটা মাস্টার ডাটার টেবিল, তারপর একটা
     * লগইনের টেবিল। `password` নামে একটা ঘর বসালে গ্রাহকের রপ্তানি,
     * ইমপোর্ট আর API-তে ওটা নীরবে ঘুরে বেড়াত, আর কেউ না কেউ একদিন
     * সেটা দেখে ফেলত।
     *
     * ── এই দুইটা পদ্ধতি না থাকলে যা হত ──────────────────────────────
     * `Authenticatable` ট্রেইট ডিফল্টে `$this->password` খোঁজে, যেটা
     * এখানে সবসময় null। ফলে `attempt()` **কখনোই সফল হত না** — সঠিক
     * পাসওয়ার্ডেও নয়। আর ব্যর্থতাটা নীরব: পর্দা কেবল বলত "কোড আর
     * পাসওয়ার্ড মিলছে না", আর কেউ ধরতে পারত না দোষটা কোথায়।
     *
     * ধরা পড়েছে টেস্টে — লগইন সফল দেখাচ্ছিল, অথচ গার্ডে কোনো
     * ব্যবহারকারী বসছিল না।
     */
    /**
     * ⭐ ডিলারের দেয়াল গ্রাহকের নিজের সারিতে — ডিলারটা সারিটাই (⛔১৬, ২ অক্টোবর ২০২৬)।
     *
     * ⓘ শাখার দেয়াল এখানে ইচ্ছা করে গ্লোবাল নয় ([[scopeInViewedBranch()]]), কারণ কাগজ এক
     * শাখার আর পক্ষ শাখা পেরোয়। ডিলারের দেয়ালে সেই সমস্যা নেই: একটা কাগজ দেখা যায় ঠিক তখনই,
     * যখন তার ডিলার দেখা যায় — তাই `$invoice->customer` কখনো খালি আসে না।
     */
    public function dealerScopeColumn(): string
    {
        return 'id';
    }

    public function getAuthPasswordName(): string
    {
        return 'portal_password';
    }

    public function getAuthPassword(): string
    {
        return (string) $this->portal_password;
    }

    protected function casts(): array
    {
        return [
            'credit_limit' => 'decimal:4',
            'temp_credit_limit' => 'decimal:4',
            'temp_credit_limit_until' => 'date',
            'birth_date' => 'date',
            'credit_days' => 'integer',
            'opening_balance' => 'decimal:4',
            'opening_date' => 'date',
            'portal_enabled' => 'boolean',
            'portal_last_login_at' => 'datetime',
            'portal_password' => 'hashed',
            'is_active' => 'boolean',
            'credit_blocked_at' => 'datetime',
        ];
    }

    /**
     * ⭐ "বাকি বন্ধ" — হাতে বসানো পতাকা, বাকি ও আদায় (৫ অক্টোবর ২০২৬; [[CustomerService::blockCredit()]])।
     *
     * ⓘ বসানো থাকলে নতুন বাকি কোনো পথে যায় না, পুরো টাকা দিলে কেনা চলে ([[CreditExposure::stopsFor()]])।
     * ⛔ `fillable`-এ নয় — সম্পাদনার ফর্ম থেকে নীরবে বসানো-তোলা যেত, কারণ আর কে-কবে ছাড়াই।
     */
    public function isCreditBlocked(): bool
    {
        return $this->credit_blocked_at !== null;
    }

    /**
     * ⭐ চলতি সীমা — অস্থায়ী সীমা তার শেষ দিন পর্যন্ত, তারপর নিজে থেকেই সাধারণ সীমা (মালিকের উত্তর ৩, ১১ অক্টোবর ২০২৬)।
     *
     * ⓘ ফেরানোর কোনো কাজ চলে না — প্রতিবার পড়ার সময়েই হিসাব, তাই শেষ দিনের পরদিন সকালে কাউকে কিছু করতে হয় না।
     * ⓘ অস্থায়ীটা সাধারণের চেয়ে কম হলে সাধারণই — অস্থায়ী সীমা বাড়তি দেওয়ার জন্য, কেটে নেওয়ার জন্য নয় (পরে সাধারণ সীমা
     * বাড়ালে পুরনো অস্থায়ী সেটা কমাত)।
     * ⛔ দেয়াল, পাতা আর তালিকা সবাই এটাই পড়ে ([[wouldExceedCreditLimit()]], [[CreditExposure]]); `credit_limit` সরাসরি পড়লে
     * অস্থায়ী সীমা কোথাও গোনা হত, কোথাও না।
     */
    public function effectiveCreditLimit(): string
    {
        $base = bcadd((string) ($this->credit_limit ?? '0') ?: '0', '0', 4);

        if (! $this->hasLiveTemporaryLimit()) {
            return $base;
        }

        $temporary = bcadd((string) $this->temp_credit_limit, '0', 4);

        return bccomp($temporary, $base, 4) > 0 ? $temporary : $base;
    }

    /** অস্থায়ী সীমা আজও চলছে কি না — শেষ দিনটাও গোনা */
    public function hasLiveTemporaryLimit(): bool
    {
        return $this->temp_credit_limit !== null
            && $this->temp_credit_limit_until !== null
            && ! Carbon::today()->gt($this->temp_credit_limit_until);
    }

    /**
     * চলতি সীমা, SQL-এ — তালিকার ছাঁকনির জন্য ([[scopeOverCreditLimit()]]); নিয়ম [[effectiveCreditLimit()]]-এরই।
     *
     * @return array{0: string, 1: list<string>}
     */
    public static function effectiveLimitSql(string $table = 'customers'): array
    {
        return [
            "CASE WHEN {$table}.temp_credit_limit IS NOT NULL AND {$table}.temp_credit_limit_until >= ? "
            ."AND {$table}.temp_credit_limit > COALESCE({$table}.credit_limit, 0) "
            ."THEN {$table}.temp_credit_limit ELSE COALESCE({$table}.credit_limit, 0) END",
            [Carbon::today()->toDateString()],
        ];
    }

    /** ⭐ বাকি বন্ধের ধরন — চেক ফেরতে নিজে থেকে বসা; খোলেন কেবল মালিক ([[CustomerService::clearCreditBlock()]]); খালি = হাতে বসানো */
    public const BLOCK_BOUNCED_CHEQUE = 'bounced_cheque';

    /**
     * কে বাকি বন্ধ করেছেন
     *
     * @return BelongsTo<User, $this>
     */
    public function creditBlocker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'credit_blocked_by');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * গ্রাহকের ধরন — খুচরা, পাইকারি, ডিলার।
     *
     * মাস্টার তালিকা থেকে, মুক্ত লেখা নয়: আগে customer_type ছিল একটা
     * string, আর কেউ "খুচরা", কেউ "Retail", কেউ শেষে একটা স্পেস দিয়ে
     * লিখত। "কোন ধরনের গ্রাহক সবচেয়ে বেশি" প্রশ্নের উত্তর তখন বের করা
     * যেত না।
     *
     * @return BelongsTo<PartyType, $this>
     */
    public function partyType(): BelongsTo
    {
        return $this->belongsTo(PartyType::class, 'party_type_id');
    }

    /**
     * বিক্রয়ের পথ — কাগজে বিক্রির দিনেরটাই বসে (CarriesTheSalesChannel), তাই এটা বদলালে ইতিহাস বদলায় না।
     *
     * @return BelongsTo<\App\Modules\MasterData\Models\SalesChannel, $this>
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(\App\Modules\MasterData\Models\SalesChannel::class, 'channel_id')->withTrashed();
    }

    /**
     * ধরনের নাম — নতুন সম্পর্ক থেকে, না থাকলে পুরনো লেখাটা।
     *
     * পুরনো কলামটা রাখা হয়েছে যাতে মাইগ্রেশনে যেগুলো নাম মিলিয়ে জোড়া
     * যায়নি সেগুলো হারিয়ে না যায় — কেউ পরে হাতে মিলিয়ে দিতে পারবে।
     */
    public function typeName(): ?string
    {
        return $this->partyType?->name() ?? $this->customer_type;
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * সব আচরণ-নোট — চলমান ও নামানো, নতুন আগে (গ্রাহকের পাতার ইতিহাসে)।
     *
     * @return HasMany<CustomerConduct, $this>
     */
    public function conductNotes(): HasMany
    {
        return $this->hasMany(CustomerConduct::class)->latest('recorded_at');
    }

    /**
     * চলমান পতাকা — সরাসরি বিক্রয়ে এটাই EAGER-LOAD করা হয়।
     *
     * সম্পর্ক (কোয়েরি নয়) বলেই `Customer::with('activeConductNotes')` দিয়ে
     * সব গ্রাহকের পতাকা এক কোয়েরিতে ওঠে — ৯১ পার্টি, ৯১ রিকোয়েস্ট নয়।
     *
     * @return HasMany<CustomerConduct, $this>
     */
    public function activeConductNotes(): HasMany
    {
        return $this->hasMany(CustomerConduct::class)
            ->where('is_active', true)
            ->latest('recorded_at');
    }

    /**
     * চলমান আচরণ, চিপ আঁকার জন্য — গুরুত্বের ক্রমে: ঝুঁকি আগে, তারপর
     * লক্ষণীয়, ভালো শেষে।
     *
     * কাউন্টারে দাঁড়িয়ে "চেক ফেরত গেছে" জানাটা "দ্রুত নামায়"-এর চেয়ে
     * জরুরি, তাই ঝুঁকি আগে। label/severity ভান্ডার ([[ConductType]])
     * থেকে গোনা — লোড করা সম্পর্কের উপর, তাই বাড়তি কোনো কোয়েরি নেই।
     *
     * @return Collection<int, array{label: string, severity: string, recorded_at: Carbon}>
     */
    public function activeConduct(?string $locale = null): Collection
    {
        $rank = [ConductType::RISK => 0, ConductType::NOTICE => 1, ConductType::GOOD => 2];

        return $this->activeConductNotes
            ->map(fn (CustomerConduct $note): array => [
                'label' => $note->label($locale),
                'severity' => $note->severity(),
                'recorded_at' => $note->recorded_at,
            ])
            ->sortBy(fn (array $row): int => $rank[$row['severity']] ?? 1)
            ->values();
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

    public function address(?string $locale = null): ?string
    {
        $locale = $locale ?? app()->getLocale();

        if ($locale === 'bn' && filled($this->address_bn)) {
            return $this->address_bn;
        }

        return $this->address_en;
    }

    /**
     * নাম, কোড, ফোন, মালিকের নাম, ঠিকানা, পয়েন্ট বা এরিয়া — যেকোনোটা দিয়ে খোঁজা।
     *
     * কাউন্টারে দাঁড়ানো অবস্থায় কেউ গ্রাহকের কোড মনে রাখে না, কিন্তু
     * ফোন নম্বরটা প্রায়ই হাতের কাছে থাকে।
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        /*
         * ⭐ মালিক, ১ অক্টোবর ২০২৬: *"কোড, নাম, পয়েন্ট, এরিয়া, ঠিকানা, মালিকের নাম, মোবাইল —
         * egulo zekono titei hobe"*। ⓘ পয়েন্ট আর এরিয়া গাছে থাকে: গ্রাহকের নিজের জায়গা,
         * তার উপরের ধাপ, আর তারও উপরের ধাপ — যেকোনোটার নাম মিললেই।
         * ⭐ নিয়মটা এখন এক জায়গায়, সরবরাহকারীর সাথে ভাগে ([[PartySearch]], মালিক ২৩ নভেম্বর ২০২৬):
         * প্রতিটা শব্দ কোনো ঘরে মিলতে হবে, আর মোবাইলের শেষ চার অঙ্কেও আসে।
         */
        return PartySearch::apply(
            $query,
            $term,
            ['name_en', 'name_bn', 'code', 'owner_name', 'address_en', 'address_bn'],
            ['phone'],
            'location_id',
        );
    }

    /**
     * দোকানটা গাছের কোন ধাপে বসে — সচরাচর পয়েন্ট।
     *
     * @return BelongsTo<Location, $this>
     */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    /**
     * ⭐ দোকানের পয়েন্টের নাম — নিজের ধাপ পয়েন্ট হলে সেটা, নইলে তার মা; বাংলা আগে; পয়েন্টে না বসলে null।
     *
     * ⓘ মালিক, ৭ অক্টোবর ২০২৬: *"app e sob jaygay customer er pase obosoi point dibe nahoy cina zayna"* — ফোনের প্রতিটা
     * দরজা গ্রাহকের নামের পাশে এটাই পাঠায়; সিঙ্কও ([[CustomerSync]])। এক নিয়ম, এক জায়গায়। ডাকার আগে `location.parent`
     * একসাথে আনুন, নইলে তালিকায় সারি-প্রতি ডাক।
     */
    public function pointName(): ?string
    {
        foreach ([$this->location, $this->location?->parent] as $place) {
            if ($place !== null && $place->level === Location::POINT) {
                $name = trim((string) ($place->name_bn ?: $place->name_en));

                return $name === '' ? null : $name;
            }
        }

        return null;
    }

    /**
     * ⭐ গ্রাহকের শাখার নাম — মালিক, ১৯ অক্টোবর ২০২৬ (স্থায়ী নিয়ম): *"গ্রাহকের নামের পাশে পয়েন্ট দিতে হবে অবশ্যই, সব জায়গায়, আর
     * শাখার নামও দিতে হবে।"* ⓘ ভাষা ধরে নাম (কোড "MMS"-এর মতো, পড়া যায় না)। ডাকার আগে `branch` একসাথে আনুন।
     */
    public function branchName(): ?string
    {
        $name = trim((string) $this->branch?->name());

        return $name === '' ? null : $name;
    }

    /**
     * ⭐ জায়গা — "পয়েন্ট · শাখা"; যেটা নেই সেটা বাদ, দুটোই না থাকলে null। আলাদা পয়েন্টের কলামে এটাই বসে।
     */
    public function placeName(): ?string
    {
        $place = implode(' · ', array_filter([$this->pointName(), $this->branchName()]));

        return $place === '' ? null : $place;
    }

    /**
     * নাম, পয়েন্ট আর শাখা একসাথে — "নাম · পয়েন্ট · শাখা"; যেটা নেই সেটা বাদ। ফোনের বিজ্ঞপ্তির লেখায় (মালিক, ৭ অক্টোবর ২০২৬:
     * "app e notification e customer er sathe point nai"; শাখা ১৯ অক্টোবর থেকে) — এক নিয়ম, এক জায়গায়।
     * ⚠️ ডাকার আগে `location.parent` আর `branch` একসাথে আনুন, নইলে তালিকায় সারি-প্রতি ডাক।
     */
    public function nameWithPoint(): string
    {
        // ⭐ Managio-তে পয়েন্টের নাম নয় — কেবল গ্রাহকের নাম (মালিক, ১৫ ডিসেম্বর ২০২৬)
        if (\App\Modules\MasterData\Support\PartyKinds::isManagio()) { // ⓘ দোকানের পরিবার, সংস্করণ নয় (২২ ডিসেম্বর ২০২৬)
            return $this->name();
        }

        $place = $this->placeName();

        return $this->name().($place === null ? '' : ' · '.$place);
    }

    /**
     * ⭐ কাউন্টারে (POS) — নাম আর পয়েন্ট, শাখা নয়: কাউন্টার নিজেই একটা শাখার, তাই প্রতিটা নামের পাশে একই শাখা কেবল জায়গা খায়
     *   (মালিক, ১৮ ডিসেম্বর ২০২৬: "ABOS POS-এ কাস্টমারের নামের সাথে ব্রাঞ্চের নাম দেখায় … ঠিক করে দিবা")। Managio-তে কেবল নাম, আগের মতো।
     */
    public function nameAtCounter(): string
    {
        if (\App\Modules\MasterData\Support\PartyKinds::isManagio()) { // ⓘ দোকানের পরিবার, সংস্করণ নয় (২২ ডিসেম্বর ২০২৬)
            return $this->name();
        }
        $point = $this->pointName();

        return $this->name().($point === null ? '' : ' · '.$point);
    }

    /**
     * ⭐ জায়গার জন্য যা একসাথে আনতে হয় — পয়েন্ট (নিজের ধাপ আর মা) আর শাখা। তালিকা, পিকার আর ড্যাশবোর্ড এটা দিয়েই আনে,
     * যাতে কোথাও একটা বাদ পড়ে সারি-প্রতি প্রশ্ন না যায়।
     */
    public const PLACE = ['location.parent', 'branch'];

    /**
     * ⓘ অন্য কাগজের ভেতর দিয়ে — `Customer::placeVia('customer')` → `['customer.location.parent', 'customer.branch']`,
     * `placeVia('challan.customer')` → চালানের গ্রাহকের।
     *
     * @return list<string>
     */
    public static function placeVia(string $relation): array
    {
        return array_map(fn (string $r) => $relation.'.'.$r, self::PLACE);
    }

    /**
     * ⭐ ব্রাউজারের পিকারের খোঁজার লেখা — [[scopeSearch()]]-এর একই ঘর ([[PartySearch]]; মালিক, ২৩ নভেম্বর ২০২৬): দুই নাম, কোড,
     * মালিকের নাম, ঠিকানা (দুই ভাষা), মোবাইল (ফাঁক-ড্যাশ ছাড়াও — শেষ চার অঙ্কে মেলে), আর পয়েন্ট ও তার উপরের দুই ধাপ।
     * ⓘ কেবল আগে তোলা ধাপ পড়ে, প্রশ্ন নয় — ডাকার আগে `location.parent.parent` একসাথে আনুন।
     */
    public function searchText(): string
    {
        $places = [];
        $place = $this->relationLoaded('location') ? $this->getRelation('location') : null;

        for ($step = 0; $step < 3 && $place instanceof Model; $step++) {
            $places[] = $place->getAttribute('name_en');
            $places[] = $place->getAttribute('name_bn');
            $place = $place->relationLoaded('parent') ? $place->getRelation('parent') : null;
        }

        return mb_strtolower(collect([
            $this->name_en, $this->name_bn, $this->code, $this->owner_name,
            $this->address_en, $this->address_bn, $this->phone,
            filled($this->phone) ? preg_replace('/\D+/', '', (string) $this->phone) : null,
            ...$places,
        ])->filter(fn ($v) => filled($v))->map(fn ($v) => (string) $v)->unique()->implode(' '));
    }

    /**
     * পিকারের নাম — "নাম · পয়েন্ট · শাখা", নিষ্ক্রিয় হলে চিহ্নসহ ([[PickableWhileOwing::pickerName()]]-এর গ্রাহকের রূপ)।
     * ⚠️ ডাকার আগে [[PLACE]] একসাথে আনুন।
     */
    public function pickerName(): string
    {
        return $this->is_active ? $this->nameWithPoint() : $this->nameWithPoint().' — '.__('core.inactive_with_balance');
    }

    /**
     * উপরের এরিয়াটা — জমা রাখা নয়, গাছ থেকে গোনা।
     *
     * ── কেন কলামে রাখা হয় না ────────────────────────────────────────
     * একটা পয়েন্ট একদিন অন্য এরিয়ায় সরতে পারে (এলাকা ভাগ হয়, নতুন
     * এরিয়া খোলে)। কলামে জমা থাকলে ওই দিনের পর গ্রাহকের সারিতে পুরনো
     * এরিয়াটাই লেখা থেকে যেত, আর তালিকা ও গাছ দুই রকম কথা বলত।
     *
     * গ্রাহক নিজেই এরিয়ায় বসলে সেটাই ফেরে — নিচের ধাপ না থাকলে উপরে
     * খোঁজার কিছু নেই।
     */
    public function area(): ?Location
    {
        $node = $this->location;

        if ($node === null) {
            return null;
        }

        if ($node->level === Location::AREA) {
            return $node;
        }

        return $node->ancestors()->firstWhere('level', Location::AREA);
    }

    /**
     * মইয়ের একটা নির্দিষ্ট ধাপ — গ্রাহকের নিজের জায়গা থেকে উপরে খুঁজে।
     *
     * ⓘ তালিকার "পয়েন্ট" আর "এরিয়া" কলামের জন্য, ১৯ সেপ্টেম্বর ২০২৬।
     * ⚠️ "এরিয়া" এখন `territory` চাবি — মালিক নাম বদলেছেন (06e0d8cd:
     * Territory → Area, Area → Region), চাবি নয়। [[area()]] পুরনো `area`
     * চাবিটাই খোঁজে (যেটা এখন "Region" লেখে), আর অন্য পর্দা ওটা ব্যবহার করে;
     * তাই এটা আলাদা, আর ধাপটা ডাকার সময় বলা হয়।
     *
     * ⓘ মই আগে থেকে আনা থাকলে ([[CustomerController::index()]] ছয় ধাপ আনে)
     * কোনো নতুন কোয়েরি হয় না।
     */
    public function ladderNode(string $level): ?Location
    {
        $node = $this->location;

        while ($node !== null) {
            if ($node->level === $level) {
                return $node;
            }

            $node = $node->parent;
        }

        return null;
    }

    /**
     * আর কত ধার দেওয়া যায়।
     *
     * ── সীমা শূন্য মানে সীমাহীন, বন্ধ নয় ────────────────────────────
     * wouldExceedCreditLimit()-এ একই সিদ্ধান্ত, একই কারণে: শূন্যকে
     * "কিছুই বাকি রাখা যাবে না" ধরলে নতুন গ্রাহকের প্রথম বিলটাই আটকে
     * যেত। তাই সীমা বসানো না থাকলে এখানে null ফেরে — "প্রযোজ্য নয়",
     * আর পর্দায় একটা ড্যাশ। শূন্য দেখালে মানুষ ভাবত ধার শেষ।
     *
     * ঋণাত্মক হয় না: সীমা ছাড়িয়ে গেলে বাকি "শূন্য", আর ছাড়িয়ে যাওয়ার
     * খবরটা আলাদা করে দেখানো হয় (over_limit বার্তা)।
     */
    public function availableLimit(): ?string
    {
        // ⭐ চলতি সীমা — অস্থায়ীসহ ([[effectiveCreditLimit()]])
        $limit = $this->effectiveCreditLimit();

        if (bccomp($limit, '0', 4) === 0) {
            return null;
        }

        /*
         * ⭐ বাকির ইঞ্জিনের নিজের অঙ্ক — এক উৎস, দ্বিতীয় যোগ নয় (ফাঁক ৪৮, ২০ অক্টোবর ২০২৬; [[CreditHolds::availableOf()]])।
         * ⓘ ব্যবহৃত অংশ ([[creditUsed()]]) একই টুকরোগুলো গোনে — হিসাবের পর্দার চুক্তি ([[PartyCreditLimit]]) দুটোই পড়ে
         *   (fe, ২৬ অক্টোবর ২০২৬: main-এর ইঞ্জিন আর cb-র ভাগ এক জোড়ায়)।
         */
        $engine = app(CreditHolds::class)->availableOf((int) $this->id);

        if ($engine !== null) {
            return $engine;
        }

        // ⓘ ইঞ্জিন জানে না (বিক্রয় বন্ধ: [[NoCreditHolds]] — আটকে থাকা ০, চেক ০) — তখন ব্যবহৃতের একই যোগ, খাতাই
        $left = bcsub($limit, $this->creditUsed(), 4);

        return bccomp($left, '0', 4) > 0 ? $left : '0.0000';
    }

    /**
     * ⭐ সীমার কতটা ব্যবহৃত — বকেয়া + আটকে থাকা + ক্লিয়ার না হওয়া চেক; [[availableLimit()]] আর হিসাবের পর্দার
     * [[CustomerCreditLimit]] দুজনেই এটা পড়ে (মিল-তালিকা #১৯, ২৫ অক্টোবর ২০২৬) — ⛔ দ্বিতীয় কোনো উপায়ে গোনা নয়।
     */
    public function creditUsed(): string
    {
        /*
         * ⭐ আটকে থাকা টাকাও — ২৬ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ বিল না হওয়া ডিও আর খসড়া বিল সীমা আটকায় (মালিকের নির্দেশ)।
         * ⚠️ কেবল খাতা দেখলে এই পাতা কাউন্টারের চেয়ে বেশি দেখাত, আর
         * একই গ্রাহকের দুই পর্দায় দুই সংখ্যা থাকত।
         */
        $used = bcadd($this->outstanding(), $this->heldCredit(), 4);

        /*
         * ⭐ ক্লিয়ার না হওয়া চেকও — বাকি-নিয়ন্ত্রণের পাতা আর দেয়ালের একই হিসাব ([[CreditExposure::positionsFor()]];
         * পূর্ণ নিরীক্ষা §৫, ১৮ অক্টোবর ২০২৬)। ⛔ আগে এই পাতা চেকের টাকা বাদ দিত না, তাই একই গ্রাহকে এখানে বেশি "ব্যবহারযোগ্য"
         * দেখাত আর কাউন্টারের দেয়াল কম দিত।
         */
        return bcadd($used, app(CreditHolds::class)->unclearedChequesOf((int) $this->id), 4);
    }

    /**
     * খাতার বাইরে আটকে থাকা বাকি — বিল না হওয়া ডিও আর খসড়া বিল।
     *
     * ⓘ হিসাবটা বিক্রয়ের ([[CreditHolds]]); এই মডেল কেবল জিজ্ঞেস করে।
     */
    public function heldCredit(): string
    {
        return app(CreditHolds::class)->heldFor((int) $this->id);
    }

    /*
     * এখানে একসময় lastPurchaseOn() ছিল, আর সেটা `SalesInvoice` খুঁজত।
     *
     * ── কেন সেটা সরল ────────────────────────────────────────────────
     * Sales নির্ভর করে Customer-এর উপর। Customer আবার Sales খুঁজলে
     * চক্র — customer → sales → customer। module.php-তে ঘোষণা করে
     * দিলে চক্রটা "বৈধ" হত, সমাধান হত না: দুইটার একটাকেও আলাদা করে
     * বন্ধ বা বদলানো যেত না, আর বিক্রয় বন্ধ থাকা প্রতিষ্ঠানে গ্রাহকের
     * পাতাটাই খুলত না।
     *
     * "শেষ কেনা কবে" কথাটা আসলে বিক্রয়ের, গ্রাহক কেবল তার বিষয়। তাই
     * উত্তরটা এখন Sales দেয় (SalesFacts), আর গ্রাহকের পাতা কেবল
     * জিজ্ঞেস করে "এই রেকর্ড সম্পর্কে কারও কিছু বলার আছে?" — কে বলল
     * তা না জেনেই।
     */

    /**
     * এই গ্রাহকের বর্তমান পাওনা।
     *
     * পুরোটাই লেজার থেকে। লেজারে সব লেনদেনই আছে (Posting engine ছাড়া কেউ
     * লেখে না), তাই আলাদা করে "due" কলাম রাখা হয়নি — রাখলে সেটা একদিন
     * লেজারের সাথে অমিল হত, আর কোনটা সত্যি তা বলার উপায় থাকত না।
     *
     * খোলা ব্যালেন্স আগে এখানে যোগ করা হত, কারণ ওটা শুধু গ্রাহকের সারিতে
     * বসত। ফল: এই পাতায় পাওনা দেখাত, অথচ ট্রায়াল ব্যালেন্স বা বকেয়া
     * তালিকায় অঙ্কটা কোথাও ছিল না — ওরা লেজার থেকে গোনে। এখন খোলা
     * ব্যালেন্সও একটা দাখিলা (OpeningBalanceService), তাই এখানে যোগ
     * করলে দ্বিগুণ হত।
     */
    public function outstanding(): string
    {
        /*
         * তালিকা withOutstanding() দিয়ে এলে নিটটা সারির সাথেই এসেছে —
         * তখন আবার কোয়েরি চালানো মানে ৫০ সারিতে ৫০টা কোয়েরি।
         */
        $net = $this->getAttribute('outstanding_net')
            ?? LedgerEntry::query()
                ->forParty('customer', $this->id)
                ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0) as net')
                ->value('net')
            ?? 0;

        return bcadd((string) $net, '0', 4);
    }

    /**
     * তালিকার জন্য বকেয়া — সারি প্রতি একটা নয়, পুরোটার জন্য একটা কোয়েরি।
     *
     * সাব-কোয়েরি হওয়ায় এটা দিয়ে ডাটাবেজেই সাজানো যায়। PHP-তে সাজালে
     * শুধু চলতি পাতাটা সাজত — "সবচেয়ে বেশি বকেয়া আগে" বেছে নিয়েও
     * ব্যবহারকারী দ্বিতীয় পাতায় আরও বড় অঙ্ক পেতেন।
     */
    public function scopeWithOutstanding(Builder $query): Builder
    {
        $net = LedgerEntry::query()
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0)')
            ->whereColumn('ledger_entries.party_id', 'customers.id')
            ->where('ledger_entries.party_type', self::drillSourceType());

        // customers.* না দিলে addSelect শুধু সাব-কোয়েরিটাই আনত
        return $query->addSelect(['customers.*', 'outstanding_net' => $net]);
    }

    /**
     * ⭐ হেডারে বাছা শাখার গ্রাহক — তালিকা আর পিকারের জন্য (৩০ সেপ্টেম্বর ২০২৬)।
     *
     * ⛔ মালিকের প্রশ্ন: *"সব শাখার পার্টি এক জায়গায় কেন দেখায়?"* UNIVER-এর সাত শাখা
     * সাতটা আলাদা ব্যবসা। এক শাখা বাছলে কেবল সেই শাখার; শাখাহীন কেবল "সব শাখা"-য়
     * ([[ViewedBranch::narrow()]])।
     *
     * ⚠️ ইচ্ছা করেই গ্লোবাল স্কোপ নয়: কাগজ এক শাখার, কিন্তু পক্ষ শাখা পেরিয়ে আসে (কাউন্টারের
     * "নগদ গ্রাহক" একজনই)। গ্লোবাল স্কোপ হলে `$invoice->customer` অন্য শাখায় খালি আসত, আর
     * বাকির সীমা বা পোস্টিং পক্ষ খুঁজে পেত না। তাই কেবল দেখানোর জায়গায়, নাম ধরে।
     */
    public function scopeInViewedBranch(Builder $query): Builder
    {
        return ViewedBranch::narrow($query, $query->getModel()->getTable().'.branch_id');
    }

    /**
     * ⭐ একজন গ্রাহক, চাবি ধরে — ব্যবহারকারীর **নাগাল** দেখে, হেডারে বাছা শাখা নয় (মালিক: "নোটিফিকেশনে ক্লিক করলে দেখা যায়
     * না", ২৪ অক্টোবর ২০২৬)।
     *
     * ⓘ নোটিশ বা লিংক একজন গ্রাহকের পাতায় আনে — সেটা তালিকা নয়, তাই [[scopeInViewedBranch()]] নয়: হেডারে MMS রাখা মালিক
     * NTK-র গ্রাহকের নোটিশে ৪০৪ পেতেন। ভাউচারের [[OpensInReach]]-এর একই নিয়ম ([[DataScope::allows()]]): নাগালের বাইরে ৪০৪;
     * কোম্পানি আর ডিলারের দেয়াল মডেলের নিজের স্কোপে, আগের মতোই।
     *
     * @param  (\Closure(Builder): Builder)|null  $shape  বাড়তি ঘর, যেমন `withOutstanding()`
     */
    public static function openInReach(int $id, ?User $user, ?\Closure $shape = null): self
    {
        $query = static::query()->whereKey($id);
        $customer = ($shape === null ? $query : $shape($query))->firstOrFail();
        $branch = $customer->getAttribute('branch_id');

        abort_unless(app(DataScope::class)->allows(
            $user, UserDataScope::BRANCH, $branch === null ? null : (int) $branch,
        ), 404);

        return $customer;
    }

    /**
     * ⭐ তালিকার বকেয়া, হেডারে বাছা শাখায় — **দেখানোর** জন্য আলাদা ঘরে (৩০ সেপ্টেম্বর ২০২৬)।
     *
     * ⛔ `outstanding_net`-এ বসানো হয় না: [[outstanding()]] ওই ঘরটা পড়ে, আর ওটা
     * বাকির সীমার উপকরণ ([[availableLimit()]], বিক্রির পর্দা)। একই মডেলে শাখার
     * অঙ্ক বসলে সীমা এক শাখার বকেয়া দিয়ে মাপা হত — মালিকের "সীমা পরম" ভাঙত।
     * তাই নাম আলাদা: `outstanding_in_view`।
     */
    public function scopeWithOutstandingInView(Builder $query): Builder
    {
        $net = ViewedBranch::narrow(LedgerEntry::query(), 'ledger_entries.branch_id')
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0)')
            ->whereColumn('ledger_entries.party_id', 'customers.id')
            ->where('ledger_entries.party_type', self::drillSourceType());

        return $query->addSelect(['customers.*', 'outstanding_in_view' => $net]);
    }

    /**
     * যাঁদের বকেয়া ধারের সীমা ছাড়িয়ে গেছে।
     *
     * ── শূন্য সীমাও গোনা হয় ─────────────────────────────────────────
     * শূন্য মানে শূন্য — সীমা না থাকা গ্রাহকের যেকোনো বকেয়াই সীমা ছাড়ানো, ঠিক যেমন
     * `wouldExceedCreditLimit()` ধরে (মালিকের চূড়ান্ত কথা, ১ অক্টোবর ২০২৬)।
     *
     * ── কেন SQL-এ, PHP-তে নয় ────────────────────────────────────────
     * সংখ্যাটা ড্যাশবোর্ডে গোনা হয় আর তালিকায় ছাঁকা হয়। দুই জায়গায়
     * দুই রকম করে লিখলে একদিন দুইটা আলাদা উত্তর দিত — "৩ জন ছাড়িয়েছেন"
     * দেখে ক্লিক করে চারজন পাওয়া।
     */
    public function scopeOverCreditLimit(Builder $query): Builder
    {
        $net = LedgerEntry::query()
            ->selectRaw('COALESCE(SUM(debit) - SUM(credit), 0)')
            ->whereColumn('ledger_entries.party_id', 'customers.id')
            ->where('ledger_entries.party_type', self::drillSourceType());

        /*
         * ⛔ শূন্য মানে শূন্য, সবসময় — মালিকের চূড়ান্ত কথা, ১ অক্টোবর ২০২৬ ("THATS FINAL")।
         * ⓘ সীমা না থাকা গ্রাহকের এক পয়সা বকেয়াও সীমা ছাড়ানো; আগে এটা
         * `customer.zero_limit_blocks` সুইচে বাঁধা ছিল, সেটা আর দেয়াল নরম করে না।
         */
        // ⭐ চলতি সীমা — অস্থায়ীসহ ([[effectiveLimitSql()]])
        [$limit, $bindings] = self::effectiveLimitSql();

        return $query->whereRaw('('.$net->toRawSql().') > '.$limit, $bindings);
    }

    /**
     * এই বিলটা করলে ক্রেডিট লিমিট ছাড়াবে কি না।
     *
     * ⛔ শূন্য মানে শূন্য — কোনো সুইচ নেই। বকেয়া আর এই বিলের বাকি মিলে সীমা পেরোলে না।
     */
    public function wouldExceedCreditLimit(string $additional): bool
    {
        /*
         * ⛔ শূন্য (বা খালি) মানে শূন্য, সবসময় — মালিকের চূড়ান্ত কথা, ১ অক্টোবর ২০২৬: সীমা না থাকলে
         * বাকি নয়, হয় টাকা নিন নয় বিল কমান। ⓘ আগে এটা `customer.zero_limit_blocks` সুইচে বাঁধা ছিল,
         * আর সুইচ বন্ধ থাকায় ডেমোতে শূন্য-সীমার গ্রাহকের ৪১,৬৫১ টাকার বাকি বিল দেয়াল পার হয়ে সইয়ের
         * সারিতে গিয়েছিল (S-0009)। সুইচটা আর দেয়াল নরম করে না
         * ([[NoLimitMeansNoCreditForAnyoneTest]])।
         */
        // ⭐ চলতি সীমা — অস্থায়ী সীমা শেষ দিন পর্যন্ত ([[effectiveCreditLimit()]], ১১ অক্টোবর ২০২৬)
        $limit = $this->effectiveCreditLimit();

        return bccomp(bcadd($this->outstanding(), $additional, 4), $limit, 4) > 0;
    }

    // ── Drillable — নিয়ম ১ ────────────────────────────────────────────

    public static function drillSourceType(): string
    {
        return 'customer';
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
        return ['customer.show', ['customer' => $this->id]];
    }
}
