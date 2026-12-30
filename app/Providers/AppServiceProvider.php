<?php

namespace App\Providers;

use App\Core\Contracts\KnowsWhereAPersonsMoneyBelongs;
use App\Core\Contracts\TurnsATypedNameIntoAParty;
use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Engines\Drill\DrillResolver;
use App\Core\Engines\Print\PrintScale;
use App\Core\Licence\LicenceReader;
use App\Core\Platform\Billing\HttpVoiceCaller;
use App\Core\Platform\Billing\LogVoiceCaller;
use App\Core\Platform\Billing\VoiceCaller;
use App\Core\Platform\Models\PlatformSetting;
use App\Core\Platform\PlatformRole;
use App\Core\Security\CheapPermissionRegistrar;
use App\Core\Security\LoginLock;
use App\Core\Security\StaffSessionHandler;
use App\Core\Services\DashboardFigureCache;
use App\Core\Services\DataScope;
use App\Core\Services\DealerScope;
use App\Core\Services\DuplicateGuard;
use App\Core\Services\FormBranchPin;
use App\Core\Services\FormIsNotSubmittedTwice;
use App\Core\Services\GateMemo;
use App\Core\Services\LedgerBalances;
use App\Core\Services\ListExport;
use App\Core\Services\NobodyCanMakeAParty;
use App\Core\Services\NobodyKnowsWhereTheMoneyBelongs;
use App\Core\Services\NoticeNudge;
use App\Core\Services\Ownership;
use App\Core\Services\PermissionOverrides;
use App\Core\Services\ReadWindow;
use App\Core\Services\RoleTerms;
use App\Core\Services\SettingsService;
use App\Core\Services\ShellFacts;
use App\Core\Support\AlpineLiteral;
use App\Core\Support\CompanyContext;
use App\Core\Support\Csp;
use App\Core\Support\PhoneInput;
use App\Models\Notification;
use App\Models\User;
use App\Policies\UserPolicy;
use App\View\IconMemo;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Queue\Queue;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\PermissionRegistrar;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // ⭐ বিলের ভয়েস কল — সেবাদাতা বসানো পর্যন্ত কেবল খাতায় লেখে ([[\App\Core\Platform\Billing\VoiceCaller]], ১৫ ডিসেম্বর ২০২৬)
        $this->app->bind(VoiceCaller::class, fn () => PlatformSetting::get('voice_provider') === 'http'
            ? new HttpVoiceCaller
            : new LogVoiceCaller);

        /*
         * ── কেন `register()`-এ, `boot()`-এ নয় ───────────────────────
         * প্রথমে এটা `boot()`-এ বসানো ছিল, আর **কেড়ে নেওয়াটা কাজ
         * করছিল না**। কারণ Spatie নিজেও একটা `Gate::before` বসায় যেটা
         * অনুমতি থাকলে `true` ফেরায়, আর Laravel প্রথম non-null উত্তরেই
         * থেমে যায়। প্যাকেজের provider অ্যাপের আগে boot হয়, তাই তার
         * "হ্যাঁ" আমাদের "না"-র আগে পৌঁছে যেত।
         *
         * `register()` সব boot-এর আগে চলে, তাই আমাদেরটাই প্রথম — আর
         * ব্যতিক্রম শেষ কথা বলতে পারে।
         *
         * ধরা পড়েছে টেস্টে, প্রথম চালেই: রোলের দেওয়া অনুমতিটা কাড়ার
         * পরেও ব্যবহারকারী সেটা করতে পারছিলেন।
         */
        /*
         * একজনের ব্যতিক্রম — রোলের সিদ্ধান্তের উপরে।
         *
         * ── কেন `before`, `after` নয় ────────────────────────────────
         * `Gate::before` চললে বাকি সব যাচাই থেমে যায়, আর সেটাই দরকার:
         * "না" বলা ব্যতিক্রমটাকে রোলের "হ্যাঁ"-কে হারাতে হবে। `after`
         * দিয়ে কেবল যোগ করা যেত, কাড়া যেত না — আর কাড়াটাই এই
         * ব্যবস্থার অর্ধেক কাজ।
         *
         * `null` ফেরত মানে "আমার কিছু বলার নেই" — তখন স্বাভাবিক নিয়মেই
         * সিদ্ধান্ত হয়। তাই ব্যতিক্রম না থাকলে এই হুকটার কোনো প্রভাবই
         * নেই।
         *
         * ── কেন কোম্পানি ধরে ───────────────────────────────────────
         * একই মানুষ দুই কোম্পানিতে কাজ করতে পারেন, আর এক কোম্পানির
         * ব্যতিক্রম অন্যটায় খাটার কথা নয়। প্রসঙ্গ বসানো না থাকলে
         * (কনসোল, সিডার) কিছুই খোঁজা হয় না।
         */
        /*
         * ⚠️ ব্যতিক্রমগুলো একবারে তোলা হয়, প্রতি অনুমতিতে একবার নয় —
         * ২০ সেপ্টেম্বর ২০২৬, অডিটে ধরা।
         *
         * ⛔ আগে এখানেই একটা `->first()` ছিল, আর সেটা প্রতিটা `can()`-এ
         * একটা করে কোয়েরি করত। ⓘ মেনু আঁকতে ১৯২টা অনুমতি দেখা হয়, তাই
         * পাতা খোলার আগেই ১৯২টা কোয়েরি — আর প্রায় সবগুলোই কিছু না পেয়ে
         * ফিরত। হিসাবটা এখন [[PermissionOverrides]]-এ, উত্তর অবিকল একই।
         */
        /*
         * ⛔ দেয়ালের ভিতরের বিক্রয়কর্মী কেবল অর্ডার দেন — মালিক, ২৬ সেপ্টেম্বর ২০২৬: *"বিক্রয়কর্মী
         * কিছুই তৈরি করতে পারবেন না — কেবল অর্ডার দেবেন"* (⛔১৬, [[DealerScope::mayDo()]])।
         * ⓘ ব্যতিক্রমের হুকের **আগে**: একজনকে ভুলে `invoice.create` দেওয়া থাকলেও নিয়মটা জেতে।
         * চাবির নিয়ম, তালিকা নয় — কাল নতুন মডিউলের `x.y.create`-ও আপনা থেকে আটকায়।
         */
        /*
         * ⭐ A read-only page remembers each permission answer once ([[GateMemo]], speed work 23 Nov 2026) — first in the
         * line, so a remembered answer is the gate's own final answer (stored by the `after` hook below, after the
         * dealer wall, the overrides and spatie all spoke). Outside a GET/HEAD request it never answers.
         */
        $this->app->singleton(ReadWindow::class);
        $this->app->singleton(GateMemo::class);
        Gate::before(fn ($user, string $ability, array $arguments = []): mixed => app(GateMemo::class)->recall($user, $ability, $arguments));

        /*
         * ⭐ The messenger is for every active person of the group, SR to owner — no key to hand out, nothing to take away
         * (owner, 24 Nov 2026: "সবার সাথে সবাই কথা বলতে পারবে, এটার মধ্যে কোনো রেস্ট্রিকশান নেই এবং থাকবেও না").
         * ⓘ The key `messaging.use` stays the doors' name (routes, menu, the phone's /me) — it simply always opens for an
         *   active account. Groups and the audit keep their own keys.
         */
        Gate::before(fn ($user, string $ability): ?bool => $ability === 'messaging.use' && (bool) ($user->is_active ?? false) ? true : null);
        Gate::after(function ($user, string $ability, mixed $result, array $arguments = []): mixed {
            app(GateMemo::class)->remember($user, $ability, $result, $arguments);

            return null;
        });

        Gate::before(fn (User $user, string $ability): ?bool => CompanyContext::id() === null
            ? null
            : app(DealerScope::class)->mayDo($user, $ability));

        Gate::before(function (User $user, string $ability) {
            if (CompanyContext::id() === null) {
                return null;
            }

            return app(PermissionOverrides::class)->granted($user, $ability);
        });

        /*
         * ⭐ A read-only page answers a bare key from the user's keys as one set, built once ([[GateMemo::holds()]]; deep audit,
         *   21 Dec 2026) — after the dealer wall and the overrides above, before spatie (last in the line), same answer as spatie.
         */
        Gate::before(fn ($user, string $ability, array $arguments = []): ?bool => CompanyContext::id() === null
            ? null
            : app(GateMemo::class)->holds($user, $ability, $arguments));

        /*
         * ⭐ ব্যবহারকারীর মডেল কোন নীতিতে পৌঁছাবে — ২১ সেপ্টেম্বর ২০২৬।
         *
         * ── ⓘ লাইনটা কি দরকার? মেপে দেখা হয়েছে ──────────────────────
         * ⚠️ আজকের আগ পর্যন্ত এখানে লেখা ছিল *"পলিসি নিজে খুঁজে পাওয়া
         * যায় না"* — আর ঐ কথাটা তখন **সত্যি ছিল**: ফাইলটা ছিল
         * `Modules\SystemAdmin\Policies`-এ, ওখানে Laravel তাকায় না।
         *
         * ⓘ আজ ফাইলটা `app/Policies`-এ সরেছে (কারণ [[UserPolicy]]-র
         * মাথায়), আর Laravel ঠিক ওখানেই নিজে থেকে খোঁজে:
         * `App\Models\User` → `App\Policies\UserPolicy`। অর্থাৎ এই
         * লাইনটা এখন **আর একমাত্র সুতো নয়**।
         *
         * ── ⛔ তবু লাইনটা রাখা হলো, আর এটাই ভাবনার জায়গা ─────────────
         * abos-8b বলেছিলেন সরানোর পর ইচ্ছা করে ভেঙে দেখতে। ভাঙা হলো —
         * আর কিছুই লাল হলো না, কারণ অনুমানটা ধরে ফেলল। ⚠️ তাতে একটা
         * ফাঁদ তৈরি হয়: কেউ *"লাইনটা তো অকেজো"* ভেবে মুছে দিতে পারেন,
         * তারপর কেউ ফাইলটা আবার সরালে **নীরবে** রেকর্ড-স্তরের পাহারাটা
         * উবে যায় আর কোনো পরীক্ষা কিছু বলে না।
         *
         * ⭐ তাই সুতো দুইটাই রাখা, আর যা মাপা হয় সেটা সুতো নয় — ফল:
         * [[EveryPolicyRuleIsActuallyReachedTest]]::test_the_gate_really_
         * reaches_the_user_policy() জিজ্ঞেস করে দরজা সত্যিই কোথায়
         * পৌঁছায়। দুইটাই ছিঁড়লে সেটা লাল হয়, কারণসহ।
         */
        Gate::policy(User::class, UserPolicy::class);

        /*
         * সেটিং পড়ার সেবাটা একটাই — প্রতি অনুরোধে একবার।
         *
         * ── কেন singleton ────────────────────────────────────────────
         * SettingsService নিজের ভেতরে পড়া মানগুলো জমিয়ে রাখে, যাতে একই
         * সুইচ দশ জায়গায় দেখলেও কোয়েরি একটাই হয়। কিন্তু বাঁধন না থাকলে
         * প্রতিটা `app(SettingsService::class)` নতুন বস্তু বানাত আর নিজের
         * আলাদা জমা রাখত — ফলে জমানোর লাভটাই থাকত না।
         *
         * আসল ফাঁদটা আরো সূক্ষ্ম: Laravel রুটের কন্ট্রোলার বস্তুটা Route-এ
         * ধরে রাখে, তাই এক প্রক্রিয়ায় দ্বিতীয় অনুরোধে সেই পুরোনো
         * কন্ট্রোলারই চলে — তার সাথে তার পুরোনো SettingsService-ও। একটাই
         * বস্তু হলে set()-এর অকার্যকর-করা সবার জন্যই কাজ করে।
         */
        $this->app->singleton(SettingsService::class);

        /*
         * ⭐ "একজন ব্যক্তির টাকা কোন খাতে" — কেউ না বললে "জানি না"।
         *
         * ── ⚠️ কেন কোরে একটা খালি বাস্তবায়ন বাঁধা থাকে ──────────────
         * চুক্তিটা সত্যিকারে পূরণ করে Finance, আর সে নিজের `module.php`-র
         * `bindings`-এ সেটা ঘোষণা করে — ঐ বাঁধন এর **উপরে** বসে।
         * ⛔ কিন্তু Finance বন্ধ থাকতে পারে, আর তখন কনটেইনার চুক্তিটা
         * মেটাতে না পেরে ছুঁড়ে ফেলত: ভাউচারের পর্দা ভাঙত ঠিক সেই
         * নির্ভরতার কারণেই যেটা সরানো হয়েছে, কেবল অন্য চেহারায়।
         *
         * ⓘ এখানে কোনো মডিউলের নাম লেখা নেই — কোর কেবল একটা নিরীহ
         * ডিফল্ট রাখে ([[App\Core\Contracts\KnowsWhereAPersonsMoneyBelongs]])।
         */
        $this->app->bind(KnowsWhereAPersonsMoneyBelongs::class, NobodyKnowsWhereTheMoneyBelongs::class);

        /*
         * ⭐ হাতে লেখা নাম থেকে সারি — কেউ না পারলে "পারি না"।
         *
         * ⓘ উপরেরটার হুবহু একই কারণ: চুক্তিটা পূরণ করে MasterData, আর
         * সে বন্ধ থাকলে কনটেইনার ছুঁড়ে ফেলত — তখন ভাউচারের যাচাইই
         * ভাঙত ([[App\Core\Contracts\TurnsATypedNameIntoAParty]])।
         */
        $this->app->bind(TurnsATypedNameIntoAParty::class, NobodyCanMakeAParty::class);

        /*
         * রপ্তানির সংগ্রাহক — অনুরোধ প্রতি একটা।
         *
         * টেবিল কম্পোনেন্ট সারিগুলো এতে জমা দেয়, আর মিডলওয়্যার সেখান
         * থেকেই ফাইলটা বানায়। দুইজন একই বস্তু না পেলে মিডলওয়্যার সবসময়
         * খালি হাতে ফিরত, আর রপ্তানি নীরবে কাজ করা বন্ধ করে দিত।
         *
         * scoped, singleton নয়: পরের অনুরোধে আগের পর্দার সারিগুলো পড়ে
         * থাকা চলবে না।
         */
        $this->app->scoped(ListExport::class);
        // ⓘ কিউয়ের টুকরো আর তার ভিতরের পাতা একই জনকে চেনে — তাই এক প্রসঙ্গে একটাই
        $this->app->scoped(\App\Core\Services\ExportDesk::class);

        /*
         * ⭐ ছাপার মাপ % — অনুরোধ-প্রতি একটা ([[PrintScale]]): ইঞ্জিন যা বসায়, উত্তরের মাথা আর ছাপার ইতিহাস তা-ই
         * পড়ে। ⚠️ scoped না হলে প্রতিবার নতুন বস্তু, আর বসানো মাপটা হারিয়ে যেত।
         */
        $this->app->scoped(PrintScale::class);

        /*
         * ⭐ লাইসেন্সের কাগজ অনুরোধ-প্রতি একবার পড়া ([[LicensedModules]], ৫ ডিসেম্বর ২০২৬): মেনু প্রতিটা মডিউলে জিজ্ঞেস করে,
         * আর scoped না হলে প্রতিবার ফাইল পড়া + সই যাচাই হত (২৫টা মডিউল = ২৫ বার)।
         */
        $this->app->scoped(LicenceReader::class);

        /*
         * অনুমোদনের ইঞ্জিনও অনুরোধ প্রতি একটা।
         *
         * ছকগুলো ভেতরে জমিয়ে রাখে (একই ছক বিশবার খোঁজা হয় না)। বাঁধন
         * না থাকলে প্রতিটা app(ApprovalEngine::class) নতুন বস্তু বানাত
         * আর জমানোটা বৃথা যেত।
         *
         * scoped, singleton নয়: পরের অনুরোধে আগের ছক ধরে রাখা চলবে না —
         * মালিক ছক বদলালে সেটা সাথে সাথেই কার্যকর হওয়া দরকার।
         */
        $this->app->scoped(ApprovalEngine::class);

        /*
         * ⭐ খোলসের ঘরগুলোর তথ্য — অনুরোধ প্রতি একটা।
         * ── ১৮ সেপ্টেম্বর ২০২৬, নিরীক্ষার ধাপ ৪.২ ────────────────────
         *
         * ⛔ কোম্পানি-সুইচারের কোয়েরি দুইটা ব্লেডের ভিতরে লেখা ছিল, আর
         * কম্পোনেন্টটা **প্রতিটা পাতায়** আঁকা হয়। ⚠️ ধীর পাতার কারণ
         * খুঁজতে কেউ একটা কম্পোনেন্টের `@php` ব্লক খোলে না।
         *
         * scoped, singleton নয়: ⓘ কেউ শাখা যোগ করলে বা কোম্পানি বদলালে
         * পরের পাতাতেই সেটা দেখা যাওয়া দরকার। ⛔ singleton হলে উত্তরটা
         * প্রক্রিয়া বাঁচা পর্যন্ত আটকে থাকত (octane, queue worker), আর
         * *"আমার নতুন শাখা দেখা যাচ্ছে না কেন"* প্রশ্নের উত্তর থাকত না।
         */
        $this->app->scoped(ShellFacts::class);

        /*
         * কে কোন সারি দেখবেন — অনুরোধ প্রতি একটা।
         *
         * ── বাঁধন না থাকলে ক্লাসটা যা প্রতিশ্রুতি দেয় তা করত না ─────
         * `DataScope` নিজের ভেতরে সীমাগুলো জমিয়ে রাখে, কারণ একটা পাতায়
         * বিশটা মডেল কোয়েরি হতে পারে আর প্রতিটাতে জিজ্ঞেস করলে বিশটা
         * একই কোয়েরি যেত।
         *
         * বাঁধন ছাড়া প্রতিটা `app(DataScope::class)` নতুন খালি ক্যাশ
         * বানাত — অর্থাৎ জমানোটা কখনো কাজই করত না, আর `forget()`
         * অন্য একটা বস্তুর ক্যাশ মুছত।
         *
         * ধরা পড়েছে টেস্টে: অনুমতি বসানোর পরেও `allows()` পুরনো উত্তর
         * দিচ্ছিল, কারণ যে বস্তুটা ভুলেছিল সে আর যে উত্তর দিচ্ছিল সে
         * এক ছিল না।
         *
         * scoped, singleton নয়: পরের অনুরোধে আগের ব্যবহারকারীর সীমা
         * ধরে রাখা চলবে না — ওটা ঠিক উল্টো দিকের নিরাপত্তা-ফুটো হত।
         */
        $this->app->scoped(DataScope::class);

        // ⭐ ডিলারের দেয়াল — নিচের গাছটা অনুরোধে একবার গোনা, পরের অনুরোধে নতুন (⛔১৬)
        $this->app->scoped(DealerScope::class);

        /*
         * অনুমতির ব্যতিক্রম — অনুরোধ প্রতি একটা।
         *
         * ⓘ বস্তুটা ভেতরে ব্যতিক্রমগুলো জমিয়ে রাখে, আর সেটাই তার পুরো
         * কাজ ([[PermissionOverrides]])। ⛔ বাঁধন না থাকলে প্রতিটা
         * `app(...)` নতুন খালি স্মৃতি বানাত, আর ১৯২টা কোয়েরি আগের মতোই
         * থাকত — কেবল কোডটা দেখতে সাজানো লাগত।
         *
         * ⚠️ scoped, singleton নয়: পরের অনুরোধে আগের ব্যবহারকারীর
         * ব্যতিক্রম ধরে রাখা মানে সোজা নিরাপত্তা-ফুটো।
         */
        $this->app->scoped(PermissionOverrides::class);

        /*
         * ⭐ একই কারণে ড্রিল-রিজলভারও — ২১ সেপ্টেম্বর ২০২৬।
         *
         * ⓘ [[drill]] কম্পোনেন্ট **প্রতিটা সারিতে** `app(DrillResolver::class)`
         * ডাকে, আর বাঁধন ছাড়া সেটা প্রতিবার একটা নতুন খালি বস্তু বানাত।
         * ⛔ ভিতরে স্মৃতি বসালেও কিছু হত না — স্মৃতিটা জন্মাত আর মরত
         * একই সারিতে।
         *
         * ⚠️ scoped, singleton নয়: রিপোর্টের উৎস-ডকুমেন্টগুলো কোম্পানি-
         * স্কোপে বাছা, আর পরের অনুরোধ অন্য কোম্পানির হতে পারে।
         */
        $this->app->scoped(DrillResolver::class);

        /*
         * ⭐ খাতের কাঁচা জের — একই কারণে scoped।
         *
         * ⓘ [[Account::balanceOn]] প্রতিটা পাতা-খাতে একটা করে যোগফল
         * চালাত (মেপে দেখা: ১৯০ খাতের ছকে ৮১টা কোয়েরি)। ⛔ বাঁধন ছাড়া
         * আগে-তোলা তথ্যটা পরের ডাকে আর থাকত না।
         */
        $this->app->scoped(LedgerBalances::class);

        // ⓘ the chart's code lookups ([[AccountLookups]]) are once per request through their own #[Scoped] mark —
        //   the core names no module (BoundariesTest)

        // ⭐ dashboard figures for five minutes per company, branch and user ([[DashboardFigureCache]], speed work 23 Nov 2026)
        $this->app->scoped(DashboardFigureCache::class);

        // ⭐ a row menu's icons drawn once per page ([[IconMemo]], speed work 23 Nov 2026)
        $this->app->scoped(IconMemo::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        /*
         * ⛔ ঠিকানা https হলে তৈরি করা সব লিংকও https — টানেল/প্রক্সির পেছনে (mgo ডেমো, Cloudflare) Laravel অনুরোধকে http ভাবত,
         *   route() http:// দিত, আর পাতার CSP (connect-src 'self') কাউন্টারের প্রতিটা fetch আটকাত: IMEI খোঁজা, অফার, গিফট কার্ড,
         *   বার্তা (১৮ ডিসেম্বর ২০২৬, s3-এর স্ক্রিনশটে ধরা)। ⓘ লাইভ আগে থেকেই https — সেখানে কিছু বদলায় না।
         */
        if (str_starts_with((string) config('app.url'), 'https://') && ! $this->app->runningUnitTests()) {
            URL::forceScheme('https');
        }

        // ⭐ ভুলের বার্তায় সারির ঘরের নাম আর সারি নম্বর
        \App\Core\Support\NamesTheRowInARefusal::listen();

        // ⭐ কোম্পানির webhook — গ্রাহক, পণ্য, বিল তৈরি হলে (প্ল্যাটফর্ম চালু থাকলে কেবল; ১৬ ডিসেম্বর ২০২৬)
        CompanyHooks::listen();

        /*
         * ⭐ প্ল্যাটফর্মের দরজা (মালিক, ১৩ ডিসেম্বর ২০২৬) — `platform.*` কোনো মডিউলের অনুমতি নয়, Spatie-তে নেই; উত্তর কেবল
         * `users.platform_role` থেকে ([[\App\Core\Platform\PlatformRole]])। ⛔ অনুমতি হলে কোম্পানির super_admin সব পেতেন।
         */
        foreach (array_keys(PlatformRole::ABILITIES) as $platformAbility) {
            Gate::define('platform.'.$platformAbility, fn (User $user): bool => PlatformRole::allows($user, $platformAbility));
        }

        // ⭐ অনুমতি-তালিকা — একই উত্তর, সস্তায় পড়া। ⛔ boot-এই: spatie নিজেরটা boot-এ বাঁধে, register-এ বসালে হারত ([[CheapPermissionRegistrar]])
        $this->app->singleton(PermissionRegistrar::class, CheapPermissionRegistrar::class);

        /*
         * ⭐ প্রতিটা সারির কাজে কোম্পানির দাগ — `abos_company` (অডিট ⛔৯, ৬ অক্টোবর ২০২৬)।
         * ⓘ `failed_jobs`-এ কোম্পানির ঘর নেই; দাগ ছাড়া হিসাবের "পটভূমির কাজ" পাতা সব প্রতিষ্ঠানের ব্যর্থ কাজ, তাদের ভুলের
         * বার্তা আর SQL-এর মানসহ দেখাত ([[FinanceControlController::jobs()]])। দাগ থাকলে পাতা কেবল নিজের কোম্পানিরটা দেখায়।
         */
        Queue::createPayloadUsing(fn () => ['abos_company' => CompanyContext::id()]);

        /*
         * ⓘ A chart, till or ledger write empties the read-only page's memories, and posting busts the dashboard figures —
         *   each model carries that itself ([[EmptiesTheReadWindow]], [[BustsDashboardFigures]]); the core names no module.
         */
        // ⛔ a scheduled job that breaks is told to whoever runs the server, not only written to the log ([[TellWhoRunsTheServer]], 30 Dec 2026)
        Event::listen(\Illuminate\Console\Events\ScheduledTaskFailed::class,
            static fn (\Illuminate\Console\Events\ScheduledTaskFailed $event) => app(\App\Core\Services\TellWhoRunsTheServer::class)->failed($event));

        Event::listen(TransactionRolledBack::class,
            static fn () => DashboardFigureCache::rolledBack());

        // ⭐ a bell item for a user → a silent "notice" push to the user's phones, at most one per 10 s ([[NoticeNudge]]; speed work 23 Nov 2026)
        Notification::created(static fn (Notification $row) => app(NoticeNudge::class)
            ->touch($row->user_id === null ? null : (int) $row->user_id, (string) $row->type));

        /*
         * ⭐ `database` সেশনের `user_id` কেবল কর্মীর — পোর্টালের গ্রাহকের id নয় ([[StaffSessionHandler]],
         * মালিকের সিদ্ধান্ত ১৬, ১৭ অক্টোবর ২০২৬)। ⓘ বাকিটা ফ্রেমওয়ার্কের নিজের `createDatabaseDriver()`-এর মতোই।
         */
        Session::extend('database', fn ($app) => new StaffSessionHandler(
            $app['db']->connection($app['config']->get('session.connection')),
            $app['config']->get('session.table'),
            $app['config']->get('session.lifetime'),
            $app,
        ));

        /*
         * ⭐ সময়-বাঁধা রোল — লগইনের মুহূর্তে মেয়াদ পেরোনো রোল তোলা (রোলের পাতার নমুনা, মালিক "ok", ২০ নভেম্বর ২০২৬)।
         * ⓘ রোজ রাতের `abos:role-terms` কোনো কারণে না চললেও পুরনো রোলে কেউ ঢোকেন না ([[RoleTerms::expireFor()]])।
         */
        Event::listen(Login::class, function (Login $event): void {
            if ($event->user instanceof User) {
                app(RoleTerms::class)->expireFor($event->user);

                /*
                 * ⭐ লগইনের পরে নিজের শাখায় — "সব শাখা" নয় (মালিক, ২২ ডিসেম্বর ২০২৬; SAP/D365/NetSuite/Odoo: প্রত্যেকের নিজের শাখা,
                 *   সব শাখা কেবল নিজে বাছলে)। ⓘ "সব শাখা"-য় লেখা যায় না, তাই ঢুকেই ধূসর বোতাম দেখা যেত। টিক দিলে আগের মতো।
                 */
                $user = $event->user;
                if (! (bool) ($user->start_all_branches ?? false) && (bool) ($user->view_all_branches ?? true) && $user->current_company_id !== null) {
                    try {
                        /*
                         * ⛔ নিজের কোম্পানির ভিতরে — লগইনের মুহূর্তে কোম্পানি তখনো বসেনি, আর সেভের অডিট (`IsAudited`) কোম্পানি ছাড়া
                         *   লেখে না: লাইভে (Managio, পাসকি লগইন, ২৪ ডিসেম্বর ২০২৬) "No company in context" — ধরা পড়ত, কিন্তু মানুষটা
                         *   "সব শাখা"-তেই থেকে যেতেন, নিয়মটা খাটত না (শেষ অডিট)।
                         */
                        CompanyContext::forCompany((int) $user->current_company_id, function () use ($user): void {
                            if ($user->current_branch_id === null) {
                                $user->switchCompany((int) $user->current_company_id);
                            }
                            $user->forceFill(['view_all_branches' => false])->save();
                        });
                    } catch (\Throwable $e) {
                        report($e); // ⓘ শাখা বসানো না গেলে লগইন থামে না — আগের মতো "সব শাখা"
                    }
                }
            }
        });

        /*
         * ⭐ কোন মাপে ছাপা হলো — `X-Print-Scale: 85; auto` ([[PrintScale]], ১ অক্টোবর ২০২৬)।
         * ⓘ এক জায়গায়, তাই কোনো ছাপার কন্ট্রোলার ছুঁতে হয়নি; কাগজে কিছু লেখা হয় না (মালিক: কাগজ পরিষ্কার)।
         */
        Event::listen(RequestHandled::class, function (RequestHandled $event): void {
            $scale = app(PrintScale::class);

            if ($scale->used() !== null) {
                $event->response->headers->set('X-Print-Scale', $scale->used().($scale->wasAuto() ? '; auto' : ''));
            }
        });

        /*
         * ⛔ লগইনের থলে — "IP + টাইপ করা নাম" ধরে, আর গোটা ঠিকানার একটা উঁচু ছাদ
         * (গভীর অডিট ২৯ সেপ্টেম্বর ২০২৬)।
         *
         * ── কী ভাঙা ছিল ──────────────────────────────────────────────────
         * দরজায় ছিল `throttle:10,1`, নাম ছাড়া। ⚠️ Laravel লগইন-না-করা অনুরোধের
         * চাবি বানায় `ডোমেইন|IP` দিয়ে, তাই ওয়েবের লগইন, ফোনের লগইন, রিসেট আর
         * ফোনের "আমি কি পুরনো?" এক থলেতে গোনা হত — মিনিটে দশ, সফলসহ। দোকানের
         * সবাই এক wifi-তে; সকালে দশজন ঢুকলে এগারোতম জন সঠিক পাসওয়ার্ডেও ৪২৯
         * পেতেন (লাইভে মাপা, আর OneShopSharesOneAddressTest-এ ধরা)।
         *
         * ⓘ এক নামে আন্দাজ করা এখনো থামে: নাম+IP-এ মিনিটে দশ, আর তার উপরে
         * [[LoginLock]] — আটটা ভুলে পনেরো মিনিট। ছাদটা (১২০) কেবল এক জায়গা
         * থেকে বহু নাম ঘুরিয়ে চেষ্টার জন্য।
         */
        /*
         * ⛔ ফোনের দরজার থলে — জনপ্রতি মিনিটে ৩০০ (পুরো ERP অডিট, ৬ অক্টোবর ২০২৬, ফোন ⓘ১৯: লগইনের পরের দরজায় কোনো সীমা
         * ছিল না)। ⓘ টোকেনের মালিক ধরে, IP নয় — দোকানের সবাই এক wifi-তে ([[OneShopSharesOneAddressTest]]); তাই throttle
         * বসে `auth:sanctum`-এর পরে। ফোনের হোম একসাথে দশ-বারোটা ডাকে, সিঙ্ক তার উপরে — ৩০০ সাধারণ ব্যবহারে কখনো ছোঁয় না,
         * কেবল চুরি যাওয়া টোকেনের ঝড় থামায়। সব ফোন-গ্রুপ এক থলেতে: দরজা বদলে সীমা এড়ানো যায় না।
         */
        RateLimiter::for('app', fn ($request) => Limit::perMinute(300)->by('app|'.($request->user()?->getAuthIdentifier() ?? $request->ip())));

        /*
         * ⛔ নবায়ন প্রতি টোকেনে (হেডার বা শরীরের) — ৩০/মিনিট; আর IP-তে ৩০০, যাতে ভুয়া টোকেন ঘুরিয়ে চাপ দেওয়া না যায়
         * (Api/Sync নিরীক্ষা, ১৪ অক্টোবর ২০২৬)। ⓘ আগে কেবল IP ধরে ৩০ — একই NAT-এর সব ফোন একটা থলেতে।
         */
        RateLimiter::for('refresh', function ($request) {
            $token = $request->bearerToken() ?: (is_string($request->input('refreshToken')) ? $request->input('refreshToken') : '');

            return [
                Limit::perMinute(30)->by('refresh|'.($token !== '' ? sha1($token) : $request->ip())),
                Limit::perMinute(300)->by('refresh-ip|'.$request->ip()),
            ];
        });

        RateLimiter::for('login', fn ($request) => [
            // ⛔ তালার একই রূপ — নম্বর অন্যভাবে লিখে নতুন থলে নয় ([[LoginLock::canonical()]], ১৪ অক্টোবর ২০২৬)
            Limit::perMinute(10)->by('name|'.$request->ip().'|'.LoginLock::canonical(PhoneInput::posted($request, 'identifier'))),
            Limit::perMinute(120)->by('address|'.$request->ip()),
        ]);

        /*
         * ⭐ খোলা দোকানের চেকআউট (ডিজিটাল কমার্স D2-২, ১৮ ডিসেম্বর ২০২৬) — লগইন নেই, তাই ফোন আর IP দুটোই ধরে:
         * একই ফোনে মিনিটে ৩, একই ঠিকানা থেকে মিনিটে ১০ আর ঘণ্টায় ৬০। ⓘ ভুয়া অর্ডারে মাল আটকে রাখা (stock hold) থামায়।
         */
        RateLimiter::for('commerce-checkout', fn ($request) => [
            Limit::perMinute(3)->by('cc-phone|'.DuplicateGuard::normalisePhone(PhoneInput::posted($request, 'phone'))),
            Limit::perMinute(10)->by('cc-ip|'.$request->ip()),
            Limit::perHour(60)->by('cc-ip-h|'.$request->ip()),
        ]);

        /*
          * নতুন ঘর $fillable-এ না বসালে চুপ করে হারিয়ে যায় — আর নয়।
          *
          * ── কেন এটা এখানে বসল ─────────────────────────────────────────
          * এই ভুলটা তিনবার হয়েছে: batch_id, idempotency_key, parked_at।
          * প্রতিবার মাইগ্রেশন হয়েছে, সার্ভিস ঘরটা পাঠিয়েছে, কোথাও কোনো
          * ভুলের বার্তা আসেনি — শুধু ঘরটা খালি থেকে গেছে। ব্যাচের বেলায়
          * মজুদ শূন্য দেখিয়েছে, আর চাবির বেলায় একই বিল দুইবার বসেছে।
          *
          * Eloquent-এর নিয়ম হলো, $fillable-এ না থাকা চাবি নীরবে ফেলে
          * দেওয়া। এই সুইচটা সেই নীরবতা তুলে দেয়: তখন ওটা ব্যতিক্রম হয়ে
          * পরীক্ষায় ধরা পড়ে, চালু ব্যবসার খাতায় নয়।
          *
          * ── কেন কেবল local আর testing ────────────────────────────────
          * চালু সার্ভারে এটা চালু থাকলে একটা ভুলে-পাঠানো বাড়তি চাবি
          * পুরো পাতাটা ভেঙে দিত — যেখানে আগে কেবল ওই ঘরটা বাদ পড়ত।
          * ভুল ধরার জায়গা উন্নয়ন আর পরীক্ষা, ক্রেতার সামনে নয়।
          */
        Model::preventSilentlyDiscardingAttributes(
            $this->app->environment(['local', 'testing']),
        );

        /*
         * সম্পর্ক আগে থেকে না আনলে উন্নয়নে চিৎকার করে — N+1 ধরার একমাত্র উপায়।
         *
         * ── কেন এটা লাগল, ৩১ আগস্ট ২০২৬ ──────────────────────────────
         * কোডবেসে `with()` তিনশোর বেশি বার আছে, অর্থাৎ সচেতনতা আছে।
         * কিন্তু একটা ভুলে যাওয়া `with()` কোনো পরীক্ষা লাল করত না —
         * পাতাটা ঠিকই খুলত, শুধু পঞ্চাশ সারির তালিকায় একান্নটা কোয়েরি
         * যেত। ডেমো ডেটায় ওটা চোখে পড়ে না; দুই বছরের ডেটায় পড়ে।
         *
         * ── কেন শুধু local, testing নয় (এখনো) ───────────────────────
         * চালু করলে যেখানেই একটা সম্পর্ক আলগা আসছে সেখানেই ব্যতিক্রম।
         * ওটা উন্নয়নে ঠিক, কিন্তু পরীক্ষায় চালু করার আগে পুরো স্যুটটা
         * একবার শান্ত মেশিনে চালিয়ে দেখা দরকার — নাহলে একটা ভালো
         * পাহারা বসাতে গিয়ে বহু পরীক্ষা একসাথে লাল হয়ে যেত, আর কোনটা
         * আসল সমস্যা তা আলাদা করা যেত না।
         *
         * পুরো স্যুট সবুজ দেখার দিন `'testing'` যোগ করতে হবে; তার আগে নয়।
         *
         * চালু সার্ভারে কখনোই নয় — ওখানে একটা আলগা সম্পর্ক পাতা ভাঙার
         * চেয়ে ধীর পাতা অনেক ভালো।
         */
        Model::preventLazyLoading($this->app->environment('local'));

        /*
         * প্রতিটা নতুন টেবিলে বাইরের কী — এক লাইনে।
         *
         * ম্যাক্রো হিসেবে রাখার কারণ: হাতে `char('public_id', 36)->unique()`
         * লিখতে বললে একদিন কেউ ভুলে যেত, আর ভোলা কলামটা কোনো ভুল দেখাত
         * না — শুধু ওই টেবিলটা API-তে অদৃশ্য থেকে যেত। PublicIdTest
         * পাহারা দেয়, তবু ভোলার সুযোগ না রাখাই ভালো।
         */
        Blueprint::macro('publicId', function (): void {
            /** @var Blueprint $this */
            $this->char('public_id', 36)->nullable()->unique();
        });

        /*
         * শেষ মালিক মোছা যাবে না — ১৩ সেপ্টেম্বর ২০২৬।
         *
         * ── কেন এমন একটা পথ পাহারা দেওয়া যেটা আজ নেই ─────────────────
         * ⓘ আজ ব্যবহারকারী মোছার কোনো উপায়ই নেই: `users` রুটে `destroy`
         * নেই, আর রুট ফাইলের মন্তব্যে কারণও লেখা — মুছে ফেললে প্রতিটা
         * বিল আর অডিট সারিতে "কে করেছিল" প্রশ্নের উত্তর হারায়।
         *
         * ⚠️ কিন্তু নিয়মটা ভবিষ্যতের কারো **মনে রাখার উপর** ছেড়ে দেওয়া
         * যায় না। যেদিন কেউ একটা `destroy` বসাবেন, সেদিন তাঁর মাথায়
         * "শেষ মালিক" প্রশ্নটা না-ও আসতে পারে — আর ভুলটা ধরা পড়ত ঠিক
         * একবার, যখন আর কেউ ঢুকতে পারতেন না।
         *
         * ── কেন মডেলে নয়, এখানে ──────────────────────────────────────
         * `User` মডেলে `booted()` বসানোই স্বাভাবিক জায়গা হত, কিন্তু
         * ফাইলটা এই মুহূর্তে অন্য একটা কাজের হাতে (পাসওয়ার্ড রিসেট)।
         * ⓘ একই ফাইলে দুই হাত পড়লে যা হয় তা আজ একবার দেখা হয়ে গেছে,
         * তাই নিবন্ধনটা এখানে — আচরণ একই, আর সংঘাত শূন্য।
         *
         * ⓘ সফট-ডিলিটেও খাটে: `deleting` দুই ক্ষেত্রেই চলে, আর সফট-
         * ডিলিট করা মালিকও ঢুকতে পারেন না — অর্থাৎ ফলটা একই দরজা-বন্ধ।
         *
         * ⚠️ প্রশ্নটা ইচ্ছাকৃতভাবে "চলতি কোম্পানিতে কী হবে" নয় — মোছা
         * সব কোম্পানি থেকে একসাথে সরায়, আর ঘটে প্রায়ই এমন জায়গা থেকে
         * যেখানে কোম্পানির প্রসঙ্গই বসানো নেই। প্রসঙ্গ ধরে জিজ্ঞেস করলে
         * উত্তর হত `null`, আর পাহারাটা নীরবে পাশ করত।
         */
        User::deleting(function (User $user): void {
            app(Ownership::class)->assertNoCompanyLosesItsOwner($user);
        });

        /*
         * ⛔ `@csrf` এখন দুইটা ঘর বসায় — ১৩ সেপ্টেম্বর ২০২৬।
         *
         * ══ ⚠️ আগে এইটুকু পড়ুন, নাহলে ভুল বোঝাবুঝি হবে ══════════════
         * **Laravel-এর `_token` ঘরটা অক্ষত।** নিচের নির্দেশিকা
         * ফ্রেমওয়ার্কের নিজের `csrf_field()` **ডাকে**, তারপর তার পাশে
         * নিজের একটা ঘর যোগ করে। ⓘ অর্থাৎ এটা কেড়ে নেয় না, **বাড়ায়**
         * — CSRF পাহারা আগের মতোই, হুবহু।
         * ═════════════════════════════════════════════════════════════
         *
         * ── কী ঘটেছিল ───────────────────────────────────────────────
         * মালিক মূলধনের ফর্মে Save-এ দুইবার ক্লিক করেছেন, আর দুইটা সারি
         * বসেছে — ২৫,০০,০০০ টাকা দুইবার।
         *
         * ── ⭐ কেন নোঙরটা `@csrf`, আর নতুন একটা নির্দেশিকা নয় ────────
         * মেপে দেখা: **১৪৭টা POST ফর্মের ১৪৭টাতেই `@csrf` আছে**, আর
         * `fetch`/`axios` দিয়ে একটাও POST নেই। অর্থাৎ প্রতিটা জমা এই
         * একটা নির্দেশিকার মধ্য দিয়ে যায় — একটা নিখুঁত সর্বজনীন নোঙর।
         *
         * ⛔ `@formOnce` নামে নতুন কিছু বানালে ১৪৭টা ফাইলে হাতে বসাতে
         * হত, আর [[App\Core\...]] নয় — `button.blade.php`-এর মন্তব্যেই
         * এই প্রশ্নের উত্তর লেখা আছে: *"হাতে একটা চিহ্ন বসানো যেত, আর
         * তার তিনটা ফল হত: কেউ ভুলত, কেউ ভুল বোতামে বসাত, আর নতুন
         * পর্দায় কেউ মনে রাখত না।"* ⚠️ আজ ১৪৭টা সঠিক হত, ১৪৮তমটা নয় —
         * আর সেটা কেউ জানত না, কারণ পর্দাটা কাজ করত, শুধু পাহারা থাকত
         * না। নীরব ফাঁক।
         *
         * ── ⚠️ কেন এটা বিস্ময়কর, আর বিস্ময়টা কীভাবে ঢাকা হলো ─────────
         * ফ্রেমওয়ার্কের নির্দেশিকা নতুন করে সংজ্ঞায়িত করা পরের পাঠকের
         * জন্য অপ্রত্যাশিত — সে `@csrf` পড়ে ধরে নেবে ওটা Laravel যা করে
         * ঠিক তাই করে। ⓘ তাই তিনটা জিনিস:
         *   ১. উপরের বাক্সটা — `_token` অক্ষত, এক নজরে বোঝা যায়
         *   ২. [[EveryFormCarriesItsOwnTokenTest]] — প্রতিটা POST ফর্ম
         *      সত্যিই দুইটা ঘর পাচ্ছে কি না গুনে দেখে, আর **ফর্মের
         *      সংখ্যাটাও গোনে**, যাতে শূন্য পেয়ে সবুজ থাকতে না পারে
         *   ৩. নিচের এক লাইনেই `csrf_field()` চোখে পড়ে
         *
         * ⭐ কেউ এই override তুলে দিলে সুইট লাল হয় — যাচাই করে দেখা।
         */
        /*
         * ⛔ আর তৃতীয় ঘর `_branch` — পাতা যে শাখায় আঁকা তার ছাপ (RCV-0143 / মালিক: "কোনোভাবেই অন্য শাখায় নয়",
         * ec, ১৯ অক্টোবর ২০২৬; [[FormBranchPin]], [[KeepsAFormInItsOwnBranch]])। একই নোঙর, একই যুক্তি।
         */
        Blade::directive('csrf', fn (): string => '<?php echo csrf_field(), '
            .'app('.FormIsNotSubmittedTwice::class.'::class)->field(), '
            .'app('.FormBranchPin::class.'::class)->field(); ?>');

        /*
         * ⭐ `@nonce` — ইনলাইন `<script>` ও `<style>` ব্লকের ছাড়পত্র।
         *
         * পুরো অ্যাট্রিবিউটটাই বসায় (`nonce="..."`), শুধু মানটা নয়।
         * ⓘ কারণ অর্ধেক বসালে ভুলটা সহজ হত — কেউ কোট দিতে ভুলতেন, আর
         * তখন চিহ্নটা কেটে যেত প্রথম স্পেসেই, ব্লকটা নীরবে বন্ধ হত।
         *
         * ব্যবহার: `<script @nonce>` — আর কিছু নয়।
         *
         * ⚠️ মানটা `e()`-তে দিয়ে নয়, কারণ ওটা base64, আর base64-এ
         * HTML-এর বিপজ্জনক অক্ষর নেই। তবু কোটের ভিতরেই থাকে।
         *
         * ⛔ নতুন ইনলাইন ব্লকে এটা বসাতে ভুললে ব্লকটা **চলবেই না**, আর
         * কনসোলে CSP-র অভিযোগ আসবে — নীরব নয়, জোরে। তার উপরেও
         * [[EveryInlineScriptCarriesItsNonceTest]] গুনে দেখে।
         */
        Blade::directive('nonce', fn (): string => '<?php echo \'nonce="\', '
            .Csp::class.'::nonce(), \'"\'; ?>');

        /*
         * ⭐ `@js` — Laravel-এর নয়, CSP-Alpine যা পড়তে পারে সেটা।
         *
         * ⚠️ `@csrf`-এর মতোই ফ্রেমওয়ার্কের নির্দেশিকা বদলানো, আর কারণটাও
         * একই: ১০২ জায়গায় `@js` বসে আছে, আর নতুন নাম দিলে ১০৩তমটা কেউ
         * পুরনো নামেই লিখতেন — পর্দা চলত, কেবল বাংলা লেখাগুলো `u09ac`
         * হয়ে যেত। ⓘ কী বদলায় আর কেন, [[AlpineLiteral]]-এ।
         */
        Blade::directive('js', fn (string $expression): string => '<?php echo '
            .AlpineLiteral::class.'::from('.$expression.'); ?>');
    }
}
