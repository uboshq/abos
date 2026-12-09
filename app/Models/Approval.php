<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Concerns\BelongsToCompany;
use App\Core\Concerns\BustsDashboardFigures;
use App\Core\Concerns\HasPublicId;
use App\Core\Concerns\IsAudited;
use App\Core\Contracts\Drillable;
use App\Core\Engines\Approval\ApprovalEngine;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * একটা অনুমোদনের অনুরোধ। polymorphic — যেকোনো ডকুমেন্টে বসে।
 *
 * @property array<string, mixed>|null $payload  cast 'array'
 *
 * ⓘ তারিখের ঘর: larastan এই মডেলের `casts()` দেখে না, তাই string ধরত; আসল ধরন এখানে — সব `|null` (নতুন, সেভ না হওয়া সারিতে খালি) (PHPStan shrink 14, ৯ ডিসেম্বর ২০২৬)।
 * @property Carbon|null $requested_at
 * @property Carbon|null $due_at
 * @property Carbon|null $reminded_at
 * @property Carbon|null $escalated_at
 * @property Carbon|null $decided_at
 */
class Approval extends Model implements Drillable, \App\Core\Contracts\GuardsFieldsPerRow
{
    use BelongsToCompany;
    use BustsDashboardFigures;
    use HasFactory;
    use HasPublicId;
    use IsAudited;

    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const CANCELLED = 'cancelled';

    /**
     * ⭐ সংশোধনে ফেরত — "না" নয় (মালিকের আদেশ, ১৪ অক্টোবর ২০২৬)। ⓘ কাগজ খসড়া থাকে, লেখক নোটসহ খবর পান, বদলে আবার পাঠালে
     * নতুন অনুরোধ নতুন কাগজে ([[ApprovalEngine::sendBack()]])। ⛔ "না"-র মতো মডিউলকে জানানো হয় না — কাগজটা ফেলে দেওয়ার কিছু নেই।
     */
    public const RETURNED = 'returned';

    /** ⛔ চাবির পেছনের অঙ্ক — `payload`-এর এই ঘরে এনক্রিপ্ট করা, `amount` খালি ([[signedAmount()]], [[ApprovalRules::amountKey()]]) */
    public const SEALED_AMOUNT = 'sealed_amount';

    protected $fillable = [
        'company_id', 'approvable_type', 'approvable_id', 'module', 'action',
        'amount', 'status', 'current_level', 'assigned_to', 'payload', 'state_hash',
        'requested_reason', 'requested_by', 'requested_by_customer_id', 'requested_at', 'decided_at',
        'due_at', 'reminded_at', 'escalated_at', 'escalated_to',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'current_level' => 'integer',
            'payload' => 'array',
            'requested_at' => 'datetime',
            'due_at' => 'datetime',
            'reminded_at' => 'datetime',
            'escalated_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    /**
     * ⭐ সইটা কি **এই** অঙ্কের উপরই দেওয়া হয়েছিল?
     *
     * ── ⛔ কেন এটা লাগল, ২২ সেপ্টেম্বর ২০২৬ ─────────────────────────
     * [[ApprovalEngine::approve()]] কাগজটায় হাত দেয় না — কেবল অনুরোধটাকে
     * `approved` করে। ⚠️ মানুষটাকে ফিরে এসে আবার "নিশ্চিত" চাপতে হয়, আর
     * **ঐ দুই চাপের মাঝখানে কাগজটা খসড়াই থাকে, সম্পাদনা করা যায়**।
     *
     * ⛔ ফলে এটা সম্ভব ছিল: ৫০ হাজারের অর্ডারে ব্যবস্থাপক সই দিলেন, তারপর
     * অর্ডারটা ৫ লাখ করে পাশ করিয়ে নেওয়া হলো। ⓘ খাতায় ৫০ হাজারই লেখা
     * থাকত — অর্থাৎ প্রমাণটাও ভুল থাকত।
     *
     * ── ⓘ কেন অঙ্ক, `updated_at` নয় ────────────────────────────────
     * `updated_at` ধরলে সইয়ের পর **যেকোনো** ছোঁয়া — একটা বানান সংশোধনও —
     * সই বাতিল করত, আর মানুষ শিখত সই নেওয়াটা অর্থহীন। ⚠️ অঙ্কটাই সেই
     * জিনিস যার উপর সইটা দেওয়া হয়েছিল ([[ApprovalFlow::appliesTo()]]
     * সীমাটা এর সাথেই মেলায়), তাই প্রশ্নটাও ঐটাই।
     *
     * ⛔ এটা অঙ্কের বাইরের বদল ধরে না — গ্রাহক পাল্টে দিলে সই টিকে থাকে।
     * ⓘ কথাটা লিখে রাখা হলো, নাহলে পরে কেউ ধরে নিত এটা সবটা ঢাকে।
     *
     * ── ⚠️ অঙ্ক নামলেও সই বাতিল ─────────────────────────────────────
     * ⓘ নামা অঙ্ক নিরীহ মনে হয়, কিন্তু *"যা সই হয়েছিল তার চেয়ে কম হলে
     * চলবে"* লিখলেই প্রশ্ন আসে **কত কম**, আর ঐ প্রশ্নের সৎ উত্তর নেই।
     * ⭐ বাস্তবে কারো পথ আটকায় না: নিচে নামলে অঙ্কটা সীমার নিচে পড়ে আর
     * `request()` এমনিতেই `null` ফেরায়।
     */
    /**
     * ⭐ সইয়ের অঙ্ক — খোলা ঘরে থাকলে সেটা, নাহলে `payload`-এ এনক্রিপ্ট করা ([[SEALED_AMOUNT]])। a6, ২১ অক্টোবর ২০২৬।
     *
     * ⛔ কেবল ইঞ্জিনের হিসাবের জন্য (সই কোন অঙ্ক ঢাকে, কর্তৃত্বের সীমা) — পর্দায় ছাপার জন্য নয়: যে কাজের অঙ্ক চাবির পেছনে
     * ([[ApprovalRules::amountKey()]]), তার অঙ্ক কেবল মডিউলের সারাংশ দেখায়, চাবি মেনে।
     */
    /**
     * ⛔ অডিটে অনুরোধের অঙ্ক — যে কাজের অঙ্ক চাবির পেছনে ([[ApprovalRules::amountKey()]], বেতনের রান), তার সারিতে সেই চাবি; বাকিরা
     * খোলা (fe-র উত্তর খ, a6, ২১ অক্টোবর ২০২৬; [[GuardsFieldsPerRow]])। ⓘ ঢাকনা পড়ার আগের অডিট-সারিতে নিট খোলা লেখা — পড়ার
     * মুহূর্তে ঢাকা পড়ে। ⓘ কোম্পানির দেয়াল থাকে ([[BelongsToCompany]]); মুছে-যাওয়া বা অন্য কোম্পানির সারি = খোলা নিয়ম নেই।
     */
    public static function fieldPermissionFor(int $id, string $field): ?string
    {
        if ($field !== 'amount') {
            return null;
        }

        $row = static::query()->find($id, ['id', 'module', 'action']);

        return $row === null ? null : app(\App\Core\Engines\Approval\ApprovalRules::class)->amountKey((string) $row->module, (string) $row->action);
    }

    public function signedAmount(): ?string
    {
        if ($this->amount !== null) {
            return (string) $this->amount;
        }

        $sealed = ((array) ($this->payload ?? []))[self::SEALED_AMOUNT] ?? null;

        if (! is_string($sealed)) {
            return null;
        }

        try {
            return bcadd(\Illuminate\Support\Facades\Crypt::decryptString($sealed), '0', 4);
        } catch (\Illuminate\Contracts\Encryption\DecryptException|\ValueError) {
            return null;
        }
    }

    public function covers(?string $amount): bool
    {
        /*
         * ⛔ খালি স্ট্রিংটা "শূন্য" নয়, "জানা নেই"।
         *
         * ⚠️ ডাকার জায়গাগুলো `(string) $voucher->amount` লেখে, আর অঙ্কটা
         * null হলে সেটা `''` হয়ে আসে। ⓘ PHP ৮-এ `bccomp('', …)` সরাসরি
         * `ValueError` ছোঁড়ে — অর্থাৎ পাহারাটা বসানোর ফল হত একটা ভেঙে
         * পড়া পোস্টিং, আটকানো নয়।
         */
        // ⓘ ঢাকা অঙ্কও — খোলা ঘর খালি, অঙ্কটা `payload`-এ এনক্রিপ্ট করা ([[signedAmount()]], a6, ২১ অক্টোবর ২০২৬)
        $signed = $this->signedAmount();

        $signed = ($signed === null || $signed === '') ? null : $signed;
        $amount = ($amount === null || $amount === '') ? null : $amount;

        // ⓘ দুই দিকেই "জানা নেই" — তুলনার কিছু নেই, সইটাই যা ছিল তাই।
        if ($signed === null || $amount === null) {
            return $signed === null && $amount === null;
        }

        return bccomp($signed, $amount, 4) === 0;
    }

    /**
     * ⭐ সইটা যে কাগজে দেওয়া হয়েছিল, কাগজটা এখনো সেটাই?
     *
     * ── ⭐ মালিকের সিদ্ধান্ত, ২৪ সেপ্টেম্বর ২০২৬ ─────────────
     * *"যেকোনো ঘর বদলালেই"* সই বাতিল। ⛔ আগে কেবল টাকার
     * অঙ্ক দেখা হত, তাই অঙ্ক ঠিক রেখে পণ্য বদলে দিলে
     * পুরনো সইটাই চলত।
     *
     * ── ⓘ ছাপ না থাকলে পুরনো নিয়ম ──────────────────────
     * লাইভে আগে থেকে বসে থাকা অনুরোধগুলোর কোনো ছাপ নেই।
     * ⚠️ তখন "বদলেছে" বললে ডিপ্লয়ের দিন প্রতিটা অপেক্ষমাণ
     * কাগজ নতুন করে সই চাইত — একদিনে শত কাগজ।
     */
    public function stillCovers(?string $amount, ?string $hash): bool
    {
        if (! $this->covers($amount)) {
            return false;
        }

        // ⛔ একবার খাটানো সই আবার খাটে না — [[markUsed()]]
        if ($this->isUsed()) {
            return false;
        }

        if ($this->state_hash === null || $hash === null) {
            return true;
        }

        return hash_equals((string) $this->state_hash, $hash);
    }

    /**
     * ⭐ সইটা খাটানো হয়ে গেছে — আবার খাটবে না (হিসাবের নিরীক্ষা, ১৩ অক্টোবর ২০২৬; [[ASignatureIsSpentOnceTest]])।
     *
     * ⛔ যে কাগজ কাজের পরে আগের অবস্থায় ফিরতে পারে, তার পুরনো সই ছাপ মিলিয়ে আবার খাটত: বাকির সীমা ১ থেকে ২ লাখে সই পেয়ে
     * বসল, তারপর ১ লাখে নামানো (নামাতে সই লাগে না), তারপর আবার ২ লাখ — গ্রাহকের সারি আগের মতো, তাই পুরনো সইয়েই পার। বছর বন্ধের
     * সইও তাই: বন্ধ, আবার খোলা (সব ঘর আগের মতো), আবার বন্ধ — অন্য লাভ-ক্ষতি নিয়ে, পুরনো সইয়ে।
     * ⓘ যে কাজ সইটা খাটায় সে এটা ডাকে; সারিটা APPROVED-ই থাকে (সিদ্ধান্তের সত্যি বদলায় না), কেবল `payload`-এ সময়টা বসে।
     */
    public function markUsed(): void
    {
        if ($this->isUsed()) {
            return;
        }

        $this->forceFill(['payload' => [...(array) ($this->payload ?? []), 'used_at' => now()->toDateTimeString()]])->save();
    }

    public function isUsed(): bool
    {
        return isset(((array) ($this->payload ?? []))['used_at']);
    }

    /**
     * ⭐ এখন কার হাতে — ফরওয়ার্ড হয়ে থাকলে।
     *
     * ⚠️ খালি হলে ছকের স্বাভাবিক নিয়ম চলে; ভরা থাকলে **কেবল ইনিই**
     * এই স্তরে সই দিতে পারেন ([[ApprovalEngine::canDecide()]])।
     *
     * @return BelongsTo<User, $this>
     */
    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /**
     * ⭐ মনে করানোর সময়৷ সীমার আগেই।
     *
     * ⓘ ধাপে `warn_hours` বসানো না থাকলে সীমার **অর্ধেক**।
     * ⚠️ আন্দাজ, কিন্তু চুপ থাকার চেয়ে ভালো — আর ধাপে
     * বসিয়ে বদলানো যায়।
     */
    /**
     * ⭐ যে কাগজটার জন্য অনুমোদন চাওয়া হয়েছে।
     *
     * ── ⛔ এই সম্পর্কটা এতদিন **ছিল না**, ২৪ সেপ্টেম্বর ২০২৬ ──
     * ⓘ কলাম দুইটা (`approvable_type`, `approvable_id`) প্রথম দিন
     * থেকেই আছে, আর পর্দাগুলো কাগজটা **হাতে খুঁজত**
     * ([[ApprovalInboxController::documentOf()]])।
     *
     * ⚠️ কিন্তু `$approval->approvable` লেখা স্বাভাবিক, আর Eloquent
     * অজানা অ্যাট্রিবিউটে **ব্যতিক্রম ছোঁড়ে না, `null` দেয়**।
     *
     * ⛔ ফল: দুইটা নতুন কোড নীরবে মরা ছিল — *"সইয়ের পর কাগজ
     * বদলেছে"* সারিটা কখনো আসত না, আর শাখা ধরে বসানো
     * কর্তৃত্বের সীমা কোনোদিন খাটত না। ⓘ দুইটাই মেপে ধরা পড়েছে,
     * পড়ে নয়।
     *
     * @return MorphTo<\Illuminate\Database\Eloquent\Model, $this>
     */
    public function approvable(): MorphTo
    {
        return $this->morphTo();
    }

    public function warnAt(): ?Carbon
    {
        if ($this->due_at === null || $this->requested_at === null) {
            return null;
        }

        $step = $this->currentStep();

        /*
         * ⭐ ঘড়িটা **এই ধাপের**, অনুরোধের দিনের নয় — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ── ⛔ যা ভাঙা ছিল ───────────────────────────────────
         * ⓘ ধাপ এগোলে `due_at` নতুন করে বসে, কিন্তু `requested_at`
         * দিন-কয়েকের পুরনো। ⚠️ তাই অনুরোধের দিন থেকে গুনলে
         * দ্বিতীয় ধাপের মানুষ কাগজটা **হাতে পাওয়ার মুহূর্তেই**
         * সতর্কবার্তা পেতেন।
         *
         * ⛔ আর ক্ষতিটা একটা অর্থহীন বার্তার চেয়ে বড়: বার্তাগুলো এত
         * ঘন হত যে কেউ আর পড়ত না — আর তখন সত্যিকারের দেরির
         * বার্তাটা ওই ভিড়ে হারাত।
         *
         * ── ⓘ ধাপের শুরুটা কোথা থেকে ────────────────────────
         * `due_at - sla_hours` — কারণ [[ApprovalSla::dueFor()]] ঠিক ওভাবেই
         * `due_at` বসায়। ⭐ একটাই নিয়ম, উল্টো দিকে পড়া — তাই
         * দুইটা কখনো আলাদা হতে পারে না।
         */
        $start = $step?->clockHours() !== null
            ? $this->due_at->copy()->subHours((int) $step->clockHours())
            : $this->requested_at;

        if ($step?->warn_hours !== null) {
            return $start->copy()->addHours((int) $step->warn_hours);
        }

        /*
         * ⓘ কিছু না বসালে সময়সীমার **অর্ধেক** — একটা আন্দাজ,
         * কিন্তু চুপ থাকার চেয়ে ভালো, আর ধাপে বসিয়ে বদলানো যায়।
         */
        $minutes = (int) round($start->diffInMinutes($this->due_at) / 2);

        return $start->copy()->addMinutes($minutes);
    }

    /**
     * এই অনুরোধ এখন যে ধাপে দাঁড়িয়ে।
     *
     * ⚠️ নথি-ধরন ধরে ছকটা খোঁজা হয় ([[ApprovalEngine::flowOf]]-এর
     * একই কারণে), নাহলে নথি-নির্দিষ্ট ছকে বসা অনুরোধ ভুল
     * ছকের ধাপ গুনত।
     */
    public function currentStep(): ?ApprovalFlowStep
    {
        /*
         * ⛔ লুকঅাপটা নিজে করা হয় না — ইঞ্জিনকে জিজ্জাসা করা হয়।
         *
         * ── ⚠️ নিজে করতে গিয়ে যা ভাঙা ছিল, ২৪ সেপ্টেম্বর ২০২৬ ─────
         * ⓘ ছক সংরক্ষণের সময় *"সব ধরনে"* লেখা হয় **খালি স্ট্রিং**
         * দিয়ে, আর সেটা ইচ্ছাকৃত ([[ApprovalFlowService]]-এ কারণ লেখা:
         * unique index `null` দুইবার আটকাতে পারে না)।
         *
         * ⛔ কিন্তু এখানে fallback-এ `whereNull('document_type')` খোঁজা হত —
         * অর্থাৎ পর্দা থেকে বসানো **প্রতিটা** ছকে এটা `null` ফেরাত।
         *
         * ⚠️ আর তার উপর যা যা দাঁড়ানো, সব নীরবে মরে যেত:
         * ও `warnAt()` ধাপ পেত না, তাই `warn_hours` কখনো খাটত না
         * ও `abos:approvals-due` গন্তব্য পেত না — প্রতিটা দেরি `no_target`
         * ও গন্তব্যের মানুষ কোনোদিন সই দিতে পারতেন না
         *
         * ⭐ তাই নিয়মটা এক জায়গায়: [[ApprovalEngine::stepsFor()]]।
         */
        return app(ApprovalEngine::class)
            ->stepsFor($this)
            ->firstWhere('level', $this->current_level);
    }

    /**
     * ⛔ অনুরোধকারী ঠিক একজন — কর্মী অথবা পোর্টালের গ্রাহক, দুইটাই নয়, কোনোটাই-না নয় (৩ অক্টোবর ২০২৬)।
     * ⓘ টেবিলে CHECK বসানো যায়নি (FK-র কলাম, MySQL 3823) — তাই পাহারা এখানে, প্রতিটা লেখার আগে।
     */
    protected static function booted(): void
    {
        static::saving(function (self $approval): void {
            if (($approval->requested_by === null) === ($approval->requested_by_customer_id === null)) {
                throw new \LogicException('An approval needs exactly one requester: a staff member or a portal customer.');
            }
        });
    }

    /** @return HasMany<ApprovalDecision, $this> */
    public function decisions(): HasMany
    {
        return $this->hasMany(ApprovalDecision::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * ⭐ যিনি সই চাইলেন — কর্মী হলে তাঁর নাম, পোর্টালের গ্রাহক হলে গ্রাহকের নাম (৩ অক্টোবর ২০২৬)।
     * ⓘ গ্রাহকের নাম কোর জানে না — পক্ষের তালিকা থেকে ([[PartyRegistry::labelsOf()]]), যেমন খতিয়ানের সারিতে।
     */
    public function requesterName(): string
    {
        if ($this->requested_by !== null) {
            return (string) ($this->requester?->displayName() ?? '—');
        }

        $id = (int) $this->requested_by_customer_id;

        return $id > 0
            ? (app(\App\Core\Services\PartyRegistry::class)->labelsOf([['customer', $id]])['customer:'.$id] ?? '—')
            : '—';
    }

    /** কর্মীর সাথে কর্মীর তুলনা — পোর্টালের গ্রাহকের অনুরোধ কোনো কর্মীর "নিজের" নয় */
    public function isRequestedByStaff(User $user): bool
    {
        return $this->requested_by !== null && (int) $this->requested_by === (int) $user->getKey();
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', self::PENDING);
    }

    public function isPending(): bool
    {
        return $this->status === self::PENDING;
    }

    // ── Drillable — নিয়ম ১: প্রতিটা সংখ্যা তার উৎসে যায় ──────────────

    /**
     * ── কেন অনুরোধটাই গন্তব্য, নিচের কাগজটা নয় ──────────────────────
     * প্রলুব্ধ করে ভাবতে যে "১২টা অপেক্ষমাণ" থেকে ক্লিক করলে ক্রয়াদেশটাই
     * খোলা উচিত। কিন্তু পাঠকের প্রশ্নটা তখন **অনুমোদন নিয়ে** — কে আটকে
     * আছে, কোন স্তরে, কে কী মন্তব্য করেছেন। ওই উত্তরগুলো আছে অনুরোধের
     * পর্দায়, আর সেখান থেকে কাগজটাতেও যাওয়া যায়। উল্টোটা নয়।
     */
    public static function drillSourceType(): string
    {
        return 'approval';
    }

    /**
     * অনুরোধের নিজের কোনো নম্বর নেই — কাগজেরটা আছে।
     *
     * তাই মডিউল ও কাজের নাম, আর সাথে আইডি: রিপোর্টে দুইটা সারি একই
     * রকম দেখালে কোনটা কোনটা বলার আর কোনো উপায় থাকত না।
     */
    public function drillDocumentNo(): string
    {
        return $this->module.'.'.$this->action.'#'.$this->getKey();
    }

    public function drillLabel(): string
    {
        return trim((string) $this->requested_reason) !== ''
            ? (string) $this->requested_reason
            : $this->drillDocumentNo();
    }

    public function drillRoute(): array
    {
        return ['approval.inbox.show', ['approval' => $this->id]];
    }
}
