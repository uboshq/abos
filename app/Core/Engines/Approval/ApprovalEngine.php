<?php

declare(strict_types=1);

namespace App\Core\Engines\Approval;

use App\Core\Events\ApprovalDecided;
use App\Core\Events\ApprovalWithdrawn;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\NotificationService;
use App\Core\Services\PermissionSyncer;
use App\Core\Services\SettingsService;
use App\Core\Support\Actor;
use App\Core\Support\CompanyContext;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Core\Support\PlainNumber;
use App\Models\Approval;
use App\Models\ApprovalDecision;
use App\Models\ApprovalDelegation;
use App\Models\ApprovalFlow;
use App\Models\ApprovalFlowStep;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Spatie\Permission\Models\Role;
use Throwable;

/**
 * অনুমোদন — প্ল্যান সেকশন ২.২, তৃতীয় engine।
 *
 * Phase 1-এই বানানো হচ্ছে, Phase 10-এ নয়। কারণ সিকিউরিটি চেকলিস্ট বলছে
 * edit/delete/reprint/discount-এ অনুমোদন লাগবে — মানে Sales ও Purchase
 * লেখার সময়েই hook দরকার। পরে বসাতে গেলে প্রতিটা কন্ট্রোলার আবার ছুঁতে হত।
 *
 * ইঞ্জিনটা কোনো ডকুমেন্টের কথা জানে না। যে মডিউল অনুমোদন চায় সে শুধু
 * ডকুমেন্টটা আর কাজটার নাম দেয়; কয় স্তর, কে অনুমোদন করবে, সীমা কত —
 * সবই কোম্পানির নিজের সাজানো ছক থেকে আসে।
 */
final class ApprovalEngine
{
    /** ⓘ সই দেওয়ার দরজার চাবি — ওয়েবের ইনবক্স আর ফোনের সই-পথ ([[secondHandFlow()]]) */
    public const DECIDE_KEY = 'approval.decide';

    /**
     * কোম্পানির সব সক্রিয় ছক — এই অনুরোধে একবার তোলা।
     *
     * @var array<string, ApprovalFlow>|null
     */
    private ?array $flowCache = null;

    /**
     * ⛔ ছক বদলের পালা — অ্যাপের ডিফল্ট ক্যাশে, তাই **প্রতিটা প্রক্রিয়া** একই পালা দেখে (ওয়েব, কিউ-কর্মী, কমান্ড; লাইভে file,
     * পরীক্ষায় array)। ছক, ধাপ বা শর্ত বসলে/বদলালে/মুছলে নতুন পালা লেখা হয় ([[flowsChanged()]]); প্রতিটা প্রশ্নে একটা ক্যাশ-পড়া,
     * আর জমানো ছক অন্য পালার হলে আবার তোলা হয়। ⓘ আগে জমানোটা প্রথম প্রশ্নেই আটকে যেত: পরে বসানো ছক ইঞ্জিন দেখতই না, আর
     * কাগজ সই ছাড়াই চলে যেত — গ্রাহক তৈরি এখন দিনের সই চালু কি না জিজ্ঞেস করে (গ্যাপ ২৬), তাই ছক বসানোর আগেই জমানোটা ভরে
     * থাকে (২১ অক্টোবর ২০২৬)। ⓘ পালাটা এলোমেলো লেখা, গোনা নয় — database স্টোরে না-থাকা চাবি বাড়ানো যায় না, আর সমান-না-সমান
     * দেখাই যথেষ্ট (ক্যাশ মুছলেও "অন্য পালা", তাই আবার তোলা)।
     */
    public const FLOWS_VERSION_KEY = 'approval:flows:version';

    private ?string $flowCacheVersion = null;

    /** ⓘ জমানো ছক কোন কোম্পানির — সিডার আর কমান্ড প্রক্রিয়ার মাঝে কোম্পানি বদলায়, অন্যের ছক চলবে না */
    private ?int $flowCacheCompany = null;

    /**
     * ইনার রোলের আইডিগুলো — কোম্পানি আর ব্যবহারকারী ধরে, একবার।
     * ⛔ রোল কোম্পানির (spatie teams) — কেবল মানুষ ধরে মনে রাখলে এক অনুরোধে দুই কোম্পানির কাগজে প্রথমটার রোল উত্তর দিত
     *   (নিরাপত্তা নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬; [[ASignersRolesAreAskedInThePapersOwnCompanyTest]])।
     *
     * @var array<string, list<int>>
     */
    private array $roleCache = [];

    /** নিজে সই করার সীমা — সেটিংস একবারই জিজ্ঞেস করা হয়। */
    private ?string $selfLimit = null;

    /**
     * ঘড়ির হিসাব — একবারই বানানো।
     *
     * ⓘ কনস্ট্রাক্টরে নেওয়া হয়নি: ইঞ্জিনটা
     * [[AppServiceProvider]]-এ scoped বাঁধা, আর সেই বাঁধাটাতে হাত দেওয়া
     * মানে একটা অসম্পর্কিত ফাইল ছোঁয়া।
     */
    private ?ApprovalSla $sla = null;

    private function sla(): ApprovalSla
    {
        return $this->sla ??= new ApprovalSla;
    }

    /**
     * অনুমোদন লাগবে কি না — লাগলে অনুরোধ তৈরি করে ফেরত দেয়, নাহলে null।
     *
     * null ফেরা মানে "এগিয়ে যাও", তাই কলিং কোড সরল থাকে:
     *   if ($engine->request(...) === null) { /* সরাসরি করে ফেলো *​/ }
     */
    public function request(
        Model $document,
        string $module,
        string $action,
        ?string $amount = null,
        ?array $payload = null,
        ?string $reason = null,
        ?int $userId = null,

        /*
         * ⭐ কাগজটা অনুরোধের দিন যেমন ছিল — তার ছাপ।
         *
         * ⓘ `null` দিলে আচরণ পুরনো মতো — কেবল অঙ্ক দেখা হয়।
         * ⚠️ যে সেবাগুলো সরাসরি `request()` ডাকে তাদের কিছু বদলাতে
         * হয় না, আর এটাই উদ্দেশ্য।
         */
        ?string $stateHash = null,

        /*
         * ⭐ শর্ত মাপার ঘরগুলো — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ── ⛔ কেন এটা `payload` থেকে আলাদা ───────────────────
         * ⓘ আগে `payload` দুইটা কাজ করত: শর্ত মাপা, আর জমা
         * থাকা। ⚠️ গোটা কাগজ দিয়ে মাপতে গেলে তখন গোটা কাগজ
         * জমা হত — প্রতিটা সারি মোটা, আর **বেতনের অঙ্ক** একটা
         * দ্বিতীয় টেবিলে জমা হত।
         *
         * ⓘ `null` দিলে `payload`-ই মাপা হয় — পুরনো সব ডাকা জায়গা
         * অবিকল আগের মতো চলে।
         */
        ?array $matchOn = null,

        /*
         * ⭐ পোর্টালের গ্রাহক নিজের নামে সই চাইলে — ৩ অক্টোবর ২০২৬। ⓘ না দিলে কর্তা থেকে: কর্মী হলে
         * `requested_by`, পোর্টালের গ্রাহক হলে এটা ([[Actor::portalCustomerId()]])। ঠিক একজনই বসে।
         */
        ?int $customerId = null,
    ): ?Approval {
        $flow = $this->flowFor($module, $action, class_basename($document));

        /*
         * ⭐ টাকার অঙ্ক ছাড়াও শর্ত — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ `$payload` কলামটা আগে থেকেই ছিল, আর কেউ কোনোদিন
         * ওটা পড়েনি — এই রিপোর চেনা আকৃতি। ⚠️ এখন মডিউল
         * কাগজের ঘরগুলো ওখানে পাঠায়, আর শর্ত ঐগুলোর উপর মাপা হয়।
         *
         * ⛔ শর্তের তালিকা খালি হলে আচরণ **অবিকল আগের মতো** —
         * পুরনো প্রবাহগুলো কেবল অঙ্কটাই চেনে।
         */
        /*
         * ⛔ দুই হাতের কাজে (বেতনের রান, কাঠামো, ব্যাংকের ঠিকানা) কোম্পানির ছকের সীমা বা শর্ত নিয়মটা নামাতে পারে না — fe, ২১ অক্টোবর
         * ২০২৬ (a6; [[twoHands()]])। ⓘ ছক না ধরলেও (১ টাকার রান, সীমার নিচে) সেই ছকই খাটে, পুরো — ধাপ আর সইকারী কোম্পানির, কেবল
         * "সই লাগবে না" উত্তরটা নয়। ছক না থাকলে [[flows()]]-এর যন্ত্রের "দ্বিতীয় সই"।
         */
        if ($flow === null || (! $flow->catches($amount, $matchOn ?? $payload ?? []) && ! $this->twoHands($module, $action))) {
            return null;
        }

        // ⓘ জমানো ধাপ গোনা, কোয়েরি নয় — [[flows()]] ধাপসহ তোলে, আর "দ্বিতীয় সই" ছকের ধাপ ডাটাবেসে নেই
        if ($flow->steps->isEmpty()) {
            throw new RuntimeException(
                "Approval flow for {$module}.{$action} has no steps. "
                .'A flow with nobody in it would leave every document waiting forever.'
            );
        }

        /*
         * ⛔ খোঁজা আর বানানো — কাগজের সারিতে তালা দিয়ে, এক লেনদেনে (৩০ সেপ্টেম্বর ২০২৬)।
         *
         * আগে দুটোই তালা ছাড়া, আর অনুমোদনের টেবিলে এর জন্য কোনো unique নেই: ফোন আর
         * ওয়েব, বা দুইবার চাপ — দুইজনেই "অপেক্ষমাণ নেই" দেখে দুইটা অনুরোধ বানাত।
         * ⓘ তালাটা কাগজে, অনুমোদনে নয় — যে সারি এখনো নেই তাতে তালা দেওয়া যায় না।
         */
        $userId ??= $customerId === null ? Actor::userId() : null;
        $customerId ??= $userId === null ? Actor::portalCustomerId() : null;

        return DB::transaction(function () use ($document, $flow, $module, $action, $amount, $payload, $reason, $userId, $customerId, $stateHash) {
            $document->newQueryWithoutScopes()->whereKey($document->getKey())->lockForUpdate()->first();

            $existing = Approval::query()
                ->where('approvable_type', $document::class)
                ->where('approvable_id', $document->getKey())
                ->where('action', $action)
                ->pending()
                ->first();

            // একই কাজের জন্য দুইটা অনুরোধ থাকলে অনুমোদনকারী দুইবার একই জিনিস
            // দেখে, আর একটা অনুমোদন করে অন্যটা ঝুলে থাকে।
            if ($existing !== null) {
                return $existing;
            }

            /*
             * ⭐ প্রথম ধাপের ঘড়ি — ২৪ সেপ্টেম্বর ২০২৬।
             *
             * ⓘ ধাপে সময়সীমা না বসানো থাকলে `null` — অর্থাৎ
             * পুরনো প্রবাহগুলো **অবিকল আগের মতো** চলে।
             */
            $first = $flow->steps->firstWhere('level', 1);
            [$shownAmount, $payload] = $this->sealed($module, $action, $amount, $payload);

            $made = Approval::create([
                'company_id' => CompanyContext::id(),
                'approvable_type' => $document::class,
                'approvable_id' => $document->getKey(),
                'module' => $module,
                'action' => $action,
                'amount' => $shownAmount,
                'status' => Approval::PENDING,
                'current_level' => 1,
                'payload' => $payload,
                'requested_reason' => $reason,
                'requested_by' => $userId,
                'requested_by_customer_id' => $customerId,
                'requested_at' => now(),
                'due_at' => $this->sla()->dueFor($first),
                'state_hash' => $stateHash,
            ]);

            // ⭐ সইকারীর ফোনে খবর — অনুরোধ জন্মানোর মুহূর্তেই (নমুনা v2 অমিল ৯৪, মালিক ১৭ ডিসেম্বর ২০২৬)
            $this->tellSigners($made);

            return $made;
        });
    }

    /**
     * এই কাজে অনুমোদন লাগবে কি না — কোনো অনুরোধ না বানিয়ে।
     *
     * ── ⭐ কেন লাগল, ১৯ সেপ্টেম্বর ২০২৬ ─────────────────────────────
     * [[request()]] প্রশ্নটার উত্তর দেয় **কাগজ হাতে থাকলে**, আর সাথে
     * অনুরোধটাও লিখে ফেলে। ⚠️ কিন্তু কাউন্টারকে কাগজ বানানোর **আগেই**
     * জানতে হয়: সই লাগলে চালান আর বিল খসড়া থাকবে, মাল বের হবে না;
     * না লাগলে আজকের মতো সব এক চাপে শেষ।
     *
     * ⓘ নিয়মটা [[request()]]-এর হুবহু — একই ছক, একই সীমা। ⛔ আলাদা
     * করে লিখলে একদিন দুইটা দুই কথা বলত: কাউন্টার ভাবত সই লাগবে না,
     * আর পোস্টের সময় ইঞ্জিন আটকাত।
     *
     * @param  string  $documentType  কাগজের ক্লাসের ছোট নাম (`class_basename`)
     */
    /**
     * @param  array<string, mixed>  $fields  কাগজের ঘরগুলো — শর্ত মাপার জন্য
     */
    public function requires(string $module, string $action, ?string $amount, string $documentType, array $fields = []): bool
    {
        $flow = $this->flowFor($module, $action, $documentType);

        // ⓘ [[request()]]-এর হুবহু নিয়ম — দুই হাতের কাজে সীমা-শর্ত নিয়মটা নামায় না
        return $flow !== null && ($flow->catches($amount, $fields) || $this->twoHands($module, $action));
    }

    /**
     * ⭐ কাগজ বানানোর আগেই — প্রথম সই কে দেবেন আর মোট কয় ধাপ ("সই দেবেন: ম্যানেজার (ধাপ ১/১)"; টাকা দেওয়ার মিল-তালিকা #৪,
     * ২২ অক্টোবর ২০২৬)।
     *
     * ⓘ একই ছক আর একই শর্ত [[requires()]]-এর — সই না লাগলে `null`, তাই পর্দা আর পোস্ট কখনো আলাদা কথা বলে না। নাম: ধাপের নাম
     * থাকলে সেটা, নাহলে রোলের বা মানুষের নাম (ছকের পর্দার মতোই); ধাপ গোনা স্তর ধরে ([[standingOf()]]-এর নিয়মে, N-of-M এক ধাপ)।
     *
     * @param  array<string, mixed>  $fields
     * @return array{who: string, levels: int}|null
     */
    public function firstSigner(string $module, string $action, ?string $amount, string $documentType, array $fields = []): ?array
    {
        $flow = $this->flowFor($module, $action, $documentType);

        if ($flow === null || ! $flow->catches($amount, $fields)) {
            return null;
        }

        // ⓘ এই অঙ্কে যে ধাপগুলো সই দেয় — "ধাপ ১/N"-এর N পরে ইনবক্সের সাথে মেলে ([[ApprovalFlow::stepsAt()]])
        $steps = $flow->stepsAt($amount);

        if ($steps->isEmpty()) {
            return null;
        }

        $first = $steps->where('level', $steps->first()->level);
        $who = $first->map(function (ApprovalFlowStep $step): string {
            if (($step->step_name ?? '') !== '') {
                return (string) $step->step_name;
            }

            return (string) ($step->approver_type === ApprovalFlowStep::BY_USER
                ? User::query()->whereKey($step->approver_id)->value('name')
                : Role::query()->whereKey($step->approver_id)->value('name'));
        })->filter()->unique()->implode(' / ');

        return [
            'who' => $who,
            'levels' => $steps->pluck('level')->unique()->count(),
        ];
    }

    /**
     * এক স্তরের অনুমোদন। সব স্তর শেষ হলে অনুরোধটাই approved হয়।
     */
    public function approve(Approval $approval, User $user, ?string $remarks = null): Approval
    {
        return DB::transaction(function () use ($approval, $user, $remarks) {
            // ⛔ তালা দিয়ে নতুন করে পড়া, তারপরই যাচাই — [[lockPending()]]
            $approval = $this->lockPending($approval);
            $this->assertCanDecide($approval, $user);

            ApprovalDecision::create([
                'approval_id' => $approval->id,
                'level' => $approval->current_level,
                'user_id' => $user->id,

                /*
                 * ⭐ কার হয়ে — ২৪ সেপ্টেম্বর ২০২৬।
                 *
                 * ⓘ `user_id` যিনি সত্যি চাপ দিলেন, আর এটা যাঁর হয়ে।
                 * ⛔ একজনের নাম রাখলে পরে *"এটা কে দিয়েছিল"*
                 * প্রশ্নের উত্তর অর্ধেক হত, আর নিরীক্ষায় অর্ধেক
                 * উত্তর কোনো উত্তরই নয়।
                 */
                'on_behalf_of' => $this->delegatorAt($approval, $user),

                'decision' => 'approved',
                'remarks' => $remarks,
                'decided_at' => now(),
            ]);

            // ⚠️ অনুরোধের নিজের নথি-ধরন ধরে, `null` ধরে নয় — নাহলে
            // নথি-নির্দিষ্ট ছকে বসা অনুরোধ ভুল ছকের স্তর গুনত, আর
            // পরের স্তরটাই খুঁজে পেত না ([[flowOf]])।
            // ⭐ কেবল এই অঙ্কে যে ধাপগুলো সই দেয় — "৳৫ লাখের নিচে, তাই মালিকের সই লাগবে না" (দফা ১৭; [[stepsFor()]])
            $steps = $this->stepsFor($approval);

            // একই স্তরে দুইজন থাকলে এবং সবার সম্মতি লাগলে — বাকিরা না দিলে
            // স্তরটা এখনো শেষ হয়নি।
            /*
             * ⭐ এই ধাপে কয়জনের সই লাগবে — ২৪ সেপ্টেম্বর ২০২৬।
             *
             * ⛔ আগে দুইটাই চরম ছিল: `requires_all` মানে সবাই,
             * নাহলে একজন। ⚠️ *"তিনজনের মধ্যে যেকোনো দুইজন"* বলা
             * যেত না, অথচ কমিটি বাস্তবে ওভাবেই চলে।
             *
             * ⓘ `requires_all` চালু থাকলে সে-ই জেতে — পুরনো প্রবাহের
             * আচরণ এক চুলও বদলায় না।
             */
            $atLevel = $steps->where('level', $approval->current_level);

            $needed = self::signaturesNeededAt($atLevel);

            if ($needed > 1) {
                // ⓘ মানুষ গোনা, সারি নয় — ভারপ্রাপ্তের সই যাঁর হয়ে, তাঁর নামে
                $given = $approval->decisions()
                    ->where('level', $approval->current_level)
                    ->where('decision', 'approved')
                    ->get(['user_id', 'on_behalf_of'])
                    ->map(fn (ApprovalDecision $d) => (int) ($d->on_behalf_of ?? $d->user_id))
                    ->unique()
                    ->count();

                if ($given < $needed) {
                    return $approval->fresh();
                }
            }

            $nextLevel = $steps->where('level', '>', $approval->current_level)->min('level');

            if ($nextLevel !== null) {
                /*
                 * ⭐ পরের ধাপের ঘড়ি নতুন করে শুরু — ২৪ সেপ্টেম্বর ২০২৬।
                 *
                 * ⛔ না বসালে তিন ধাপের একটা কাগজে **প্রথম ধাপের
                 * ঘড়িই** শেষ পর্যন্ত চলত, আর দ্বিতীয় ধাপের মানুষ
                 * জন্মের মুহূর্তেই দেরি করে ফেলতেন।
                 *
                 * ⓘ মনে করানো আর উপরে পাঠানোর ছাপও মুছে যায় —
                 * নতুন মানুষ, নতুন হিসাব।
                 */
                $approval->update([
                    'current_level' => $nextLevel,
                    'due_at' => $this->sla()->dueFor($steps->firstWhere('level', $nextLevel)),
                    'reminded_at' => null,
                    'escalated_at' => null,
                    'escalated_to' => null,
                ]);

                // ⭐ পরের ধাপের সইকারীর ফোনে খবর — আগের ধাপ শেষ হওয়ার মুহূর্তেই
                $this->tellSigners($approval->fresh());

                return $approval->fresh();
            }

            $approval->update([
                'status' => Approval::APPROVED,
                'decided_at' => now(),
            ]);

            $this->tell($approval, 'approved');

            /*
             * ⭐ শেষ সই — এবার কাগজের মালিক-মডিউলকে জানানো (মালিকের সিদ্ধান্ত ১,
             * ২৭ সেপ্টেম্বর ২০২৬: *"সব সহ শেষ হলে নিজে থেকেই পোস্ট হবে"*)।
             *
             * ⓘ লেনদেন পাকা হওয়ার **পরে**: সইটা আগে টিকে যায়, আর শ্রোতার
             * কোনো বাধা (ধরুন বাকির দেয়াল) সেটা ফেরাতে পারে না
             * ([[ApprovalDecided]])।
             */
            $decided = $approval->fresh();
            DB::afterCommit(fn () => event(ApprovalDecided::from($decided)));

            return $approval->fresh();
        });
    }

    /**
     * ⭐ সইটা অন্যের হাতে দেওয়া — ২২ সেপ্টেম্বর ২০২৬।
     *
     * ── ⓘ কেন এটা তৃতীয় একটা সিদ্ধান্ত, নতুন ধাপ নয় ──────────────────
     * ছকে লেখা *"দুই ধাপ"*, আর ফরওয়ার্ড করলে যদি বাড়তি একটা ধাপ বসত,
     * তবে সইয়ের সংখ্যা বেড়ে যেত আর ছকটা নিজের কথা রাখত না। ⚠️ যে ছক
     * নিজের কথা রাখে না, সেটা কেউ বিশ্বাস করে না।
     *
     * ⭐ তাই **ধাপটাই হাত বদলায়** — `current_level` নড়ে না, কেবল
     * `assigned_to` বসে।
     *
     * ── ⛔ কার কাছে পাঠানো যায় — মালিকের সিদ্ধান্ত ───────────────────
     * কেবল তাঁদের কাছে **যাঁদের নাম কোনো না কোনো সচল ছকে আছে**
     * ([[signers()]])। ⓘ মালিকের কথা: যে কারো কাছে পাঠানো গেলে ছকটা আর
     * *"কে সই দিতে পারেন"* প্রশ্নের উত্তর থাকত না — যে কেউ যে কাউকে
     * দিয়ে সই করিয়ে নিতে পারতেন।
     *
     * ⚠️ কড়া থেকে ঢিলা করা সহজ, উল্টোটা কঠিন — তাই শুরুটা কড়া।
     *
     * ── ⓘ কারণ লেখা বাধ্যতামূলক ─────────────────────────────────────
     * কাগজটা কারো হাতে এসে পড়লে তাঁর প্রথম প্রশ্ন *"আমাকে কেন?"*। ⛔
     * উত্তর না থাকলে তিনি আবার কাউকে পাঠান, আর কাগজটা ঘুরতে থাকে।
     */
    public function forward(Approval $approval, User $by, User $to, string $remarks): Approval
    {
        $this->assertPending($approval);
        $this->assertCanDecide($approval, $by);

        if ($to->id === $by->id) {
            throw new RuntimeException('An approval cannot be forwarded to the person forwarding it.');
        }

        if (! array_key_exists((int) $to->id, $this->signers())) {
            throw new RuntimeException(
                "User {$to->id} is not named in any active approval flow of this company."
            );
        }

        return DB::transaction(function () use ($approval, $by, $to, $remarks) {
            ApprovalDecision::create([
                'approval_id' => $approval->id,
                'level' => $approval->current_level,
                'user_id' => $by->id,
                'forwarded_to' => $to->id,
                'decision' => ApprovalDecision::FORWARDED,
                'remarks' => $remarks,
                'decided_at' => now(),
            ]);

            $approval->update(['assigned_to' => $to->id]);

            return $approval->fresh();
        });
    }

    /**
     * ⭐ এই কোম্পানির যাঁরা কোনো না কোনো সচল ছকে সইকারী।
     *
     * ⚠️ রোল ধরে বসানো ছকে **ঐ রোলের সবাই** সই দিতে পারেন, তাই তাঁরাও
     * এই তালিকায় আসেন।
     *
     * ⓘ তালিকাটা দুইটা কাজে লাগে — ফরওয়ার্ডের বাছাই, আর ইনবক্সে অন্য
     * কারো সারি দেখা। ⛔ দুই জায়গায় দুইবার লিখলে একদিন একটা বদলাত আর
     * অন্যটা পুরনো নিয়মেই চলত, আর পার্থক্যটা **নীরব** হত।
     *
     * @return array<int, string> আইডি => নাম
     */
    public function signers(): array
    {
        $steps = ApprovalFlowStep::query()
            ->whereIn('approval_flow_id', ApprovalFlow::query()->where('is_active', true)->select('id'))
            ->get(['approver_type', 'approver_id']);

        $byName = [];
        $byRole = [];

        foreach ($steps as $step) {
            $step->approver_type === ApprovalFlowStep::BY_USER
                ? $byName[] = (int) $step->approver_id
                : $byRole[] = (int) $step->approver_id;
        }

        if ($byName === [] && $byRole === []) {
            return [];
        }

        return User::query()
            ->whereHas('companies', fn ($q) => $q->where('companies.id', CompanyContext::id()))
            ->where(function ($q) use ($byName, $byRole): void {
                $q->whereIn('id', $byName === [] ? [0] : $byName);

                if ($byRole !== []) {
                    $q->orWhereHas('roles', fn ($r) => $r->whereIn('roles.id', $byRole));
                }
            })
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * প্রত্যাখ্যান — এক স্তরের একটা "না"-ই যথেষ্ট।
     *
     * বাকি স্তরে পাঠানো হয় না, কারণ নিচের স্তর না চাইলে উপরের স্তরের
     * মতামত নেওয়ার কোনো অর্থ নেই — আর সেটা চাইলে অনুরোধ নতুন করে করতে হবে।
     */
    /**
     * @param  string|null  $reasonCode  বাতিলের কারণ ([[ApprovalDecision::REASONS]])
     */
    public function reject(Approval $approval, User $user, string $remarks, ?string $reasonCode = null): Approval
    {

        /*
         * ⛔ অচেনা কারণ বসানো যায় না।
         *
         * ⓘ নয়তো রিপোর্টে দশ রকম বানান জমত, আর *"কেন বাতিল
         * হয়* প্রশ্নের উত্তর আবার হারিয়ে যেত।
         */
        if ($reasonCode !== null && ! in_array($reasonCode, ApprovalDecision::REASONS, true)) {
            $reasonCode = 'other';
        }

        return DB::transaction(function () use ($approval, $user, $remarks, $reasonCode) {
            // ⛔ তালা দিয়ে নতুন করে পড়া, তারপরই যাচাই — [[lockPending()]]
            $approval = $this->lockPending($approval);
            $this->assertCanDecide($approval, $user);

            ApprovalDecision::create([
                'approval_id' => $approval->id,
                'level' => $approval->current_level,
                'user_id' => $user->id,

                /*
                 * ⭐ কার হয়ে — ২৪ সেপ্টেম্বর ২০২৬।
                 *
                 * ⓘ `user_id` যিনি সত্যি চাপ দিলেন, আর এটা যাঁর হয়ে।
                 * ⛔ একজনের নাম রাখলে পরে *"এটা কে দিয়েছিল"*
                 * প্রশ্নের উত্তর অর্ধেক হত, আর নিরীক্ষায় অর্ধেক
                 * উত্তর কোনো উত্তরই নয়।
                 */
                'on_behalf_of' => $this->delegatorAt($approval, $user),

                'decision' => 'rejected',
                'reason_code' => $reasonCode,
                'remarks' => $remarks,
                'decided_at' => now(),
            ]);

            $approval->update([
                'status' => Approval::REJECTED,
                'decided_at' => now(),
            ]);

            $this->tell($approval, 'rejected', $remarks);

            /*
             * ⭐ "না"-ও শেষ সিদ্ধান্ত — কাগজের মালিক-মডিউলকে জানানো, ২ অক্টোবর ২০২৬
             * ([[AProfitWasSharedWithNobodyToSignTest]])। ⓘ আগে কেবল শেষ "হ্যাঁ"-তে জানানো হত, তাই "না" পাওয়া
             * কাগজ যে মডিউল নিজে ধরে রাখে (মুনাফা ঘোষণার খসড়া) সেটা চিরকাল অপেক্ষায় ঝুলত আর সীমা আটকে রাখত।
             * ⚠️ পুরনো শ্রোতারা (বিক্রির শেষ সই, চালান) কেবল `approved` শোনে — তাদের কিছু বদলায় না।
             */
            $decided = $approval->fresh();
            DB::afterCommit(fn () => event(ApprovalDecided::from($decided)));

            return $approval->fresh();
        });
    }

    /**
     * অনুরোধকারীকে ফলটা জানানো।
     *
     * ── কেন এটা ইঞ্জিনের ভেতরে, কন্ট্রোলারে নয় ──────────────────────
     * সিদ্ধান্ত কেবল Approval Centre-এর পর্দা থেকে আসে না — ভবিষ্যতে
     * API থেকে, ইমপোর্ট থেকে, বা কোনো নির্ধারিত কাজ থেকেও আসতে পারে।
     * খবরটা কন্ট্রোলারে বসালে ওই পথগুলোতে নীরব থাকত, আর "কখনো কখনো
     * খবর আসে" ব্যবস্থাটা খবর না আসার চেয়েও খারাপ: মানুষ তখন ঘণ্টার
     * উপর ভরসা করেন, অথচ ভরসাটা সবসময় খাটে না।
     *
     * ── প্রত্যাখ্যানের কারণটা খবরের সাথেই যায় ────────────────────────
     * "আপনার দাবি বাতিল" শুনে মানুষ ফোন করেন কারণ জানতে। কারণটা সাথে
     * থাকলে ফোনটা লাগে না — আর অনুমোদনের ব্যবস্থা ফোনে চললে ওটা আর
     * ব্যবস্থা থাকে না।
     */
    private function tell(Approval $approval, string $outcome, ?string $remarks = null): void
    {
        $requester = $approval->requested_by;

        if ($requester === null) {
            return;
        }

        app(NotificationService::class)->send(
            $requester,
            'approval.'.$outcome,
            __('core.notify.approval_'.$outcome, [
                /*
                 * কাগজের নম্বর `approvals`-এ নেই, তাই মডিউল ও কাজের নাম।
                 *
                 * অনুবাদ করা নামই যায় ("বিক্রয় · ছাড়"), কাঁচা কী নয় —
                 * ব্যবহারকারী `sales.discount` দেখে কিছু বোঝেন না।
                 */
                'document' => $this->noticeLabel($approval),
            ]),
            $remarks,
            /*
             * ⛔ এই অনুরোধের নিজের পাতা, তালিকা নয় (২৪ অক্টোবর ২০২৬): তালিকা খোলে কেবল `approval.decide`/`approval.report`
             * থাকলে, তাই সাধারণ লেখক নিজের কাগজের ফল খুলতে গিয়ে ৪০৩ পেতেন। পাতাটা অনুরোধকারীকে নিজের বলে খোলে।
             */
            Route::has('approval.inbox.show') ? route('approval.inbox.show', $approval->id) : null,
            // ⭐ একই সিদ্ধান্তের খবর একবারই; আর কোন কাগজের — তার শাখা খবরে বসে (বিজ্ঞপ্তি ব্যবস্থাপনা, ধাপ ১)
            key: 'approval:'.$approval->id.':'.$outcome,
            about: $approval->approvable instanceof Model ? $approval->approvable : null,
            // ⭐ নিয়মের শর্ত আর টেমপ্লেটের মান — টাকা, কাগজ, পক্ষ, স্তর, ফল
            data: $this->noticeData($approval, $outcome),
        );
    }

    /**
     * ⭐ কাগজ বদলে যাওয়ায় অপেক্ষার অনুরোধটা আর এই কাগজের নয় — তুলে নেওয়া (হিসাবের নিরীক্ষা, ১৩ অক্টোবর ২০২৬)।
     *
     * ⓘ সইকারী যা দেখে সই দেবেন সেটাই যেন কাগজের এখনকার রূপ: কাউন্টারে রাখা বিল আবার খুলে কার্ট বদলালে পুরনো অনুরোধে সই দিলে
     * সেই সই পুরনো কার্টের — ছাপ মিলত না আর বিল আবার আটকাত। ⓘ সারিটা মোছা হয় না, "বাতিল" হয়ে থাকে (`payload.stale`);
     * ডাকার জায়গা তারপর নতুন অনুরোধ লেখে।
     */
    public function withdrawStale(Approval $approval): void
    {
        DB::transaction(function () use ($approval): void {
            $locked = Approval::query()->whereKey($approval->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->status !== Approval::PENDING) {
                return;
            }

            $locked->update([
                'status' => Approval::CANCELLED,
                'decided_at' => now(),
                'payload' => [...(array) ($locked->payload ?? []), 'stale' => true],
            ]);
        });
    }

    /**
     * ⭐ "সংশোধনে ফেরত" দেওয়া যায় কি না — অপেক্ষার অনুরোধ, আর কাগজটা এখনো খসড়া (মালিকের আদেশ, ১৪ অক্টোবর ২০২৬)।
     *
     * ⓘ যে কাগজ নিজের অবস্থায় অপেক্ষা করে (আদেশ "অনুমোদনের অপেক্ষায়", বাতিলের কাগজ "অপেক্ষায়") তাকে ফেরত দিলে সে আটকে থাকত —
     * সেখানে "না"-ই পথ। ⓘ কাগজ নিজেও "না" বলতে পারে (`canBeSentBack()`): অন্য কাগজের সইয়ে বাঁধা ভাউচার লেখক বদলাতেই পারেন না।
     */
    public function canSendBack(Approval $approval): bool
    {
        if (! $approval->isPending()) {
            return false;
        }

        return self::sendBackAllowed($approval, $approval->approvable()->withoutGlobalScopes()->first());
    }

    /**
     * ⭐ গোটা পাতার "সংশোধনে ফেরত" — অনুরোধ → হ্যাঁ/না, কাগজগুলো ধরন ধরে এক ডাকে (a6, ২০ অক্টোবর ২০২৬; fe-র অনুমতি)।
     *
     * ⛔ ফোনের সই-বাক্স সারি ধরে [[canSendBack()]] ডাকত — প্রতিটা সারিতে কাগজটা আলাদা করে পড়া, পঁচিশ সারিতে পঁচিশ কোয়েরি।
     * ⓘ নিয়ম একটাই ([[sendBackAllowed()]]) — একা আর পাতা ধরে দুই পথ একই কথা বলে, আলাদা হতে পারে না। কাগজ তোলা হয়
     * [[canSendBack()]]-এর একই ভাবে: সব গ্লোবাল স্কোপ ছাড়া (অনুরোধটা নিজেই কোম্পানির দেয়ালে), প্রাথমিক চাবি ধরে।
     * ⓘ অপেক্ষায় না থাকা অনুরোধের কাগজ তোলাই হয় না — একার পথেও না।
     *
     * @param  iterable<Approval>  $approvals
     * @return array<int, bool> অনুরোধের id → ফেরত দেওয়া যায় কি না
     */
    public function canSendBackMany(iterable $approvals): array
    {
        $approvals = collect($approvals);
        $papers = [];

        foreach ($approvals->filter(fn (Approval $a) => $a->isPending())->groupBy('approvable_type') as $type => $group) {
            $class = Relation::getMorphedModel((string) $type) ?? (string) $type;

            if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
                continue;
            }

            $papers[(string) $type] = $class::query()->withoutGlobalScopes()
                ->whereKey($group->pluck('approvable_id')->map(fn ($id) => (int) $id)->unique()->values()->all())
                ->get()
                ->keyBy(fn (Model $m) => (int) $m->getKey());
        }

        $out = [];

        foreach ($approvals as $approval) {
            $out[(int) $approval->id] = self::sendBackAllowed(
                $approval,
                $approval->isPending() ? ($papers[(string) $approval->approvable_type] ?? collect())->get((int) $approval->approvable_id) : null,
            );
        }

        return $out;
    }

    /**
     * ⭐ ফেরত দেওয়ার নিয়ম — একটাই জায়গায় ([[canSendBack()]] আর [[canSendBackMany()]] দুজনেই এটা ডাকে)।
     *
     * ⓘ "না" চার কারণে: অনুরোধ অপেক্ষায় নেই; কাগজটা নেই; কাগজ খসড়া নয়; কাগজ নিজে "না" বলে (`canBeSentBack()`)।
     */
    private static function sendBackAllowed(Approval $approval, ?Model $paper): bool
    {
        if (! $approval->isPending()) {
            return false;
        }

        if (! $paper instanceof Model || (string) $paper->getAttribute('status') !== DocumentStatus::DRAFT) {
            return false;
        }

        return ! method_exists($paper, 'canBeSentBack') || $paper->canBeSentBack($approval);
    }

    /**
     * ⭐ সংশোধনে ফেরত — নোট বাধ্যতামূলক; অনুরোধ "ফেরত-সংশোধন" অবস্থায়, কাগজ খসড়া, লেখক নোটসহ খবর পান (মালিকের আদেশ, ১৪ অক্টোবর ২০২৬;
     * [[ASignerSendsBackOrCorrectsOnlyTheTextTest]])।
     *
     * ⓘ "না" ([[reject()]]) একটা সিদ্ধান্ত, এটা একটা প্রশ্ন: কাগজটা ঠিক করে আনুন। ⛔ তাই মডিউলকে "না" জানানো হয় না
     * (`ApprovalDecided` নয়) — অর্থের কাগজের "না" ভাউচার ফেলে দেয়, এখানে কিছু ফেলার নেই। লেখক বদলে আবার পাঠালে
     * [[DocumentApproval::stopping()]] নতুন অনুরোধ বসায়, আর নতুনটা এটার কথা বলে।
     */
    public function sendBack(Approval $approval, User $user, string $note): Approval
    {
        if (trim($note) === '') {
            throw ValidationException::withMessages(['remarks' => __('approval::validation.send_back_needs_a_note')]);
        }

        if (! $this->canSendBack($approval)) {
            throw ValidationException::withMessages(['remarks' => __('approval::validation.cannot_send_back')]);
        }

        return DB::transaction(function () use ($approval, $user, $note) {
            $approval = $this->lockPending($approval);
            $this->assertCanDecide($approval, $user);

            ApprovalDecision::create([
                'approval_id' => $approval->id,
                'level' => $approval->current_level,
                'user_id' => $user->id,
                'on_behalf_of' => $this->delegatorAt($approval, $user),
                'decision' => ApprovalDecision::RETURNED,
                'reason_code' => 'document',
                'remarks' => $note,
                'decided_at' => now(),
            ]);

            $approval->update(['status' => Approval::RETURNED, 'decided_at' => now()]);

            $this->tell($approval, 'returned', $note);

            return $approval->fresh();
        });
    }

    /**
     * ⭐ সইকারী নিজে কাগজ বদলালেন, আর অনুরোধটা থাকল — সইয়ের ছাপ আর অঙ্ক বদলানো কাগজের (মালিকের আদেশ, ১৪ অক্টোবর ২০২৬)।
     *
     * ⓘ কেবল দুই পথে ডাকা হয়: মালিক বদলে সই দেবেন, বা অন্য সইকারী কেবল বিবরণ ঠিক করলেন ([[VoucherWriter::update()]]); বাকি
     * সব বদলে পুরনো অনুরোধ তুলে নতুন করে চাওয়া হয় ([[withdrawStale()]])। লেখক খবর পান কে কী বদলালেন।
     */
    public function adoptSignerEdit(Approval $approval, User $by, string $hash, ?string $amount, string $what): void
    {
        DB::transaction(function () use ($approval, $by, $hash, $amount): void {
            $locked = Approval::query()->whereKey($approval->getKey())->lockForUpdate()->first();

            if ($locked === null || $locked->status !== Approval::PENDING) {
                return;
            }

            // ⓘ চাবির পেছনের অঙ্ক এখানেও খোলা বসে না ([[sealed()]])
            [$shownAmount, $payload] = $this->sealed((string) $locked->module, (string) $locked->action, $amount, [
                ...(array) ($locked->payload ?? []), 'edited_by_signer' => (int) $by->id, 'edited_at' => now()->toDateTimeString(),
            ]);

            $locked->update([
                'state_hash' => $hash,
                'amount' => $shownAmount,
                'payload' => $payload,
            ]);
        });

        $maker = $approval->requested_by;

        if ($maker === null || (int) $maker === (int) $by->id) {
            return;
        }

        app(NotificationService::class)->send(
            $maker,
            'approval.edited_by_signer',
            __('core.notify.approval_edited_by_signer', ['document' => $this->noticeLabel($approval), 'name' => $by->name]),
            $what,
            Route::has('approval.inbox.show') ? route('approval.inbox.show', $approval->id) : null,
            key: 'approval:'.$approval->id.':edited:'.now()->timestamp,
            about: $approval->approvable instanceof Model ? $approval->approvable : null,
        );
    }

    /**
     * ⛔ চাবির পেছনের কাজের অঙ্ক — খোলা ঘর খালি, অঙ্কটা `payload`-এ এনক্রিপ্ট করা (a6, ২১ অক্টোবর ২০২৬; [[ApprovalRules::amountKey()]])।
     *
     * ⓘ এক নিয়ম, লেখার মুহূর্তে: যে দরজাই `approvals.amount` পড়ুক (পর্দা, ফোন, খবর, রিপোর্ট, খোঁজা, অডিটের সারি), সেখানে খালি।
     * শর্ত মাপা (`catches`) এর আগেই হয়ে গেছে আসল অঙ্কে, তাই সীমার ছক আগের মতোই ধরে।
     *
     * @param  array<string, mixed>|null  $payload
     * @return array{0: ?string, 1: array<string, mixed>|null}
     */
    private function sealed(string $module, string $action, ?string $amount, ?array $payload): array
    {
        if ($amount === null || $amount === '' || app(ApprovalRules::class)->amountKey($module, $action) === null) {
            return [$amount, $payload];
        }

        return [null, [...($payload ?? []), Approval::SEALED_AMOUNT => Crypt::encryptString((string) $amount)]];
    }

    /** অনুরোধকারী নিজে প্রত্যাহার করলে। */
    public function cancel(Approval $approval, User $user): Approval
    {
        $this->assertPending($approval);

        if ($approval->requested_by !== $user->id) {
            throw new RuntimeException('Only the person who asked for an approval can withdraw it.');
        }

        /*
         * ⛔ তালা দিয়ে আবার পড়া — approve/reject-এর মতোই (৩০ সেপ্টেম্বর ২০২৬)।
         * আগে হাতে-থাকা কপিতে "অপেক্ষমাণ" দেখে শর্ত ছাড়াই লিখত: এইমাত্র সই হওয়া
         * অনুমোদনকে প্রত্যাহার "বাতিল" করে দিত, অথচ সইয়ের পরের কাজ হয়ে গেছে।
         */
        return DB::transaction(function () use ($approval) {
            $locked = $this->lockPending($approval);

            $locked->update(['status' => Approval::CANCELLED, 'decided_at' => now()]);

            // ⭐ কাগজের মডিউলকে জানানো — পাকা হওয়ার পরে ([[ApprovalWithdrawn]]; a6, ২১ অক্টোবর ২০২৬)
            $withdrawn = $locked->fresh();
            DB::afterCommit(fn () => event(ApprovalWithdrawn::from($withdrawn)));

            return $withdrawn;
        });
    }

    /**
     * এই ডকুমেন্টের এই কাজের সবশেষ অনুরোধ — থাকলে।
     *
     * ── কেন এটা দরকার ───────────────────────────────────────────────
     * request() কেবল *অপেক্ষমাণ* অনুরোধ দেখে পুনরাবৃত্তি ঠেকায়। তাই
     * অনুমোদন হয়ে যাওয়ার পর আবার ডাকলে সে একটা নতুন অনুরোধ বানাত —
     * আর ডকুমেন্টটা চিরকাল আটকে থাকত: অনুমোদন পেলেই আবার নতুন
     * অনুমোদন লাগত।
     *
     * তাই যে সেবা পাহারা বসায় সে আগে এটা দেখে নেয়: সিদ্ধান্ত হয়ে
     * থাকলে সেই সিদ্ধান্তটাই মানা হয়, নতুন অনুরোধ নয়।
     */
    /**
     * বিজ্ঞপ্তিতে কাগজটাকে কী বলে ডাকা হবে।
     *
     * অনুবাদ থাকলে সেটাই, নাহলে কাঁচা নামটাই — অনুপস্থিত অনুবাদের
     * জায়গায় `core.module.sales` লেখা দেখানোর চেয়ে `sales` ভালো।
     */
    /**
     * ⭐ বিজ্ঞপ্তির কাগজ — ধরন, নম্বর, আর কার কাগজ (মালিক, ৮ অক্টোবর ২০২৬: *"notification e point name ase na"*)।
     *
     * ⓘ কোর কোনো পক্ষের নাম জানে না; কাগজ নিজে বলে `noticeParty()` দিয়ে (বিক্রির কাগজে "নাম · পয়েন্ট",
     * [[NamesItsCustomerInNotices]])। যে কাগজ বলে না, তার জন্য আগের মতো ধরন আর নম্বর। মনে করানো আর উপরে পাঠানোর
     * বিজ্ঞপ্তিও এটাই ডাকে ([[ApprovalsDue]]) — আগে সেখানে কাঁচা ইংরেজি চাবি যেত ("sales · delivery_order")।
     */
    /**
     * ⭐ বিজ্ঞপ্তির নিয়ম আর টেমপ্লেটের মান (বিজ্ঞপ্তি ব্যবস্থাপনা, ধাপ ৩-এর অনুসরণ) — টাকা, কাগজের নম্বর, পক্ষ, স্তর, অবস্থা।
     * ⓘ টাকা লেখা হিসেবে (`Money::format`), float কখনো নয়; নিয়মের শর্ত এটাই তুলনা করে। গোপন কিছু নয়।
     *
     * @return array<string, string>
     */
    public function noticeData(Approval $approval, ?string $status = null): array
    {
        $document = $approval->approvable;
        $party = $document !== null && method_exists($document, 'noticeParty') ? $document->noticeParty() : null;

        return array_filter([
            'amount' => $approval->amount === null ? '' : Money::format((string) $approval->amount, 2),
            'paper_no' => (string) ($document?->getAttribute('document_no') ?? ''),
            'party' => (string) ($party ?? ''),
            'level' => (string) $approval->current_level,
            'status' => (string) ($status ?? $approval->status),
        ], fn ($v) => $v !== '');
    }

    public function noticeLabel(Approval $approval): string
    {
        $document = $approval->approvable;
        $party = $document !== null && method_exists($document, 'noticeParty') ? $document->noticeParty() : null;

        return implode(' · ', array_filter([
            $this->documentLabel($approval),
            $document?->getAttribute('document_no'),
            $party,
        ], fn ($part) => $part !== null && trim((string) $part) !== ''));
    }

    private function documentLabel(Approval $approval): string
    {
        /*
         * ⭐ মডিউল নিজে যা ঘোষণা করে, সেই নামে — মডিউলের নাম আর তার `approvals`-এর কাজের লেবেল ([[ModuleDefinition]])।
         * ⛔ আগে `core.module.*` আর `core.approval.action.*` খোঁজা হত, যা কখনো লেখাই হয়নি — বিজ্ঞপ্তিতে কাঁচা ইংরেজি যেত
         * ("sales · delivery_order"), অথচ মালিক কেবল বাংলা পড়েন (৮ অক্টোবর ২০২৬)। মডিউল না চিনলে আগের মতো।
         */
        $definition = app(ModuleRegistry::class)->get((string) $approval->module);
        if ($definition !== null) {
            $key = $definition->approvals[(string) $approval->action] ?? null;
            $action = $key === null ? null : __($key);

            return $action === null || $action === $key
                ? app(ApprovalLabel::class)->of((string) $approval->module, (string) $approval->action)
                : trim($definition->label().' · '.$action);
        }

        // ⭐ দফা ৪ — অচেনা মডিউলেও কোড নয়, নাম ([[ApprovalLabel]])
        return app(ApprovalLabel::class)->of((string) $approval->module, (string) $approval->action);
    }

    public function latestFor(Model $document, string $action): ?Approval
    {
        return Approval::query()
            ->where('approvable_type', $document::class)
            ->where('approvable_id', $document->getKey())
            ->where('action', $action)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * এই ব্যবহারকারীর অপেক্ষমাণ তালিকা — Approval Centre-এর queue।
     *
     * ── কেন ছাঁকনিটা SQL-এ, PHP-তে নয় ───────────────────────────────
     * আগে কোম্পানির **সব** অপেক্ষমাণ অনুরোধ মেমরিতে তুলে তারপর একটা
     * একটা করে `canDecide()` জিজ্ঞেস করা হত, আর প্রতিটা সারিতে দুইটা
     * করে কোয়েরি যেত — একটা "ইনি কি এই স্তরে সই দিতে পারেন" (রোল
     * দেখতে), আরেকটা "ইনি কি আগেই দিয়েছেন"। অর্থাৎ খরচটা সারির
     * সংখ্যার সাথে বাড়ত।
     *
     * আজ অপেক্ষমাণ অনুরোধ হাতেগোনা, তাই কেউ টের পায় না। **কিন্তু এই
     * তালিকাটা তিন জায়গা থেকে ডাকা হয়** — Inbox, হোম পর্দার উইজেট,
     * আর স্ট্যাটাস বার — আর মডিউলগুলো একে একে অনুমোদন চাইতে শুরু করলে
     * সারির সংখ্যাটাই বাড়বে। তখন "জোড়া দেওয়ার পর সব ধীর হয়ে গেল" বলে
     * ভুল জায়গায় কারণ খোঁজা হত।
     *
     * ── এখন খরচটা সারির সংখ্যা থেকে স্বাধীন ─────────────────────────
     * ছক, ধাপ আর রোল — তিনটাই একবার তোলা হয়, তা থেকে বেরোয় "ইনি কোন
     * কাজের কোন স্তরে সই দিতে পারেন", আর বাকিটা একটাই কোয়েরি।
     * ইনডেক্সটাও তৈরি ছিল: `approval_queue` (company, status, module)।
     *
     * ⚠️ নিয়মগুলো `canDecide()`-এর সাথে **অবিকল** এক থাকতে হবে — দুইটা
     * আলাদা হয়ে গেলে ইনবক্স এমন সারি দেখাত যেটা খুলে সিদ্ধান্ত দেওয়া
     * যায় না, বা উল্টোটা (আর উল্টোটা নীরব)। সেটা টেস্টে বাঁধা:
     * [[TheInboxAgreesWithTheDecisionTest]]। দুইটাই ছক বাছে একই
     * [[flowFor]] দিয়ে, নথির ধরনসহ।
     *
     * @return Collection<int, Approval>
     */
    public function pendingFor(User $user): Collection
    {
        return $this->pendingQueryFor($user)->get();
    }

    /**
     * একই তালিকা, কিন্তু **কোয়েরি হিসেবে** — চালানোর আগে।
     *
     * ── কেন এটা লাগল (১২ সেপ্টেম্বর ২০২৬) ───────────────────────────
     * উপরের মন্তব্যে লেখা আছে তালিকাটা তিন জায়গা থেকে ডাকা হয় — ইনবক্স,
     * হোমের উইজেট, আর স্ট্যাটাস বার। ⚠️ পাতা-ভাগের নিরীক্ষায় ধরা পড়ল
     * **তিনজনের দুইজনের কেবল একটা সংখ্যা দরকার**, অথচ তিনজনই পুরো
     * তালিকাটা মেমরিতে তুলছিল:
     *
     *     [[StatusNotices]]      pendingFor($user)->count()
     *     [[ApprovalWidgets]]    count(pendingFor($user))
     *
     * অর্থাৎ একটা সংখ্যা দেখানোর জন্য প্রতিটা সারি তোলা হত, সাথে প্রতিটা
     * অনুরোধকারীর রেকর্ডও (`with('requester')`)। আর ওই দুইটা জায়গা
     * ইনবক্স নয় — **প্রায় প্রতিটা পাতায়** চলে। জটে পড়া একটা কোম্পানিতে
     * এটাই সবচেয়ে দামি কোয়েরি হয়ে উঠত, আর কোনো পর্দায় তার কোনো চিহ্ন
     * থাকত না।
     *
     * কোয়েরিটা ফেরত দিলে যিনি গুনতে চান তিনি `->count()` করেন (গোনাটা
     * ডাটাবেজেই হয়), আর যিনি দেখাতে চান তিনি নিজের সীমা বসিয়ে নেন।
     *
     * ⛔ `pendingFor()` অক্ষত — সে এখন এটাকেই ডাকে, তাই দুইটা আলাদা
     * হওয়ার উপায় নেই। নিয়ম দুই জায়গায় লিখলে একদিন ইনবক্স আর উইজেট
     * দুই সংখ্যা দেখাত।
     *
     * @return Builder<Approval>
     */
    public function pendingQueryFor(User $user): Builder
    {
        $tuples = $this->decidableTuples($user);

        /*
         * কোনো ছকেই ইনি নেই — কিছুই মেলে না।
         *
         * আগে এখানে একটা খালি Collection ফেরত যেত, আর কোনো কোয়েরিই
         * পাঠানো হত না। এখন কোয়েরি ফেরত দিতে হয় বলে সেটা সম্ভব নয়,
         * তাই এমন একটা শর্ত যা কখনো সত্যি হয় না — ডাটাবেজ ওটা দেখেই
         * থেমে যায়, আর ডাকা পক্ষকে আলাদা করে "খালি" সামলাতে হয় না।
         */
        $escalated = $this->escalatedTuples($user);
        $standIn = $this->standInTuples($user);

        $query = Approval::query()
            ->pending()
            // অনুরোধকারীর নাম প্রতিটা সারিতে দেখানো হয়, তাই সাথেই আসে
            ->with('requester')
            ->where(function (Builder $outer) use ($tuples, $escalated, $standIn, $user): void {
                /*
                 * ⭐ আমার হাতে দেওয়া — ছকে আমি থাকি বা না থাকি।
                 *
                 * ⛔ আগে এখানে ছকে-নেই মানুষের জন্য `1 = 0` ফেরত যেত, আর
                 * কোনো কোয়েরিই পাঠানো হত না। ⚠️ ফরওয়ার্ড আসার পর সেটা
                 * ভুল হয়ে গেল: যাঁর কাছে পাঠানো হলো তিনি ছকে না-ও থাকতে
                 * পারেন — **না থাকাটাই তো পাঠানোর কারণ**।
                 */
                $outer->where('assigned_to', $user->id);

                /*
                 * ⭐ সময় পার হয়ে উপরে এসেছে — ২৪ সেপ্টেম্বর ২০২৬।
                 *
                 * ── ⛔ এই শাখাটা না থাকলে দুইটা অংশ দুই কথা বলত ──────
                 * ⓘ [[canDecide()]] গন্তব্যের মানুষকে *"হ্যাঁ"* বলে, আর
                 * এই কোয়েরি কাগজটা তাঁর তালিকায় আনত না।
                 *
                 * ⚠️ ফল নীরব: কাগজটা সত্যিই ইনার সইয়ের অপেক্ষায়, অথচ
                 * তালিকাতেই আসে না — আর **চিরকাল ঝুলে থাকে**।
                 *
                 * ⓘ ঠিক এই পার্থক্যটার জন্যই [[TheInboxAgreesWithTheDecisionTest]]।
                 */
                // ⭐ গন্তব্যহীন ধাপের দেরির কাগজ — ব্যবস্থাপক বা সুপার অ্যাডমিনের তালিকায় ([[fallbackEscalatedIds()]])
                $fallback = $this->fallbackEscalatedIds($user);

                if ($fallback !== []) {
                    $outer->orWhere(fn (Builder $up) => $up->whereIn('id', $fallback)->whereNull('assigned_to'));
                }

                if ($escalated !== []) {
                    $outer->orWhere(function (Builder $up) use ($escalated): void {
                        $up->whereNotNull('escalated_at')
                            /*
                             * ⚠️ কাগজটা কারো হাতে দেওয়া থাকলে নয় — তখন
                             * কেবল ঐ একজনের, আর সেটা উপরের শাখায়।
                             */
                            ->whereNull('assigned_to')
                            ->where(function (Builder $any) use ($escalated): void {
                                foreach ($escalated as [$module, $action, $type, $levels]) {
                                    $any->orWhere(function (Builder $one) use ($module, $action, $type, $levels): void {
                                        $one->where('module', $module)
                                            ->where('action', $action)
                                            ->where('approvable_type', $type)
                                            ->whereIn('current_level', $levels);
                                    });
                                }
                            });
                    });
                }

                /*
                 * ⭐ দায়িত্ব হস্তান্তরে পাওয়া কাগজ — [[canDecide()]] এঁকে হ্যাঁ বলে ([[delegatorAt()]]), তালিকাও তাই আনে (অনুমোদন পর্দা
                 * ভাগ ২, দফা ২, ২৭ অক্টোবর ২০২৬)। ⛔ আগে ভারপ্রাপ্ত মানুষটা কাগজের পাতা খুললে অনুমোদন দিতে পারতেন, অথচ ইনবক্সে
                 * কাগজটা আসতই না। ⓘ যাঁর হয়ে, তিনি এই স্তরে আগেই সিদ্ধান্ত দিলে নয় — [[notYetSignedAtLevel()]]-এর একই নিয়ম।
                 */
                foreach ($standIn as [$module, $action, $type, $levels, $from]) {
                    $twoHanded = $this->twoHands((string) $module, (string) $action);

                    $outer->orWhere(fn (Builder $one) => $one
                        // ⓘ দুই হাতের কাজে যাঁর হয়ে, তাঁর নিজের অনুরোধ নয় — [[canDecide()]]-এর একই নিয়ম
                        ->when($twoHanded, fn (Builder $own) => $own->where(fn (Builder $q) => $q->whereNull('requested_by')->orWhere('requested_by', '!=', $from)))
                        ->whereNull('assigned_to')
                        ->where('module', $module)
                        ->where('action', $action)
                        ->where('approvable_type', $type)
                        ->whereIn('current_level', $levels)
                        ->whereNotExists(fn (QueryBuilder $signed) => $signed->selectRaw('1')
                            ->from('approval_decisions')
                            ->whereColumn('approval_decisions.approval_id', 'approvals.id')
                            ->whereColumn('approval_decisions.level', 'approvals.current_level')
                            ->where('approval_decisions.decision', '!=', ApprovalDecision::FORWARDED)
                            ->where(fn (QueryBuilder $who) => $who->where('approval_decisions.user_id', $from)
                                ->orWhere('approval_decisions.on_behalf_of', $from))));
                }

                if ($tuples === []) {
                    return;
                }

                $outer->orWhere(function (Builder $mine) use ($tuples): void {
                    /*
                     * ⚠️ ফরওয়ার্ড হয়ে গেলে কাগজটা আর ছকের লোকের ইনবক্সে
                     * থাকে না। ⛔ থাকলে দুইজন একই কাগজ দেখতেন, দুইজনই
                     * ভাবতেন অন্যজন দেখছেন, আর কেউ ধরত না।
                     */
                    $mine->whereNull('assigned_to')
                        ->where(function (Builder $any) use ($tuples): void {
                            foreach ($tuples as [$module, $action, $type, $levels]) {
                                $any->orWhere(function (Builder $one) use ($module, $action, $type, $levels): void {
                                    $one->where('module', $module)
                                        ->where('action', $action)
                                        // ⚠️ নথির ধরনটাও শর্তে, কারণ একই কাজে দুইটা
                                        // ছক থাকতে পারে — একটা নির্দিষ্ট নথির, একটা
                                        // সবার — আর দুইটায় অনুমোদনকারী আলাদা।
                                        ->where('approvable_type', $type)
                                        ->whereIn('current_level', $levels);
                                });
                            }
                        });
                });
            })
            // ইনি এই স্তরে আগেই সিদ্ধান্ত দিয়েছেন — আর দেখানোর কিছু নেই
            ->whereNotExists(function (QueryBuilder $already) use ($user): void {
                $already->selectRaw('1')
                    ->from('approval_decisions')
                    ->whereColumn('approval_decisions.approval_id', 'approvals.id')
                    ->whereColumn('approval_decisions.level', 'approvals.current_level')
                    ->where('approval_decisions.user_id', $user->id)
                    /*
                     * ⚠️ ফরওয়ার্ড সিদ্ধান্ত নয়, তাই গোনা হয় না।
                     *
                     * ⛔ গুনলে যিনি কাগজটা পাঠিয়েছিলেন তাঁর ইনবক্স থেকে
                     * ওটা চিরতরে হারিয়ে যেত — ফেরত এলেও।
                     * ⓘ নিয়মটা [[canDecide()]]-এর হুবহু, আর দুইটা এক না
                     * থাকলে ইনবক্স আর বোতাম দুই কথা বলত।
                     */
                    ->where('approval_decisions.decision', '!=', ApprovalDecision::FORWARDED);
            });

        $this->exceptOwnBeyondLimit($query, $user);
        $this->exceptOwnTwoHanded($query, $user);

        // পুরনোটা আগে — যেটা সবচেয়ে বেশিক্ষণ ঝুলে আছে সেটাই কাউকে
        // সবচেয়ে বেশিক্ষণ আটকে রেখেছে
        return $query->orderBy('requested_at');
    }

    /**
     * নিজের অনুরোধ — কেবল সীমার নিচেরগুলো থাকবে।
     *
     * `canDecide()`-এর `withinSelfLimit()` নিয়মটাই, SQL-এ বলা। সীমা
     * শূন্য বা বসানো না থাকলে নিজের একটা অনুরোধও নয় — পুরনো কঠোর
     * নিয়ম, আর সেটাই ডিফল্ট।
     */
    private function exceptOwnBeyondLimit(Builder $query, User $user): void
    {
        if ($this->isSuperAdmin($user)) {
            return;
        }

        $limit = $this->selfLimit();

        /*
         * ⛔ "নিজের অনুরোধ নয়" — পোর্টালের গ্রাহকের অনুরোধে `requested_by` null, আর SQL-এ `null != x` সত্য নয়:
         * আগের শর্তে পোর্টালের গ্রাহকের অনুরোধ কোনো সুপারভাইজারের ইনবক্সেই আসত না (৩ অক্টোবর ২০২৬)।
         */
        $notMine = fn (Builder $q) => $q->whereNull('requested_by')->orWhere('requested_by', '!=', $user->id);

        if (bccomp($limit, '0', 4) <= 0) {
            $query->where($notMine);

            return;
        }

        $query->where(function (Builder $mine) use ($notMine, $limit): void {
            $mine->where($notMine)
                // অঙ্ক জানা না থাকলে সীমার নিচে কি না তাও জানা নেই —
                // সন্দেহে কড়া দিকটাই, তাই `whereNotNull`।
                ->orWhere(function (Builder $small) use ($limit): void {
                    $small->whereNotNull('amount')->where('amount', '<', $limit);
                });
        });
    }

    /**
     * ইনি কোন কাজের কোন ধরনের নথিতে, কোন স্তরে সই দিতে পারেন।
     *
     * ⭐ ছক বাছাই হয় [[flowFor]] দিয়ে — অর্থাৎ `canDecide()` যে নিয়মে
     * বাছে, ঠিক সেই নিয়মে, নথির ধরনসহ। দুইটা আলাদা হলে ইনবক্স আর
     * সিদ্ধান্তের দরজা দুই কথা বলত।
     *
     * @return list<array{0: string, 1: string, 2: string, 3: list<int>}>
     *                                                                    module · action · approvable_type · যেসব স্তর ইনার
     */
    /**
     * ⭐ যে কাগজগুলো দেরি হলে ইনার কাছে আসে।
     *
     * ⓘ [[decidableTuples()]]-এর অবিকল একই ছাঁচ, আর সেটা
     * ইচ্ছাকৃত: নথির ধরনটা ছকে সংক্ষিপ্ত নামে লেখা, আর উল্টো
     * দিকে যাওয়ার কোনো নির্ভরযোগ্য পথ নেই।
     *
     * ⚠️ তাই প্রশ্নটা SQL-এ লেখা হয় না: সারিতে যে ধরনগুলো
     * আছে সেগুলো তোলা হয় (একটা ছোট DISTINCT), আর প্রতিটার ছকটা
     * মেমরিতেই বাছা হয়।
     *
     * @return list<array{0: string, 1: string, 2: string, 3: list<int>}>
     */
    private function escalatedTuples(User $user): array
    {
        $types = Approval::query()->pending()
            ->whereNotNull('escalated_at')
            ->select('module', 'action', 'approvable_type')
            ->distinct()
            ->get();

        if ($types->isEmpty()) {
            return [];   // ⓘ কোনো কাগজই উপরে পাঠানো নয় — আর কাজ নেই
        }

        $roleIds = $this->roleIds($user);
        $sla = app(ApprovalSla::class);
        $tuples = [];

        foreach ($types as $row) {
            $flow = $this->flowFor($row->module, $row->action, class_basename((string) $row->approvable_type));

            $levels = [];

            foreach ($flow->steps ?? [] as $step) {
                $target = $sla->escalationTarget($step);

                if ($target === null) {
                    continue;
                }

                $mine = $target['type'] === ApprovalFlowStep::BY_USER
                    ? $target['id'] === (int) $user->id
                    : in_array($target['id'], $roleIds, true);

                if ($mine) {
                    $levels[] = (int) $step->level;
                }
            }

            if ($levels !== []) {
                $tuples[] = [$row->module, $row->action, $row->approvable_type, array_values(array_unique($levels))];
            }
        }

        return $tuples;
    }

    private function decidableTuples(User $user): array
    {
        /*
         * অপেক্ষমাণ সারিগুলোতে কোন কোন ধরনের নথি আছে — একটা কোয়েরি।
         *
         * ── কেন ধরনগুলো ডাটাবেসকেই জিজ্ঞেস করা হয় ──────────────────
         * কোন ছকটা চলবে তা নির্ভর করে নথির ধরনের উপর, আর ছকে ধরনটা
         * লেখা থাকে সংক্ষিপ্ত নামে (`class_basename`) — `Voucher`,
         * পুরো namespace নয়। উল্টো দিকে যাওয়া যায় না: `Voucher` থেকে
         * পুরো শ্রেণির নাম বের করার কোনো নির্ভরযোগ্য উপায় নেই, কারণ
         * দুই মডিউলে একই নামের শ্রেণি থাকতে পারে।
         *
         * তাই সোজা পথ: সারিতে যা যা ধরন আছে সেগুলোই তোলা হয় (একটা
         * ছোট DISTINCT), আর প্রতিটার জন্য ছকটা মেমরিতেই বাছা হয়।
         * সংখ্যাটা সারির সাথে বাড়ে না — ধরনের সাথে বাড়ে, আর ধরন
         * হাতেগোনা।
         */
        $types = Approval::query()->pending()
            ->select('module', 'action', 'approvable_type')
            ->distinct()
            ->get();

        $tuples = [];

        foreach ($types as $row) {
            $levels = $this->levelsIn(
                $this->flowFor($row->module, $row->action, class_basename((string) $row->approvable_type)),
                $user,
            );

            if ($levels !== []) {
                $tuples[] = [$row->module, $row->action, $row->approvable_type, $levels];
            }
        }

        return $tuples;
    }

    /**
     * ⭐ একটা স্তরে কয়জনের সই লাগবে।
     *
     * ── ⛔ প্রশ্নটা **স্তরের**, একটা সারির নয় ───────────────
     * ⓘ `min_approvals` আর `requires_all` ঘর দুইটা **প্রতিটা
     * সারিতে** আলাদা করে বসে — ফর্মে প্রতি সারিতে একটা ঘর।
     *
     * ⚠️ তাই তিনজনের একটা ধাপে কেউ প্রথম সারিতে ১ আর দ্বিতীয়ে ২
     * লিখলে উত্তরটা **সারির ক্রমের উপর** নির্ভর করত — আর ওই
     * ক্রমটা কোথাও বাঁধা নয়। ⛔ ফল নীরব: একদিন একজনের সইতেই
     * কাগজ এগিয়ে যেত, আর কেউ বুঝত না কেন।
     *
     * ── ⓘ সবচেয়ে **কড়া** উত্তরটা জেতে ─────────────────────
     * একটা সারিতেও `requires_all` চালু থাকলে সবার সই লাগে, আর
     * `min_approvals`-এর সবচেয়ে বড় সংখ্যাটাই খাটে।
     *
     * ⚠️ কারণ সন্দেহে একটা বাড়তি সই চাওয়া কাজ ধীর করে, আর
     * একটা কম সই টাকা নড়িয়ে দেয়।
     *
     * @param  \Illuminate\Support\Collection<int, ApprovalFlowStep>  $atLevel
     */
    /**
     * ⭐ কাগজের ঘরগুলো — শর্ত মাপার জন্য।
     *
     * ── ⛔ কেন নিয়মটা এখানে, দুই যমজে নয় ──────────────────
     * ⓘ [[DocumentApproval]] আর [[VoucherApproval]] একই কাজের দুইটা
     * রূপ। ⚠️ দুই জায়গায় লিখলে একদিন একটা বদলাত আর অন্যটা
     * পুরনো নিয়মে চলত — আর পার্থক্যটা নীরব: ভাউচারে শর্ত
     * খাটত, বাকি কাগজে খাটত না।
     *
     * ── ⓘ কেবল সরল মান ───────────────────────────────
     * সংখ্যা, লেখা, হ্যাঁ/না — যা একটা শর্তের ডান পাশে বসতে পারে।
     * ⛔ অ্যারে বা অবজেক্ট বাদ, আর যন্ত্রের নিজের ঘরও (সময়, হ্যাশ,
     * গোনা) — ওগুলোর উপর শর্ত বসানোর কোনো অর্থ নেই।
     *
     * @return array<string, mixed>
     */
    public static function fieldsOf(Model $document): array
    {
        /*
         * ⓘ শাখা থাকে — "শাখা = ময়মনসিংহ" শর্তটা পরিকল্পনারই উদাহরণ (অনুমোদন পর্দা ভাগ ৩, দফা ১৭)। ⛔ আগে বাদ ছিল, তাই শাখা ধরে
         * শর্ত বসালে নিয়মটা কখনো ধরত না — ঘরটা আসতই না।
         */
        $skip = ['id', 'company_id', 'created_at', 'updated_at', 'deleted_at',
            'created_by', 'updated_by', 'public_id', 'row_hash', 'prev_hash'];

        $out = [];

        foreach ($document->getAttributes() as $key => $value) {
            if (in_array($key, $skip, true) || is_array($value) || is_object($value)) {
                continue;
            }

            $out[$key] = $value;
        }

        return $out;
    }

    public static function signaturesNeededAt($atLevel): int
    {
        if ($atLevel->isEmpty()) {
            return 1;
        }

        if ($atLevel->contains(fn (ApprovalFlowStep $step) => (bool) $step->requires_all)) {
            return $atLevel->count();
        }

        return max(1, (int) $atLevel->max('min_approvals'));
    }

    /**
     * এই মুহূর্তে কে সই দিতে পারেন — নির্দিষ্ট মানুষ, ধাপের মানুষ, বা ধাপের ভূমিকার সবাই।
     * ⓘ মনে করানোর ক্রন ([[ApprovalsDue]]) আর নতুন অনুরোধের খবর ([[tellSigners()]]) একই তালিকা পড়ে।
     *
     * @return list<int>
     */
    public function signersNow(Approval $approval): array
    {
        if ($approval->assigned_to !== null) {
            return [(int) $approval->assigned_to];
        }

        $step = $approval->currentStep();

        if ($step === null) {
            return [];
        }

        if ($step->approver_type === ApprovalFlowStep::BY_USER) {
            return [(int) $step->approver_id];
        }

        return User::query()->whereHas('roles', fn ($q) => $q->whereKey($step->approver_id))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * ⭐ "আপনার অনুমোদন চাই" — সইকারীর ঘণ্টা আর ফোনে (পুশ চ্যানেল [[NotificationService]] বেছে নেয়), ট্যাপ করলে অনুরোধের পাতা।
     *
     * ⓘ লেনদেন পাকা হওয়ার পরে — ফিরে যাওয়া অনুরোধের খবর কেউ পায় না। একই অনুরোধের একই ধাপের খবর একবারই (`key`)।
     * ⓘ অনুরোধকারী নিজে সইকারী হলে নিজের খবর নিজের কাছে যায় না (NotificationService-এর নিয়ম)।
     */
    private function tellSigners(Approval $approval): void
    {
        $id = (int) $approval->id;
        $level = (int) $approval->current_level;

        DB::afterCommit(function () use ($id, $level): void {
            $approval = Approval::query()->find($id);

            if ($approval === null || $approval->status !== Approval::PENDING || (int) $approval->current_level !== $level) {
                return;
            }

            foreach ($this->signersNow($approval) as $userId) {
                app(NotificationService::class)->send(
                    $userId,
                    'approval.waiting',
                    __('core.notify.approval_waiting', ['document' => $this->noticeLabel($approval)]),
                    null,
                    Route::has('approval.inbox.show') ? route('approval.inbox.show', $approval->id) : null,
                    priority: 'high',
                    key: 'approval:'.$approval->id.':waiting:'.$level,
                    about: $approval->approvable instanceof Model ? $approval->approvable : null,
                    data: $this->noticeData($approval),
                );
            }
        });
    }

    public function canDecide(Approval $approval, User $user): bool
    {
        $for = null;   // ⓘ ভারের পথে এলে যাঁর হয়ে — নিচের তিন পাহারায় তিনিও
        /*
         * ছক আছে, ওই স্তরে ধাপ আছে, আর ধাপটা ইনাকে অনুমতি দেয় —
         * তিনটাই একসাথে এখানে। ⚠️ `pendingFor()` ঠিক এই দুইটা মেথডই
         * ব্যবহার করে ([[flowOf]] · [[levelsIn]]), যাতে ইনবক্স আর এই
         * প্রশ্নটা কখনো দুই কথা না বলে।
         */
        /*
         * ⭐ কাগজটা কারো হাতে দেওয়া থাকলে ছকের নিয়ম সাময়িকভাবে সরে যায়।
         *
         * ── ⚠️ কেন সরতেই হয় ────────────────────────────────────────
         * যাঁর কাছে পাঠানো হলো তিনি **এই ছকের এই স্তরে নেই** — থাকলে
         * পাঠানোরই দরকার হত না। ⛔ ছকের শর্তটা রেখে দিলে ফরওয়ার্ড করা
         * কাগজ কেউ খুলতেই পারতেন না, আর জিনিসটা কাজ করত না।
         *
         * ⓘ বদলে নিরাপত্তাটা সরু হয়: ভরা থাকলে **কেবল ঐ একজনই**।
         * ⚠️ অর্থাৎ ফরওয়ার্ড ক্ষমতা ছড়ায় না, সরায় — মূল সইকারীও তখন
         * আর ঐ স্তরে সই দিতে পারেন না, যতক্ষণ না কাগজটা ফেরত আসে।
         */
        if ($approval->assigned_to !== null) {
            if ((int) $approval->assigned_to !== (int) $user->id) {
                return false;
            }
        } else {
            $levels = $this->levelsIn($this->flowOf($approval), $user);

            if (! in_array((int) $approval->current_level, $levels, true)) {
                /*
                 * ⭐ ভারপ্রাপ্ত মানুষ — ২৪ সেপ্টেম্বর ২০২৬।
                 *
                 * ⓘ তিনি নিজে এই স্তরে নেই — থাকলে ভার দেওয়ার
                 * দরকারই হত না। ⚠️ তাই প্রশ্নটা পাল্টায়:
                 * যাঁদের হয়ে তিনি সই দিতে পারেন, তাঁদের কেউ কি
                 * এই স্তরে আছেন?
                 *
                 * ── ⛔ `true` ফেরানো নয়, কেবল দরজা খোলা — ২৯ সেপ্টেম্বর ২০২৬ ──
                 * ⓘ আগে এখানে সরাসরি `true` ফিরত, আর নিচের তিন পাহারা
                 * (নিজের অনুরোধ · কর্তৃত্বের সীমা · এই স্তরে আগেই সই)
                 * ভারপ্রাপ্ত ও উপরে-পাঠানোর গন্তব্যের জন্য কখনো চলত না।
                 * ⚠️ ফল: অনুরোধকারী নিজে ভার নিয়ে নিজের কাগজে সই দিতেন,
                 * আর *"তিনজনের দুইজন"* স্তরে একজনই দুইবার সই দিতেন।
                 * ⭐ এখন দুই পথ কেবল *"ইনি কি এই স্তরে সইকারী"* প্রশ্নের
                 * উত্তর বদলায়; বাকি পাহারা সবার জন্য একই।
                 */
                $for = $this->delegatorAt($approval, $user);
                $standsIn = $for !== null;

                /*
                 * ⭐ কাগজটা উপরে পাঠানো হয়েছে, আর গন্তব্য ইনি।
                 *
                 * ── ⛔ এই জোড়টা না থাকলে গোটা ব্যবস্থাটা সাজসজ্জা ─────
                 * ⓘ `abos:approvals-due` সময় পার হলে `escalated_at` বসায়
                 * আর গন্তব্যের মানুষটাকে খবর পাঠায়।
                 *
                 * ⚠️ কিন্তু তিনি ঐ ধাপে **নেই** — থাকলে উপরে পাঠানোরই
                 * দরকার হত না। ⛔ তাই আগে তিনি খবর পেতেন, পাতাটা খুলতেন,
                 * আর বোতামটা থাকত না — আর কেউ বলত না কেন।
                 *
                 * ── ⓘ কেন `escalated_to` নয়, ধাপের ঘর দুইটা ───────────
                 * `escalated_to` একজনের ঘর, আর গন্তব্য একটা **রোল** হতে
                 * পারে। ⚠️ সেখানে প্রথম জনের নাম বসে শুধু *"কার হাতে
                 * গেল"* জানার জন্য — দখল নেওয়ার জন্য নয়। ⓘ তাই প্রশ্নটা
                 * ধাপকে করা হয়, আর রোলের সবাই সই দিতে পারেন।
                 */
                $standsIn = $standsIn
                    || ($approval->escalated_at !== null && $this->escalatedTo($approval, $user));

                if (! $standsIn) {
                    return false;
                }
            }
        }

        /*
         * ⛔ টাকার কাগজে নিজের হাত কখনো নয় — মালিকের ২৭ সেপ্টেম্বরের সিদ্ধান্ত ২ — টাকার কাগজে নিজের সই নয়, সুপার অ্যাডমিনেরও নয়; চেকলিস্ট ভা-১৪ (৭ নভেম্বর ২০২৬)।
         * ⓘ যিনি চাইলেন বা যিনি কাগজটা বানালেন (`created_by`), কেউই নন: সুপার অ্যাডমিনের ছাড় নেই, নিজের সীমাও (`approval.self_limit`)
         * টাকায় খাটে না। ⓘ টাকার বাইরে নিচের পুরনো নিয়ম অবিকল — সুপার অ্যাডমিন নিজের কাগজে সই দেন, সীমার নিচে নিজে দেওয়া যায়।
         */
        if ($this->ownMoneyHand($approval, $user)) {
            return false;
        }

        /*
         * নিজের অনুরোধ নিজে অনুমোদন — কেবল সীমার নিচে।
         *
         * ── কেন নিয়মটা একেবারে কঠোর নয় ──────────────────────────────
         * "কখনোই নয়" বড় অঙ্কে ঠিক: যে ছাড় চায় সে-ই যদি দেয়, তবে পুরো
         * ব্যবস্থাটাই সাজানো। কিন্তু ছোট অঙ্কে ওটা কাজ থামায় — এক
         * টাকার চায়ের বিল দ্বিতীয় একজনের সইয়ের অপেক্ষায় বসে থাকলে
         * বাস্তবে চা-টা কেউ নিজের পকেট থেকে কিনে ফেলেন, আর খাতা নীরবে
         * দিনের সাথে মেলা বন্ধ করে।
         *
         * তাই সীমা (`approval.self_limit`): এর নিচে নিজে সই করা যায়,
         * এতে বা এর উপরে অন্য কাউকে লাগে।
         *
         * ── ডিফল্ট শূন্য, অর্থাৎ আজকের আচরণ অবিকল ────────────────────
         * মালিক সংখ্যাটা না বসানো পর্যন্ত কিছুই বদলায় না। নিয়ম শিথিল
         * করার সিদ্ধান্তটা তাঁর, কোডের নয়।
         *
         * অঙ্ক না জানা থাকলেও (`amount` খালি) নিজে সই করা যায় না:
         * কত টাকা জানা নেই মানে সীমার নিচে কি না তাও জানা নেই, আর
         * সন্দেহে কড়া দিকটাই নিরাপদ।
         */
        if ((int) $approval->requested_by === (int) $user->id
            && ! $this->withinSelfLimit($approval)
            && ! $this->isSuperAdmin($user)) {
            return false;
        }

        /*
         * ⛔ দুই হাতের কাজে (বেতনের রান, বেতন কাঠামো, ব্যাংকের তথ্য) যিনি চাইলেন তিনি কখনো সই দেন না — কোনো সীমার নিচেও নয়, অনুমোদন
         * বন্ধ কোম্পানিতেও নয় (মালিক, ২১ অক্টোবর ২০২৬; a6; [[twoHands()]])।
         * ⭐ মালিক (সুপার অ্যাডমিন) ছাড়া — মালিক, ২০ নভেম্বর ২০২৬ "ok": লেখক ≠ অনুমোদনকারী কর্মীদের জন্য; মালিকের উপরে কেউ নেই।
         *   তাঁর নিজের রানে নিজের সই স্থায়ী দাগ পায় "নিজে লিখে নিজে অনুমোদিত (মালিক)" আর মাসের রিপোর্টে আসে ([[OwnerSelfApproval]])।
         */
        if ((int) $approval->requested_by === (int) $user->id && $this->twoHands((string) $approval->module, (string) $approval->action)
            && ! $this->isSuperAdmin($user)) {
            return false;
        }

        /*
         * ⭐ কর্তৃত্বের সীমা — ২৪ সেপ্টেম্বর ২০২৬।
         *
         * ⛔ আগে প্রবাহে একটা ধাপে *"বিক্রয় ব্যবস্থাপক"* লেখা
         * থাকলে **যেকোনো** বিক্রয় ব্যবস্থাপক **যেকোনো** অঙ্কে
         * সই দিতে পারতেন — দশ লাখের অর্ডারেও।
         *
         * ⓘ সীমা বসানো না থাকলে [[AuthorityService]] হ্যাঁ বলে,
         * তাই যাঁরা সীমা বসাননি তাঁদের কাছে আচরণ অবিকল আগের মতো।
         */
        if (! app(AuthorityService::class)->allows($user, $approval, $approval->branch_id ?? null)) {
            return false;
        }

        /*
         * ⛔ ভার ক্ষমতা সরায়, বাড়ায় না — যাঁর হয়ে সই, তাঁর নিয়মও খাটে (Approval লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬;
         * [[AStandInSignsAsTheOneTheyStandForTest]])।
         *  · তাঁর সীমা: সীমাহীন ভারপ্রাপ্ত এক লাখের মানুষের হয়ে দশ লাখে সই দিতেন।
         *  · তাঁর নিজের অনুরোধ নয়: অনুরোধকারী নিজেই স্তরের একমাত্র সইকারী হলে, বন্ধুকে ভার দিয়ে নিজের কাগজ পাশ করাতেন।
         */
        if ($for !== null) {
            $from = User::find($for);

            if ($from === null || ! app(AuthorityService::class)->allows($from, $approval, $approval->branch_id ?? null)) {
                return false;
            }

            if ((int) $approval->requested_by === (int) $for && ! $this->withinSelfLimit($approval) && ! $this->isSuperAdmin($from)) {
                return false;
            }

            // ⛔ ভারের পথেও নয় — যাঁর হয়ে সই, তিনি যদি টাকার কাগজের নিজের হাত হন (মালিকের ২৭ সেপ্টেম্বরের সিদ্ধান্ত ২ — টাকার কাগজে নিজের সই নয়, সুপার অ্যাডমিনেরও নয়; চেকলিস্ট ভা-১৪ (৭ নভেম্বর ২০২৬))
            if ($this->ownMoneyHand($approval, $from)) {
                return false;
            }

            /*
             * ⛔ দুই হাতের কাজে অনুরোধকারীর হয়ে ভার নিয়েও নয় — নাহলে বন্ধুকে ভার দিয়ে নিজের রান পাশ ([[twoHands()]])। ⓘ মালিকের ছাড় কেবল তাঁর
             *   নিজের হাতে, যেখানে দাগ বসে ([[OwnerSelfApproval]]); তাঁর হয়ে কর্মী সই দিলে দাগ থাকে না, তাই এখানে মালিকও নন (২৫ নভেম্বর ২০২৬)।
             */
            if ((int) $approval->requested_by === (int) $for && $this->twoHands((string) $approval->module, (string) $approval->action)) {
                return false;
            }
        }

        /*
         * ⓘ ইনি এই স্তরে আগেই সিদ্ধান্ত দিয়েছেন কি না।
         *
         * ⚠️ ফরওয়ার্ড **সিদ্ধান্ত নয়** — "হ্যাঁ"-ও নয়, "না"-ও নয়। ⛔
         * ওটাকেও গুনলে যিনি কাগজটা পাঠিয়েছিলেন, ফেরত এলে তিনি আর সই
         * দিতে পারতেন না, আর কাগজটা চিরকাল আটকে থাকত।
         */
        /*
         * ⛔ একজন মানুষ একটা স্তরে একবারই — নিজে, বা তাঁর হয়ে কেউ (Approval লাইন-ধরে নিরীক্ষা, ১৪ অক্টোবর ২০২৬)। ⓘ আগে কেবল চাপ
         * দেওয়া মানুষের নিজের সারি দেখা হত: A সই দিয়ে C-কে ভার দিলে C-র সইটা দ্বিতীয় মানুষ গোনা হত, আর "দুজনেরই লাগবে" স্তর B ছাড়াই পেরোত।
         */
        $ids = array_values(array_filter([(int) $user->id, $this->delegatorAt($approval, $user)]));

        return ! $approval->decisions()
            ->where('level', $approval->current_level)
            ->where('decision', '!=', ApprovalDecision::FORWARDED)
            ->where(fn ($q) => $q->whereIn('user_id', $ids)->orWhereIn('on_behalf_of', $ids))
            ->exists();
    }

    /**
     * অনুরোধটা নিজে সই করার মতো ছোট কি না।
     *
     * সীমা শূন্য বা বসানো না থাকলে উত্তর সবসময় "না" — অর্থাৎ পুরনো
     * কঠোর নিয়ম। এটাই ডিফল্ট, আর ইচ্ছাকৃত।
     */
    /**
     * সুপার অ্যাডমিন — নিজের কাগজেও সই দিতে পারেন, যেকোনো অঙ্কে।
     *
     * ── ⛔ কেন, ১৯ সেপ্টেম্বর ২০২৬ ──────────────────────────────────────
     * মালিক জিজ্ঞেস করলেন: *"super admin create korle se approve dite
     * pare na keno?"* ⓘ কারণ নিজের অনুরোধ নিজে সই করার নিয়ম (উপরে) কাউকে
     * ছাড় দিত না — মালিককেও নয়। তাঁর কাগজ তাই অন্য কারও ইনবক্সে বসে
     * থাকত, আর নিজের ইনবক্সে দেখাতই না।
     *
     * ⭐ মালিকের সিদ্ধান্ত: *"সুপার অ্যাডমিন সব পারবেন"* — আগের কথাটাই,
     * *"super admin sob pare sob company te"*। বাকি সবার জন্য নিয়ম অবিকল।
     *
     * ⚠️ কেবল **নিজের অনুরোধের** বাধাটা ওঠে। ছকের ধাপে ইনি না থাকলে
     * সেই স্তরে সই দেওয়ার অধিকার এখনো ছক থেকেই আসে — ছকটা মালিকেরই
     * বসানো, আর সেটাকে এখানে চুপচাপ উল্টানো হয় না।
     *
     * ⓘ রোলটা চলতি কোম্পানির (spatie teams)। সিদ্ধান্তের সারিতে কে
     * চেয়েছেন আর কে দিয়েছেন দুইটাই থাকে, তাই নিরীক্ষায় নিজে-সই করা
     * কাগজ আলাদা করে দেখা যায়।
     */
    /**
     * ⭐ টাকার কাগজে এই মানুষের নিজের হাত কি না — যিনি সই চাইলেন, বা যিনি কাগজটা বানালেন (মালিকের ২৭ সেপ্টেম্বরের সিদ্ধান্ত ২ — টাকার কাগজে নিজের সই নয়, সুপার অ্যাডমিনেরও নয়; চেকলিস্ট ভা-১৪ (৭ নভেম্বর ২০২৬))।
     *
     * ⓘ "টাকার কাগজ" মডিউলের নিজের ঘোষণা থেকে ([[BulkApproval::movesMoney()]]) — হাতে লেখা তালিকা নয়।
     */
    public function ownMoneyHand(Approval $approval, User $user): bool
    {
        if (! app(BulkApproval::class)->movesMoney($approval)) {
            return false;
        }

        /*
         * ⭐ মালিক (সুপার অ্যাডমিন) টাকার কাগজেও নিজের সই দেন — মালিক, ২০ নভেম্বর ২০২৬ ("১ক"): "মালিকের ওপরে তো আর কেউ নাই"।
         *   ২৭ সেপ্টেম্বরের "সুপার অ্যাডমিনেরও নয়" এতে বদলাল; কর্মীদের জন্য নিয়ম অবিকল। ⓘ পাহারা এখন পরে দেখায়: কাগজে স্থায়ী চিহ্ন
         *   "নিজে লিখে নিজে অনুমোদিত (মালিক)" আর হিসাবের রিপোর্ট "মালিকের নিজে পাকা করা কাগজ" ([[OwnerSelfApproval]])।
         */
        if ($this->isSuperAdmin($user)) {
            return false;
        }

        if ((int) $approval->requested_by === (int) $user->id) {
            return true;
        }

        $maker = $approval->loadMissing('approvable')->approvable?->getAttribute('created_by');

        return $maker !== null && (int) $maker === (int) $user->id;
    }

    /**
     * ⛔ এই কাজে অন্তত দুইজন আলাদা মানুষ লাগে কি না — মডিউলের `second_hand` ঘোষণা (বেতনের রান, কাঠামো, ব্যাংকের ঠিকানা; fe, ২১ অক্টোবর
     * ২০২৬; a6; [[ApprovalRules::secondHand()]])।
     */
    public function twoHands(string $module, string $action): bool
    {
        return app(ApprovalRules::class)->secondHand($module, $action) !== [];
    }

    /**
     * ⛔ দুই হাতের অনুরোধে অনুরোধকারী ছাড়া সই দিতে পারেন এমন কেউ নেই — তবে বাংলায় বলা, কোন চাবিগুলো কাউকে দিতে হবে (cb-র রিভিউ,
     * ২১ অক্টোবর ২০২৬; a6)। ⓘ UB-র মতো ছোট কোম্পানিতে মালিক নিজে রান চাইলে আর কারও হাতে চাবি না থাকলে অনুরোধটা নীরবে ঝুলত।
     * ⓘ প্রশ্নটা [[canDecide()]]-কেই করা — ইনবক্স যাকে দেখায়, ঠিক তাঁরাই গোনা হন। চাবির নাম মডিউলের ঘোষণা থেকে, সাথে সইয়ের দরজা।
     *
     * @return string|null `null` = বলার কিছু নেই (অপেক্ষায় নয়, দুই হাতের কাজ নয়, বা কেউ আছেন)
     */
    public function noSecondSignerNote(Approval $approval): ?string
    {
        if (! $approval->isPending() || ! $this->twoHands((string) $approval->module, (string) $approval->action)) {
            return null;
        }

        // ⭐ মালিক নিজে চাইলে নিজেই সই দিতে পারেন (মালিক, ২০ নভেম্বর ২০২৬; [[canDecide()]]) — "কেউ নেই" বলার কিছু নেই
        $requester = $approval->requested_by !== null ? User::find((int) $approval->requested_by) : null;

        if ($requester !== null && $this->isSuperAdmin($requester)) {
            return null;
        }

        $someone = User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey((int) $approval->company_id))
            ->where('is_active', true)
            ->when($approval->requested_by !== null, fn ($q) => $q->whereKeyNot((int) $approval->requested_by))
            ->get()
            ->contains(fn (User $user) => $this->canDecide($approval, $user));

        if ($someone) {
            return null;
        }

        $keys = array_values(array_unique([
            ...app(ApprovalRules::class)->secondHand((string) $approval->module, (string) $approval->action),
            self::DECIDE_KEY,
        ]));

        return (string) __('core.approval.no_second_signer', ['keys' => implode(', ', $keys)]);
    }

    /**
     * ⓘ ইনবক্সে দুই হাতের কাজের নিজের অনুরোধ নয় — মালিক ছাড়া ([[canDecide()]]-এর একই নিয়ম, SQL-এ; [[TheInboxAgreesWithTheDecisionTest]])।
     */
    private function exceptOwnTwoHanded(Builder $query, User $user): void
    {
        $pairs = app(ApprovalRules::class)->secondHandActions();

        // ⭐ মালিক নিজের অনুরোধও দেখেন আর সই দেন (মালিক, ২০ নভেম্বর ২০২৬) — [[canDecide()]]-এর একই ছাড়
        if ($pairs === [] || $this->isSuperAdmin($user)) {
            return;
        }

        $query->whereNot(function (Builder $own) use ($pairs, $user): void {
            // ⓘ `whereNotNull` আগে — পোর্টালের অনুরোধে `requested_by` null, আর SQL-এ NOT(NULL …) সারিটা নীরবে ফেলে দিত
            $own->whereNotNull('requested_by')->where('requested_by', $user->id)->where(function (Builder $any) use ($pairs): void {
                foreach ($pairs as $pair) {
                    $any->orWhere(fn (Builder $one) => $one->where('module', $pair['module'])->where('action', $pair['action']));
                }
            });
        });
    }

    private function isSuperAdmin(User $user): bool
    {
        return $user->roles->contains('name', PermissionSyncer::SUPER_ADMIN_ROLE);
    }

    private function withinSelfLimit(Approval $approval): bool
    {
        $limit = $this->selfLimit();

        if (bccomp($limit, '0', 4) <= 0) {
            return false;
        }

        $amount = (string) ($approval->amount ?? '');

        if ($amount === '') {
            return false;
        }

        return bccomp($amount, $limit, 4) < 0;
    }

    /**
     * সীমাটা অনুরোধ প্রতি একবার — সারি প্রতি একবার নয়।
     *
     * ইঞ্জিনটা `scoped`, তাই এই জমানোটা এক অনুরোধেই থাকে; মালিক সংখ্যাটা
     * বদলালে পরের পাতাতেই কার্যকর হয়।
     */
    private function selfLimit(): string
    {
        /*
         * ⛔ আগে বসে যাওয়া "10,000"-এর মতো লেখাও সংখ্যা হয় — নইলে `bccomp()` ভেঙে প্রতিটা অনুমোদন থামত।
         * ⓘ সংরক্ষণে এখন যাচাই হয় ([[ControlPanelController]]); এটা লাইভে আগেই জমা মানের জন্য
         * (পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬)। পড়া না গেলে ০ — অর্থাৎ নিজের সীমা বন্ধ, কড়া দিকটা।
         */
        return $this->selfLimit ??= PlainNumber::from(app(SettingsService::class)->get('approval.self_limit') ?? '0') ?? '0';
    }

    /**
     * কোম্পানির সব সক্রিয় ছক — অনুরোধ প্রতি একবার, ধাপসহ।
     *
     * ── কেন সবগুলো একসাথে, চাহিদামতো একটা করে নয় ────────────────────
     * আগে প্রতিটা `module.action` আলাদা কোয়েরিতে খোঁজা হত আর ফলটা
     * জমিয়ে রাখা হত। কিন্তু `pendingFor()`-কে জানতে হয় **কোন কোন কাজে**
     * এই মানুষটা সই দিতে পারেন — অর্থাৎ সবগুলোই লাগে। ছকের টেবিলটা
     * ছোট (কাজপ্রতি একটা, কোম্পানিপ্রতি), তাই একবারে তুলে নেওয়াই সস্তা।
     *
     * ⓘ `BelongsToCompany` কোম্পানির সীমাটা নিজেই বসায়।
     *
     * @return array<string, ApprovalFlow> "module|action|document_type"
     */
    private function flows(): array
    {
        // ⓘ পালা আগে পড়া, ছক পরে — তোলার মাঝে বদল হলে পরের প্রশ্নে আবার তোলা হয়
        $version = self::flowsVersion();
        $company = CompanyContext::id();

        if ($this->flowCache !== null && $this->flowCacheVersion === $version && $this->flowCacheCompany === $company) {
            return $this->flowCache;
        }

        $this->flowCacheVersion = $version;
        $this->flowCacheCompany = $company;

        $flows = [];

        // ⓘ `conditions`-ও একসাথে — [[ApprovalFlow::catches()]] প্রতিটা অনুরোধে পড়ে; আলাদা টানলে
        // লোকালের কড়াকড়িতে ৫০০ আর লাইভে প্রতিবার বাড়তি প্রশ্ন (২৯ সেপ্টেম্বর ২০২৬)
        foreach (ApprovalFlow::query()->where('is_active', true)->with(['steps', 'conditions'])->get() as $flow) {
            $flows[$flow->module.'|'.$flow->action.'|'.$flow->document_type] = $flow;
        }

        /*
         * ⛔ মালিকের একমাত্র ব্যতিক্রম — "সই বন্ধ মানে বন্ধ", কেবল বেতনের রান, বেতনের কাঠামো আর ব্যাংকের ঠিকানা ছাড়া (মালিক, ২১ অক্টোবর
         * ২০২৬; a6; [[ApprovalRules::secondHand()]])। ⓘ এই কাজগুলোর "সব ধরনে" চালু ছক না থাকলে (UB-র মতো সব বন্ধ, বা কাজটার ছক মোছা)
         * যন্ত্রের নিজের এক ধাপের ছক — "দ্বিতীয় সই", চাবি থাকা যেকোনো একজন, সীমা নেই, শর্ত নেই।
         * ⭐ ডাটাবেসে বসে না: ছকের পর্দায় দেখা যায় না, বদলানো যায় না, আর [[MoneyFlowDefaults]] আগের মতোই কিছু বসায় না।
         * ⓘ কোম্পানির নিজের চালু ছক থাকলে (যেকোনো সীমা-শর্তসহ) সেটাই খাটে — অবিকল আগের মতো।
         */
        foreach (app(ApprovalRules::class)->secondHandActions() as $rule) {
            $slot = $rule['module'].'|'.$rule['action'].'|';

            if (! isset($flows[$slot])) {
                $flows[$slot] = $this->secondHandFlow($rule['module'], $rule['action'], $rule['keys']);
            }
        }

        return $this->flowCache = $flows;
    }

    /**
     * ⭐ যন্ত্রের "দ্বিতীয় সই" ছক — সারি নয় (`exists` মিথ্যা), ধাপ আর শর্ত হাতে বসানো, যাতে কোনো প্রশ্ন ডাটাবেসে না যায়।
     *
     * @param  list<string>  $keys
     */
    private function secondHandFlow(string $module, string $action, array $keys): ApprovalFlow
    {
        $flow = new ApprovalFlow;
        $flow->forceFill([
            'company_id' => CompanyContext::id(),
            'module' => $module,
            'action' => $action,
            'document_type' => '',
            'threshold_amount' => null,
            'is_active' => true,
        ]);

        $name = __('core.approval.second_hand');
        /*
         * ⓘ সাথে `approval.decide` — সইয়ের দুই দরজা (ওয়েবের ইনবক্স, ফোনের `approvals/{id}/approve`) এই চাবিতেই খোলে; ⛔ না থাকলে
         * ইনবক্স আর ঘণ্টা তাঁকে "আপনার সই" দেখাত, অথচ দরজা ৪০৩ দিত।
         */
        $flow->setRelation('steps', new Collection([
            ApprovalFlowStep::secondHand(array_values(array_unique([...$keys, self::DECIDE_KEY])),
                is_string($name) && $name !== 'core.approval.second_hand' ? $name : 'দ্বিতীয় সই'),
        ]));
        $flow->setRelation('conditions', new Collection);

        return $flow;
    }

    /** ⓘ এই অনুরোধ যন্ত্রের "দ্বিতীয় সই" ছকে চলছে কি না — পর্দা আর অডিট নাম ধরে বলতে পারে ([[secondHandFlow()]]) */
    public function isSecondHand(Approval $approval): bool
    {
        $flow = $this->flowOf($approval);

        return $flow !== null && ! $flow->exists;
    }

    /**
     * এই কাজে কোন ছকটা চলবে।
     *
     * ⭐ ── একটাই নিয়ম, আর সেটা এখানেই ────────────────────────────────
     * নথি-নির্দিষ্ট ছক আগে, না থাকলে মডিউল-ব্যাপী ছক। **তিন জায়গা এই
     * একটা মেথডকেই জিজ্ঞেস করে** — অনুরোধ তৈরি, সিদ্ধান্তের অধিকার, আর
     * ইনবক্সের তালিকা।
     *
     * ⚠️ ── আগে তা ছিল না, আর ফলটা নীরব ছিল ──────────────────────────
     * `request()` নথিটা দিত, তাই সে নথি-নির্দিষ্ট ছক পেত ও অনুরোধ
     * বানাত। কিন্তু `canDecide()` ও `approve()` নথিটা দিত না (`null`),
     * তাই তারা কেবল মডিউল-ব্যাপী ছক খুঁজত। যে কোম্পানি **শুধু** একটা
     * নথি-নির্দিষ্ট ছক বসাতেন — "বড় চালানের জন্য অনুমোদন" — তাঁর
     * অনুরোধ তৈরি হত, অথচ কেউ কোনোদিন সিদ্ধান্ত দিতে পারতেন না।
     * **কাগজটা চিরকাল ঝুলে থাকত, আর কেউ বুঝত না কেন।**
     *
     * ⛔ আমাদের কোনো ডাটাবেসে এটা ধরা পড়ত না — সব seeded ছক
     * মডিউল-ব্যাপী। ধরা পড়ত ক্রেতার অফিসে, প্রথম নথি-নির্দিষ্ট ছকের দিন।
     *
     * ⓘ "সব ধরনে" মানে **খালি লেখা, NULL নয়** — NULL রাখলে unique index
     * কাজ করত না (MySQL-এ NULL ≠ NULL), আর একই কাজে দুইটা ছক বসে যেত:
     * একটা চলত, অন্যটা নীরবে মরে থাকত (V-মাইগ্রেশন ১১ আগস্ট)।
     */
    /**
     * ⓘ ছক, ধাপ বা শর্ত বদলালে — মডেলের ঘটনা নিজে ডাকে; মডেল এড়িয়ে লেখা পথ (কোয়েরি-মোছা, DB::table) লেখার পরে ডাকে।
     * নতুন পালা এখনই, আর লেনদেন পাকা হলে আবার: পাকা হওয়ার আগে অন্য প্রক্রিয়া পুরনো ছক তুলে নতুন পালায় জমালে সেটাও ফেরে।
     * ⛔ ক্যাশে লেখা না গেলে জানানো হয় (report) — কাজ থামে না।
     */
    public static function flowsChanged(): void
    {
        $bump = static function (): void {
            try {
                Cache::forever(self::FLOWS_VERSION_KEY, (string) Str::uuid());
            } catch (Throwable $e) {
                report($e);
            }
        };

        $bump();
        DB::afterCommit($bump);
    }

    /** ⓘ ক্যাশ পড়া না গেলে প্রতিবার নতুন পালা — অর্থাৎ প্রতিবার তোলা: ধীর, কিন্তু কখনো পুরনো ছক নয় */
    private static function flowsVersion(): string
    {
        try {
            return (string) Cache::get(self::FLOWS_VERSION_KEY, '');
        } catch (Throwable $e) {
            report($e);

            return (string) Str::uuid();
        }
    }

    /** ⓘ এই কাজের কোনো অনুমোদনের ছক চালু আছে কি না — পর্দা "অনুমোদন লাগে" বলবে কি না তা এখান থেকে (মালিক, ২১ ডিসেম্বর ২০২৬ রাত) */
    public function hasFlow(string $module, string $action, ?string $documentType = null): bool
    {
        return $this->flowFor($module, $action, $documentType) !== null;
    }

    /**
     * ⭐ এই কোম্পানিতে এই কাজের অনুমোদন কি **ইচ্ছা করে বন্ধ** (মালিক, ২১ ডিসেম্বর ২০২৬ রাত: "অনুমোদন বন্ধ থাকলে কোথাও অনুমোদন চাইবে না —
     *   পূর্ণাঙ্গ ফাংশনটাই ঠিক করো")। ⓘ বন্ধ মানে: কোম্পানির ছকের সারি আছে অথচ একটাও চালু নেই (Managio — সব ছক বন্ধ), বা এই
     *   কাজের ছকের সারি আছে আর সবগুলো বন্ধ। ⛔ ছকের সারিই কখনো বসানো হয়নি — বন্ধ নয়, অজানা: সেখানে আগের মতো থামে (fail-closed)।
     * ⓘ যেখানেই "সইদাতা নেই, তাই থামো" লেখা, সেখানে আগে এটা দেখা — বন্ধ হলে কাজটা সই ছাড়াই চলে।
     */
    public function isSwitchedOff(string $module, string $action): bool
    {
        // ⓘ প্রতিটা ধাপ-খোঁজায় ডাকা হয় ([[flowFor()]]) — তাই একবারে সব ছকের চালু/বন্ধ পড়া, ছকের পালা আর কোম্পানি বদলালে আবার
        $key = self::flowsVersion().'|'.CompanyContext::id();
        if ($this->switchKey !== $key) {
            $this->switchKey = $key;
            $this->switchState = ['any' => false, 'anyOn' => false, 'by' => []];
            foreach (ApprovalFlow::query()->get(['module', 'action', 'is_active']) as $flow) {
                $k = $flow->module.'|'.$flow->action;
                $this->switchState['any'] = true;
                $this->switchState['anyOn'] = $this->switchState['anyOn'] || (bool) $flow->is_active;
                $this->switchState['by'][$k] = ($this->switchState['by'][$k] ?? false) || (bool) $flow->is_active;
            }
        }

        $state = $this->switchState;
        if (array_key_exists($module.'|'.$action, $state['by'])) {
            return ! $state['by'][$module.'|'.$action];
        }

        return $state['any'] && ! $state['anyOn'];
    }

    private ?string $switchKey = null;

    /** @var array{any: bool, anyOn: bool, by: array<string, bool>} */
    private array $switchState = ['any' => false, 'anyOn' => false, 'by' => []];

    private function flowFor(string $module, string $action, ?string $documentType): ?ApprovalFlow
    {
        /*
         * ⭐ কোম্পানি অনুমোদন বন্ধ রেখেছে মানে কোথাও কোনো সই নয় — যন্ত্রের "দ্বিতীয় সই"-ও না (বেতন, চূড়ান্ত হিসাব; মালিক, ২২ ডিসেম্বর ২০২৬:
         *   "অ্যাপ্রুভাল ম্যানেজমেন্ট বন্ধ থাকলে কোনো জায়গায় কাজ করবে না। বন্ধ মানে বন্ধ")। ⓘ যে কোম্পানি কখনো ছক বসায়নি, সেখানে আগের নিয়মই।
         */
        if ($this->isSwitchedOff($module, $action)) {
            return null;
        }

        $flows = $this->flows();

        if ($documentType !== null && isset($flows[$module.'|'.$action.'|'.$documentType])) {
            return $flows[$module.'|'.$action.'|'.$documentType];
        }

        if (isset($flows[$module.'|'.$action.'|'])) {
            return $flows[$module.'|'.$action.'|'];
        }

        /*
         * ⭐ নিজের সচল ছক না থাকলে মডিউল যে কাজের ছকে ফেরায় ([[ModuleDefinition::$approvalFallbacks]]; fe-র গ্যাপ ২৬, ২০ অক্টোবর
         * ২০২৬) — একই সইকারী, একই ইনবক্স; নিজের ছক থাকলে সেটাই জেতে। ⓘ অনুরোধের `action` নিজের থাকে, তাই অন্য কাজের অনুরোধের
         * সাথে মেশে না। ⓘ এক ধাপই — ফেরা কাজের আবার ফেরা নয়, তাই চক্র হয় না। ⛔ কোনো ছক বানানো হয় না।
         */
        $fallback = app(ModuleRegistry::class)->get($module)?->approvalFallbacks[$action] ?? null;

        if ($fallback === null) {
            return null;
        }

        return ($documentType !== null ? $flows[$module.'|'.$fallback.'|'.$documentType] ?? null : null)
            ?? $flows[$module.'|'.$fallback.'|'] ?? null;
    }

    /**
     * একটা অনুরোধের জন্য কোন ছকটা চলবে।
     *
     * নথির ধরনটা অনুরোধের সারিতেই লেখা আছে (`approvable_type`), তাই
     * সিদ্ধান্তের সময় নথিটা হাতে না থাকলেও **একই ছকে পৌঁছানো যায়** —
     * আর সেটাই উপরের বাগটার সারাই।
     */
    private function flowOf(Approval $approval): ?ApprovalFlow
    {
        return $this->flowFor(
            $approval->module,
            $approval->action,
            class_basename((string) $approval->approvable_type),
        );
    }

    /**
     * এই অনুরোধের ধাপগুলোর নাম — স্তর ধরে।
     *
     * ── ⓘ কেন পর্দার দরকার, ২২ সেপ্টেম্বর ২০২৬ ──────────────────────
     * মালিকের নির্দেশ: অনুরোধ খুলে *"ধাপ ২"* দেখে কেউ বলতে পারে না
     * ওটা সুপারভাইজার না সিইও — অথচ যিনি সই করবেন তাঁর কাছে ঐ
     * প্রশ্নটাই প্রথম।
     *
     * ⚠️ নাম না থাকলে স্তরটা তালিকায় **আসেই না**, খালি নাম নিয়ে নয়।
     * ⓘ তাই পর্দা `??` দিয়ে আগের মতোই কেবল নম্বর দেখাতে পারে, আর
     * "নাম নেই" আর "নাম খালি" দুইটা একরকম দেখায় না।
     *
     * @return array<int, string>
     */
    /**
     * ⭐ এই অনুরোধের প্রবাহের ধাপগুলো — স্তর ধরে সাজানো।
     *
     * ── ⛔ কেন [[stepNamesFor]] দিয়ে এটা করা যায় না ───────────
     * ⓘ ওটা **নামহীন ধাপ বাদ দেয়**, আর সেটা ওখানে ঠিক: নাম
     * না থাকলে পর্দা নম্বরটাই দেখায়।
     *
     * ⚠️ কিন্তু *"কয়টা ধাপ আছে"* প্রশ্নে ওটা মিথ্যা বলত:
     * নাম না বসানো প্রবাহে উত্তর হত **শূন্য**, আর যাত্রাপথের
     * পর্দাটা কোনো ভুল না দেখিয়েই খালি থাকত।
     *
     * @return \Illuminate\Support\Collection<int, ApprovalFlowStep>
     */
    public function stepsFor(Approval $approval): \Illuminate\Support\Collection
    {
        // ⭐ এই কাগজের অঙ্কে যে ধাপগুলো সই দেয় — "কত টাকা থেকে" (অনুমোদন পর্দা ভাগ ৩, দফা ১৭; [[ApprovalFlow::stepsAt()]])
        return $this->flowOf($approval)?->stepsAt($approval->amount === null ? null : (string) $approval->amount) ?? collect();
    }

    /**
     * ⭐ অপেক্ষমাণ সইটা কোন ধাপে — "২-এর ১" (a6, ২০ অক্টোবর ২০২৬; ফোনের কাগজের চিপ "সইয়ের অপেক্ষায় · ২-এর ১")।
     *
     * ⓘ ধাপ গোনা হয় [[stepsFor()]] থেকে, স্তর ধরে — ওয়েবের যাত্রাপথ ([[ApprovalInboxController::timelineOf()]]) একই
     * স্তরগুলোকে সারি করে, আর [[approve()]] পরের স্তর খোঁজে একই ছকে (`level > current_level`-এর সবচেয়ে ছোটটা)। ⛔ তাই একই
     * স্তরে দুইজন (N-of-M) দুই ধাপ নয়, আর ফাঁকা স্তর (১, ৩) "৩-এর ২" নয় — "২-এর ২"।
     * ⓘ `level` ক্রমিক (১ থেকে): এখনকার স্তর পর্যন্ত কয়টা স্তর। ⛔ ছক আর চালু না থাকলে বা অনুরোধ আর অপেক্ষায় না থাকলে `null` —
     * অনুমান করা "১-এর ১" মিথ্যা হত। ⓘ ছকগুলো অনুরোধে একবারই তোলা ([[flows()]]), তাই সারি যতই হোক বাড়তি কোয়েরি নেই।
     *
     * @return array{level: int, levels: int}|null
     */
    public function standingOf(Approval $approval): ?array
    {
        if ($approval->status !== Approval::PENDING) {
            return null;
        }

        $levels = $this->stepsFor($approval)->map(fn (ApprovalFlowStep $s) => (int) $s->level)->unique()->values();

        if ($levels->isEmpty()) {
            return null;
        }

        $current = (int) $approval->current_level;

        return [
            'level' => max(1, $levels->filter(fn (int $l) => $l <= $current)->count()),
            'levels' => $levels->count(),
        ];
    }

    public function stepNamesFor(Approval $approval): array
    {
        $names = [];

        foreach ($this->flowOf($approval)->steps ?? [] as $step) {
            if (($step->step_name ?? '') === '') {
                continue;
            }

            $names[(int) $step->level] = (string) $step->step_name;
        }

        return $names;
    }

    /**
     * এই ছকের কোন কোন স্তরে এই মানুষটা সই দিতে পারেন।
     *
     * ⓘ পুরোটা মেমরিতে — ছক ও রোল দুইটাই একবার তোলা, তাই সারির সংখ্যা
     * যতই হোক এখানে আর কোনো কোয়েরি যায় না।
     *
     * @return list<int>
     */
    /**
     * ⭐ এই অনুরোধে ইনি কার হয়ে সই দিতে পারেন।
     *
     * ⓘ `null` ফিরলে কারও হয়ে নয় — এই স্তরে তাঁর কোনো কাজ নেই।
     *
     * ⚠️ যিনি ভার দিয়েছেন তাঁকেও **এই স্তরে থাকতে হবে**।
     * ⛔ নাহলে যেকেউ যেকারও হয়ে ভার নিয়ে সব কাগজে সই দিতে
     * পারতেন — ভার ক্ষমতা **সরায়**, তৈরি করে না।
     */
    /**
     * ⭐ ইনি আজ যাঁদের হয়ে অনুমোদন দেন, তাঁদের ধাপগুলো — [[decidableTuples()]]-এর আকারে, সাথে যাঁর হয়ে। ⓘ বন্ধ করা মানুষের ভার
     * খাটে না ([[delegatorAt()]]-এর একই নিয়ম); হস্তান্তরে কাজ বাঁধা থাকলে কেবল সেই কাজ ([[ApprovalDelegation::covers()]])।
     *
     * @return list<array{0: string, 1: string, 2: string, 3: list<int>, 4: int}>
     */
    private function standInTuples(User $user): array
    {
        $delegations = ApprovalDelegation::query()->active()->where('to_user_id', $user->id)->get();

        if ($delegations->isEmpty()) {
            return [];
        }

        /*
         * ⓘ নিজের স্তর বাদ — সেখানে ইনি নিজের পালায় অনুমোদন দেন, কারও হয়ে নয় ([[standInFor()]]-এর একই উত্তর)। ⛔ বাদ না দিলে একই
         * কাগজ "অপেক্ষায়" আর "অন্যের হয়ে" দুই ট্যাবেই উঠত, আর সিদ্ধান্তের সারিতে লেখা থাকত না কার হয়ে।
         */
        $own = [];

        foreach ($this->decidableTuples($user) as [$module, $action, $type, $levels]) {
            $own[$module.'|'.$action.'|'.$type] = $levels;
        }

        $out = [];

        foreach ($delegations as $delegation) {
            $from = User::query()->find($delegation->from_user_id);

            if ($from === null || ! $from->is_active || (int) $from->id === (int) $user->id) {
                continue;
            }

            foreach ($this->decidableTuples($from) as [$module, $action, $type, $levels]) {
                $levels = array_values(array_diff($levels, $own[$module.'|'.$action.'|'.$type] ?? []));

                if ($levels !== [] && $delegation->covers((string) $module, (string) $action)) {
                    $out[] = [$module, $action, $type, $levels, (int) $from->id];
                }
            }
        }

        return $out;
    }

    /**
     * ⭐ "অন্যের হয়ে" ট্যাব — অপেক্ষার তালিকার যে কাগজগুলো দায়িত্ব হস্তান্তরে এসেছে (অনুমোদন পর্দা ভাগ ২, দফা ২)।
     *
     * ⓘ [[pendingQueryFor()]]-এর ভেতরেই ছাঁকা, আলাদা নিয়মে নয় — তাই এখানে যা আসে তা অপেক্ষার তালিকাতেও আছে, আর বাকি সব পাহারা
     * (নিজের অনুরোধ, এই স্তরে আগেই সিদ্ধান্ত) একই থাকে।
     *
     * @return Builder<Approval>
     */
    public function standInQueryFor(User $user): Builder
    {
        $standIn = $this->standInTuples($user);

        return $this->pendingQueryFor($user)->where(function (Builder $any) use ($standIn): void {
            $any->whereRaw('1 = 0');

            foreach ($standIn as [$module, $action, $type, $levels]) {
                $any->orWhere(fn (Builder $one) => $one
                    ->whereNull('assigned_to')
                    ->where('module', $module)
                    ->where('action', $action)
                    ->where('approvable_type', $type)
                    ->whereIn('current_level', $levels));
            }
        });
    }

    /**
     * ⭐ ইনি কাগজটায় কার হয়ে অনুমোদন দেবেন — নিজের পালায় বা হাতে দেওয়া কাগজে `null` (অনুমোদন পর্দা ভাগ ২, দফা ২: ইনবক্সের
     * "অন্যের হয়ে" ট্যাব)। ⓘ সিদ্ধান্তের সারির `on_behalf_of` এই একই প্রশ্নে বসে ([[approve()]]), তাই ট্যাব আর খাতা মেলে।
     */
    public function standInFor(Approval $approval, User $user): ?int
    {
        if ((int) $approval->assigned_to === (int) $user->id
            || in_array((int) $approval->current_level, $this->levelsIn($this->flowOf($approval), $user), true)) {
            return null;
        }

        return $this->delegatorAt($approval, $user);
    }

    private function delegatorAt(Approval $approval, User $user): ?int
    {
        $flow = $this->flowOf($approval);

        foreach (app(DelegationService::class)->actingFor($user, $approval->module, $approval->action) as $fromId) {
            $from = User::find($fromId);

            // ⛔ বন্ধ করা মানুষের ভার আর খাটে না — চাকরি গেলে তাঁর হয়ে সইও যায় ([[AStandInMustBeOneOfUsTest]])
            if ($from !== null && $from->is_active && in_array((int) $approval->current_level, $this->levelsIn($flow, $from), true)) {
                return $fromId;
            }
        }

        return null;
    }

    /**
     * ⭐ উপরে পাঠানো কাগজটা কি ইনার কাছে গেল?
     *
     * ⓘ উত্তরটা ধাপের `escalate_to_type`/`escalate_to_id` থেকে — সেই
     * একই ঘর দুইটা থেকে [[ApprovalSla::escalationTarget()]] খবরটা পাঠায়।
     *
     * ⛔ দুই জায়গায় দুই রকম হলে পার্থক্যটা নীরব হত: খবর যেত
     * একজনের কাছে, আর সই দিতে পারতেন অন্য কেউ।
     */
    /**
     * ⭐ কাগজটা উপরে পাঠানো হয়েছে আর গন্তব্য ইনি — [[canDecide()]]-এর উপরে-পাঠানোর পথের একই প্রশ্ন, পাহারা ছাড়া। ⓘ সইয়ের পাতা
     * "কেন পারছেন না" বলতে এটা দেখে: উপরের মানুষের পালা, কিন্তু অঙ্ক তাঁর সীমার বাইরে (fe, ২৪ অক্টোবর ২০২৬)।
     */
    public function escalatedHere(Approval $approval, User $user): bool
    {
        return $approval->escalated_at !== null && $this->escalatedTo($approval, $user);
    }

    private function escalatedTo(Approval $approval, User $user): bool
    {
        $target = app(ApprovalSla::class)->escalationTarget($approval->currentStep());

        // ⭐ ধাপে গন্তব্য নেই — মালিকের ক্রম, ঠিক যাঁদের খবর গেছে তাঁরাই সই দেন ([[ApprovalSla::fallbackRecipients()]])
        if ($target === null) {
            return in_array((int) $user->id, app(ApprovalSla::class)->fallbackRecipients($approval), true);
        }

        if ($target['type'] === ApprovalFlowStep::BY_USER) {
            return (int) $target['id'] === (int) $user->id;
        }

        return in_array((int) $target['id'], $this->roleIds($user), true);
    }

    private function levelsIn(?ApprovalFlow $flow, User $user): array
    {
        if ($flow === null) {
            return [];
        }

        $roleIds = $this->roleIds($user);
        $levels = [];

        foreach ($flow->steps as $step) {
            // ⓘ চাবি ধরে ধাপ — কেবল যন্ত্রের "দ্বিতীয় সই" ছকে ([[secondHandFlow()]])
            $mine = match ($step->approver_type) {
                ApprovalFlowStep::BY_KEY => $step->heldBy($user),
                ApprovalFlowStep::BY_USER => (int) $step->approver_id === $user->id,
                default => in_array((int) $step->approver_id, $roleIds, true),
            };

            if ($mine) {
                $levels[] = (int) $step->level;
            }
        }

        return array_values(array_unique($levels));
    }

    /**
     * ইনার রোলগুলো — ব্যবহারকারী প্রতি একবার।
     *
     * `ApprovalFlowStep::allows()` প্রতিবার `$user->roles()` কোয়েরি করে।
     * প্রতিটা সারির প্রতিটা ধাপে সেটা ডাকা মানে একই প্রশ্ন বারবার, তাই
     * উত্তরটা এখানে একবার নিয়ে রাখা হয়। ⓘ `allows()` মুছে ফেলা হয়নি —
     * একটা ধাপ ধরে প্রশ্ন করার জায়গা ওটাই, আর ফর্মগুলো সেটাই ব্যবহার করে।
     *
     * @return list<int>
     */
    /**
     * ⓘ উপরে পাঠানো কাগজ, যার ধাপে নিজের গন্তব্য নেই, আর এই মানুষটা মালিকের ক্রমে তার প্রাপক।
     * ⓘ সংখ্যায় অল্প (অপেক্ষমাণ আর উপরে-পাঠানো) — তাই প্রতিটার প্রাপক মেমরিতে মাপা; যাঁর ব্যবস্থাপক বা সুপার অ্যাডমিন
     * রোলই নেই, তাঁর জন্য কোয়েরিও নয়।
     *
     * @return list<int>
     */
    private function fallbackEscalatedIds(User $user): array
    {
        $names = $user->roles->pluck('name')->all();

        if (! in_array(ApprovalSla::FALLBACK_ROLE, $names, true) && ! in_array(PermissionSyncer::SUPER_ADMIN_ROLE, $names, true)) {
            return [];
        }

        $sla = app(ApprovalSla::class);

        return Approval::query()->pending()
            ->whereNotNull('escalated_at')
            ->whereNull('assigned_to')
            ->get()
            ->filter(fn (Approval $approval) => $sla->escalationTarget($approval->currentStep()) === null
                && in_array((int) $user->id, $sla->fallbackRecipients($approval), true))
            ->map(fn (Approval $approval) => (int) $approval->id)
            ->values()
            ->all();
    }

    private function roleIds(User $user): array
    {
        // ⓘ রোলের সম্পর্ক থেকে নতুন করে, লোড-করা তালিকা নয় — মানুষটার রোল অন্য কোম্পানির প্রসঙ্গে লোড হয়ে থাকতে পারে
        return $this->roleCache[CompanyContext::id().':'.$user->id] ??= array_map('intval', $user->roles()->pluck('roles.id')->all());
    }

    /**
     * ⭐ সিদ্ধান্তের আগে সারিটায় তালা, আর অবস্থা নতুন করে পড়া — ২৯ সেপ্টেম্বর ২০২৬।
     *
     * ── ⛔ কেন ─────────────────────────────────────────────────────────
     * ⓘ আগে যাচাইটা হত হাতে থাকা কপির উপর, লেনদেনের **বাইরে**, আর
     * সারিতে কোনো তালা ছিল না। ⚠️ দুই পর্দা একই কাগজ খুলে রাখলে দুইটাই
     * *"অপেক্ষমাণ"* দেখত: অনুমোদিত কাগজে দ্বিতীয় সই বসত, শেষ-সইয়ের খবর
     * (পোস্টিং) দুইবার যেত, বা অনুমোদিত কাগজ *"বাতিল"* হয়ে যেত।
     *
     * ⓘ লেনদেনের ভিতরেই ডাকতে হয় — তালাটা লেনদেন শেষ হওয়া পর্যন্ত থাকে,
     * তাই দ্বিতীয় জন অপেক্ষা করে, তারপর নতুন অবস্থা দেখে থামে।
     */
    private function lockPending(Approval $approval): Approval
    {
        $locked = Approval::query()->lockForUpdate()->findOrFail($approval->getKey());

        $this->assertPending($locked);

        return $locked;
    }

    private function assertPending(Approval $approval): void
    {
        if (! $approval->isPending()) {
            throw new RuntimeException(
                "Approval {$approval->id} is already {$approval->status}."
            );
        }
    }

    private function assertCanDecide(Approval $approval, User $user): void
    {
        if (! $this->canDecide($approval, $user)) {
            throw new RuntimeException(
                "User {$user->id} cannot decide approval {$approval->id} at level {$approval->current_level}."
            );
        }
    }
}
