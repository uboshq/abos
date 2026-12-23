<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Core\Engines\Sync\SyncService;
use App\Core\Security\CredentialCheck;
use App\Core\Security\LoginLock;
use App\Core\Security\MfaCodeRequired;
use App\Core\Security\MfaService;
use App\Core\Security\PasskeyRefused;
use App\Core\Security\PasskeyService;
use App\Core\Security\SingleSignOn;
use App\Core\Services\LoginJournal;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RefuseInactiveAccounts;
use App\Http\Middleware\SuperAdminMustHaveTwoSteps;
use App\Models\LoginAttempt;
use App\Models\SyncDevice;
use App\Models\User;
use App\Models\UserSsoLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * ফোনের ঢোকা ও বেরোনো — টোকেনে, সেশনে নয়।
 *
 * ── কেন যাচাইটা এখানে লেখা নেই ──────────────────────────────────────
 * পুরোটাই [[CredentialCheck]]-এ, আর ওয়েবের দরজাও ঠিক সেটাই ডাকে। এখানে
 * নকল করলে **তালা, throttle আর `login_history` তিনটাই কেবল ওয়েবের
 * দরজায় থাকত** — অর্থাৎ আক্রমণকারী শুধু প্রথম দরজাটা ব্যবহার করা বন্ধ
 * করে দিতেন। দুইটার একটাতে তালা মানে তালা নেই।
 *
 * ── কেন দুইটা টোকেন, একটা নয় ───────────────────────────────────────
 * একটা লম্বা-মেয়াদি টোকেন সহজ, কিন্তু সেটা ফোনে মাসের পর মাস বসে
 * থাকে আর প্রতিটা অনুরোধে যায়। চুরি গেলে মেয়াদ শেষ না হওয়া পর্যন্ত
 * খোলা।
 *
 * তাই ছোট মেয়াদের **access** টোকেন যায় প্রতিটা অনুরোধে, আর লম্বা
 * মেয়াদের **refresh** টোকেন যায় কেবল নবায়নের সময় — দিনে কয়েকবার।
 * চুরির জানালাটা ৩০ মিনিট, চিরকাল নয়।
 *
 * ── ⚠️ ability কেন অপরিহার্য ───────────────────────────────────────
 * `auth:sanctum` **যেকোনো** বৈধ টোকেন মেনে নেয় — refresh টোকেনও।
 * সেটা না আটকালে চুরি যাওয়া refresh টোকেন দিয়েই সরাসরি সিঙ্কের
 * সব দরজা খোলা যেত, আর নবায়নের পুরো ব্যবস্থাটা অর্থহীন হত।
 *
 * তাই সিঙ্কের রুটগুলো `abilities:sync` চায়, আর নবায়নের রুটটা
 * `abilities:refresh`। **দুইটা টোকেন, দুইটা আলাদা কাজ, কোনোটাই
 * অন্যটার কাজ করতে পারে না।**
 */
class AuthController extends Controller
{
    /** প্রতিটা অনুরোধে যায় — তাই ছোট। */
    private const ACCESS_MINUTES = 30;

    /**
     * কেবল নবায়নে যায় — তাই লম্বা, কিন্তু অসীম নয়।
     *
     * ⭐ ৩০ → ৩৬৫ দিন, আর প্রতিটা নবায়নে আবার পুরো মেয়াদ (sliding) — মালিক, ২০ নভেম্বর ২০২৬: "৩০ দিন না খুললেও লগআউট নয়"। আগে ৩০ দিন
     * অ্যাপ না খুললে (আর পেছনের কাজ ফোন বন্ধ রাখলে) পরের খোলায় লগইনের পর্দা। ⓘ চুরির পাহারা মেয়াদে নয়: ঘোরানো, পুনঃব্যবহার ধরা, আর
     * চারটা বাতিলের দরজা (বের হওয়া, "আমার ফোনগুলো" থেকে বাদ, পাসওয়ার্ড বদল, প্রশাসক বন্ধ) — সব আগের মতো।
     */
    private const REFRESH_DAYS = 365;

    public const ACCESS = 'sync';

    /*
     * অ্যাপের নিজের দরজা — সিঙ্ক নয়।
     *
     * ── কেন `sync` চাবিটা এখানে ব্যবহার করা হয়নি ────────────────────
     * `/me` কোনো ব্যবসার ডেটা আনে না; সে কেবল বলে **"তুমি কে, তুমি কী
     * দেখবে"**। ওটাকে `abilities:sync` দাবি করালে আজ কাজ করত, কিন্তু
     * কাল অ্যাপের প্রতিটা নতুন দরজা (মেনু, প্রোফাইল, বিজ্ঞপ্তি) একই
     * ভুল নামে বসত — আর তখন `sync` নামটার আর কোনো মানে থাকত না।
     *
     * ⓘ নামটা বদলানো সস্তা ছিল, তাই বদলানো হয়েছে: মেপে দেখা গেছে
     * `ACCESS` ধ্রুবকটা মাত্র দুই জায়গায় (এখানে আর `routes/api.php`),
     * টেস্টে বা ফোনের কোডে কোথাও হাতে লেখা নেই।
     *
     * ⚠️ দুইটাই access টোকেনে বসে, refresh টোকেনে নয় — তাই চুরি যাওয়া
     * একটা refresh টোকেন দিয়ে অ্যাপের দরজাও খোলা যায় না।
     */
    public const APP = 'app';

    public const REFRESH = 'refresh';

    public function __construct(
        private readonly CredentialCheck $credentials,
        private readonly SyncService $sync,
        private readonly MfaService $mfa,
    ) {}

    /**
     * `POST /auth/login`
     *
     * ⚠️ রুটে `throttle` বসানো আছে, আর সেটা এখানে সরানো যায় না —
     * throttle রুটের জিনিস। ওয়েবের দরজায় `throttle:10,1`; এই দরজাটা
     * তার চেয়ে ঢিলা হলে আক্রমণকারী শুধু এটাই ব্যবহার করতেন।
     */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:191'],
            'password' => ['required', 'string'],
            'code' => ['nullable', 'string', 'max:16'],
            'deviceId' => ['required', 'string', 'max:64'],
            'appVersion' => ['nullable', 'string', 'max:32'],
            'platform' => ['nullable', 'string', 'max:32'],
        ]);

        try {
            $user = $this->credentials->verify(
                $data['identifier'],
                $data['password'],
                $data['code'] ?? null,
            );
        } catch (MfaCodeRequired $needsCode) {
            /*
             * ৪০৯, ৪২২ নয় — অনুরোধটা ভুল ছিল না, **অসম্পূর্ণ** ছিল।
             *
             * `needsCode` পতাকাটা দিয়ে অ্যাপ কোডের পর্দাটা খোলে। বার্তার
             * লেখা পড়ে সিদ্ধান্ত নিলে অনুবাদ বদলানোর দিন পর্দাটা নীরবে
             * ভেঙে যেত।
             */
            return response()->json([
                'needsCode' => true,
                'codeWasWrong' => $needsCode->wasWrong,
                'message' => $needsCode->getMessage(),
            ], 409);
        }

        return $this->signIn($user, null, $data, $data['identifier']);
    }

    /**
     * `POST /auth/sso` — ⭐ ফোনের অ্যাপে Google / Microsoft / অফিসের SSO-র শেষ ধাপ (RFC 8252; [[SingleSignOn::APP]])।
     *
     * অ্যাপ ফোনের browser-এ যাত্রা শুরু করেছিল নিজের S256 challenge দিয়ে; provider থেকে ফিরে টিকিট এল অ্যাপের scheme-এ।
     * এখন অ্যাপ দেয় টিকিট + নিজের verifier + একই ফোন। ⛔ পাহারা ব্রাউজারের SSO-র সমান: জোড়া কেবল (কোম্পানি, provider,
     * issuer, subject); বন্ধ অ্যাকাউন্ট, কোম্পানিতে নেই বা উপায় বন্ধ — একই "off"; তালা পড়া নাম খোলে না; দুই ধাপ চালু
     * থাকলে কোড — ⛔ টিকিট খরচ হয় কোড মেলার **পরে** (ভুল কোডে টিকিট অক্ষত, পাঁচ মিনিট পর্যন্ত)।
     */
    public function sso(Request $request, SingleSignOn $sso, LoginLock $lock, LoginJournal $journal): JsonResponse
    {
        $data = $request->validate([
            'ticket' => ['required', 'string', 'max:64'],
            'verifier' => ['required', 'string', 'min:43', 'max:128'],
            'code' => ['nullable', 'string', 'max:16'],
            'deviceId' => ['required', 'string', 'max:64'],
            'appVersion' => ['nullable', 'string', 'max:32'],
            'platform' => ['nullable', 'string', 'max:32'],
        ]);

        $found = $sso->peekForApp($data['ticket'], $data['verifier'], $data['deviceId']);

        if ($found === null) {
            return response()->json(['reason' => 'expired', 'message' => __('auth.sso.expired', ['provider' => __('auth.sso.name.any')])], 401);
        }

        $company = $found['company'];
        // ⛔ মানুষটাকে তোলা হয় কেবল এই কোম্পানির সদস্যদের মধ্যে থেকে ([[EveryUserListAsksWhichCompanyTest]])
        $user = User::query()->whereHas('companies', fn ($q) => $q->whereKey($company))->find($found['user']);
        $provider = (string) UserSsoLink::query()->where('company_id', $company)->whereKey($found['link'])->value('provider');
        $name = $provider === '' ? __('auth.sso.name.any') : __('auth.sso.name.'.$provider);

        if ($user === null || ! $user->is_active || ! $user->canAccessCompany($company) || ! $sso->stillOffered($company, $found['link'])) {
            $journal->failed(($provider ?: 'sso').':'.($user?->login_id ?: $user?->email ?: 'unknown'), $user, LoginAttempt::SSO_OFF);

            return response()->json(['reason' => 'off', 'message' => __('auth.sso.off', ['provider' => $name])], 403);
        }

        $lockName = (string) ($user->login_id ?: $user->email);
        $journalName = $provider.':'.$lockName;

        if (($minutes = $lock->locked($lockName)) !== null) {
            $journal->failed($journalName, $user, LoginAttempt::LOCKED);

            return response()->json(['reason' => 'locked', 'message' => __('auth.locked', ['minutes' => $minutes])], 423);
        }

        if ($this->mfa->isOn($user)) {
            try {
                // ⓘ তালা নামের উপর, দরজার নয় — ব্রাউজারের SSO-র কোডের একই নাম ([[LoginController::code()]])
                $this->credentials->secondStep($user, $lockName, (string) ($data['code'] ?? ''));
            } catch (MfaCodeRequired $needsCode) {
                // ⓘ পাসওয়ার্ডের দরজার একই উত্তর — অ্যাপ কোডের পর্দা খোলে; টিকিট অক্ষত
                return response()->json([
                    'needsCode' => true,
                    'codeWasWrong' => $needsCode->wasWrong,
                    'message' => $needsCode->getMessage(),
                ], 409);
            } catch (ValidationException $e) {
                return response()->json(['reason' => 'locked', 'message' => collect($e->errors())->flatten()->first()], 423);
            }
        }

        if (! $sso->spend($data['ticket'], $company, forApp: true)) {
            return response()->json(['reason' => 'expired', 'message' => __('auth.sso.expired', ['provider' => $name])], 401);
        }

        return $this->signIn($user, $company, $data, $journalName);
    }

    /**
     * ⭐ ফোনের আঙুলের ছাপ (Android passkey) — প্রশ্ন (ফোনের অ্যাপ, ৯ ডিসেম্বর ২০২৬; ওয়েবের [[PasskeyService]], প্রশ্ন session-এর
     * বদলে এককালীন প্রশ্ন-আইডিতে, ১২০ সেকেন্ড)। নাম চায় না — ফোন নিজেই দেখায় এই ঠিকানার কোন চাবি তার কাছে আছে।
     */
    public function passkeyOptions(Request $request, PasskeyService $passkeys): JsonResponse
    {
        return response()->json($passkeys->appLoginOptions($request));
    }

    /**
     * ⭐ আঙুলের ছাপের উত্তর → টোকেন। ওয়েবের passkey-র নিয়ম: আলাদা ৬ অঙ্ক নয় (চাবি নিজেই দুই ধাপ — ফোন + আঙুল, UV
     * বাধ্যতামূলক); বন্ধ অ্যাকাউন্ট বা কোম্পানির বন্ধ নীতি খোলে না; না মিললে একটাই কথা, কারণ খাতায় (লগে)।
     * ⛔ origin কেবল এই অ্যাপের সইয়ের ছাপ (`android:apk-key-hash:…`) — ওয়েবের পাতার উত্তর এখানে খাটে না।
     */
    public function passkey(Request $request, PasskeyService $passkeys): JsonResponse
    {
        $data = $request->validate([
            'challengeId' => ['required', 'string', 'max:64'],
            'credential' => ['required', 'array'],
            'deviceId' => ['required', 'string', 'max:64'],
            'appVersion' => ['nullable', 'string', 'max:32'],
            'platform' => ['nullable', 'string', 'max:32'],
        ]);

        try {
            $user = $passkeys->appLogin($request, $data['challengeId'], (array) $data['credential']);
        } catch (PasskeyRefused $refused) {
            Log::info('app passkey sign-in refused', ['reason' => $refused->reason, 'ip' => $request->ip()]);

            return response()->json(['reason' => 'passkey', 'message' => __('auth.card.passkey_failed')], 401);
        }

        $name = (string) ($user->login_id ?: ($user->email ?: $user->name));

        return $this->signIn($user, null, $data, 'passkey:'.$name);
    }

    /**
     * ⭐ পরিচয় প্রমাণিত — পাসওয়ার্ড ([[login()]]) বা Google/Microsoft/SSO ([[sso()]]); এখান থেকে দুই পথ এক: কোম্পানির প্রসঙ্গ,
     * বাধ্যতামূলক দুই ধাপ, ফোনের সারি, খাতা আর টোকেন। ⛔ দুই দরজা দুই রকম হলে দুর্বলটা দিয়েই সবাই ঢুকত।
     *
     * @param  array{deviceId: string, appVersion?: string|null, platform?: string|null}  $data
     */
    private function signIn(User $user, ?int $preferred, array $data, string $journalName): JsonResponse
    {
        /*
         * ⚠️ ঢোকার সাথে সাথেই কোম্পানির প্রসঙ্গ — টোকেন বানানোর আগেই।
         *
         * [[SyncService::register()]] `sync_devices`-এ লেখে, আর ওই
         * মডেলটা `BelongsToCompany`। প্রসঙ্গ ছাড়া লিখতে গেলে সেটা
         * ব্যতিক্রম ছুঁড়ত — যা ঠিকই করত, কিন্তু লগইনটা ৫০০ হয়ে যেত।
         *
         * ওয়েবে এই কাজটা করে `ResolveCompanyContext` মিডলওয়্যার, কিন্তু
         * সেটা `auth:sanctum`-এর পরে চলে — আর এই রুটে লগইনের আগে কোনো
         * টোকেনই নেই।
         */
        /*
         * ⛔ `current_company_id` খালি হতে পারে, আর তখন এটা ৫০০ দিত।
         *
         * ── কী ঘটেছিল, ১৩ সেপ্টেম্বর ২০২৬ ────────────────────────────
         * লাইভে প্রথম বিক্রয়কর্মীর অ্যাকাউন্ট বানিয়ে অ্যাপ থেকে ঢুকতে
         * গিয়ে:
         *
         *     SQLSTATE[23000]: Column 'company_id' cannot be null
         *     (insert into `sync_devices` …)
         *
         * ঘরটা খালি থাকে **যতক্ষণ না কেউ একবার কোম্পানি বাছেন**, আর
         * সেটা ঘটে ওয়েবে ঢোকার সময়। ⚠️ অর্থাৎ যে কর্মী কোনোদিন ওয়েবে
         * ঢোকেননি — মাঠের বিক্রয়কর্মী, ঠিক যাঁর জন্য অ্যাপটা — তিনি
         * **প্রথম লগইনেই ৫০০** পেতেন, আর বার্তায় কোনো কারণ থাকত না।
         *
         * ⭐ ওয়েবে এই পতনের পথটা আগে থেকেই আছে
         * ([[ResolveCompanyContext]]): খালি হলে মিডলওয়্যার ব্যবহারকারীর
         * প্রথম কোম্পানিটা বেছে নেয়, আর মন্তব্যেও লেখা "প্রথমবার লগইন"।
         * ⛔ API-তে ওই পথটা ছিল না — একই প্রশ্ন, দুই জায়গায় দুই উত্তর,
         * যা আজকের গোটা দিনের রোগ।
         *
         * ⓘ `switchCompany()` ডাকা হয় যাতে পছন্দটা **সারিতে বসে যায়** —
         * নাহলে প্রতিবার লগইনে আবার বাছতে হত, আর ওয়েব ও অ্যাপ দুই
         * কোম্পানিতে বসে থাকতে পারত।
         */
        $companyId = $preferred ?? $user->current_company_id;

        if ($companyId === null || ! $user->canAccessCompany($companyId)) {
            $companyId = $user->companies()->where('companies.is_active', true)->orderBy('companies.id')->value('companies.id');

            if ($companyId === null) {
                /*
                 * কোনো কোম্পানিতেই নেই — পরিচয় ঠিক, কিন্তু কাজ করার
                 * জায়গা নেই। ⓘ ৪০৩, ৫০০ নয়: অনুরোধটা ভুল ছিল না, আর
                 * বার্তাটা পড়ে ব্যবস্থাপক বুঝবেন কী করতে হবে।
                 */
                return response()->json([
                    'message' => __('auth.no_company'),
                ], 403);
            }

            $user->switchCompany($companyId);
            $user->refresh();
        } elseif ((int) $user->current_company_id !== (int) $companyId) {
            // ⓘ SSO-র কোম্পানি — যে কোম্পানির অ্যাপ দিয়ে পরিচয় প্রমাণ হলো, ফোন সেখানেই বসে ([[sso()]])
            $user->switchCompany((int) $companyId);
            $user->refresh();
        }

        CompanyContext::set($companyId, $user->current_branch_id);

        /*
         * ⛔ যাঁর দুই ধাপ বাধ্যতামূলক অথচ বসানো নেই, ফোন তাঁকে ঢোকায় না — পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬।
         *
         * ⓘ ওয়েবে [[SuperAdminMustHaveTwoSteps]] তাঁকে বসানোর পর্দায়
         * আটকে রাখে, কিন্তু ঐ মিডলওয়্যার কেবল web গ্রুপে। ⚠️ [[CredentialCheck]]
         * দেখে কেবল "চালু আছে কি না" — তাই চালু না করা সুপার অ্যাডমিন
         * ফোন দিয়ে কেবল পাসওয়ার্ডেই পুরো টোকেন পেয়ে যেতেন, আর
         * বাধ্যতামূলক তালাটা দ্বিতীয় দরজায় ঐচ্ছিক হয়ে যেত।
         * ⓘ বসানোর পর্দা ফোনে নেই, তাই উত্তরটা: আগে ওয়েবে বসান। বসানো
         * থাকলে কোডটা উপরের যাচাই-ই চায়।
         *
         * ⚠️ কোম্পানির প্রসঙ্গ বসার **পরে**, আগে নয়: রোলগুলো কোম্পানি-ভিত্তিক
         * (Spatie teams), তাই প্রসঙ্গ ছাড়া `hasRole()` সুপার অ্যাডমিনকেও
         * "না" বলত আর তালাটা নীরবে খোলা থাকত — পরীক্ষা ঠিক এটাই ধরেছিল।
         */
        if ($this->twoStepMissing($user)) {
            return response()->json(['message' => __('auth.two_step_set_up_on_web_first')], 403);
        }

        $device = $this->sync->register(
            $user,
            $data['deviceId'],
            $data['appVersion'] ?? null,
            $data['platform'] ?? null,
        );

        /*
         * ⭐ দুই ধাপ চালু থাকলে এই লগইন কোডটা পেরিয়েছে ([[CredentialCheck::verify()]]) — হ্যান্ডসেটে দাগ, যাতে অ্যাপের ভিতরের
         * ওয়েব আবার কোড না চায় ([[WebInsideApp::secondStepFresh()]], ১৩ অক্টোবর ২০২৬)।
         */
        if ($this->mfa->isOn($user)) {
            SyncDevice::query()->withoutGlobalScopes()->whereKey($device->getKey())->update(['second_step_at' => now()]);
        }

        // ⛔ নতুন লগইনে ফোনের ক্যাশ খালি — তাই জলচিহ্নও গোড়ায় ([[SyncService::startOver()]])
        $this->sync->startOver($data['deviceId']);

        $this->credentials->recordSuccess($journalName, $user);

        return response()->json($this->issue($user, $data['deviceId']));
    }

    /**
     * `POST /auth/refresh` — নতুন জোড়া, পুরনোটা বাতিল।
     *
     * ── কেন পুরনো refresh টোকেনটা মুছে ফেলা হয় (rotation) ────────────
     * নবায়নের পরেও পুরনোটা বৈধ থাকলে চুরি যাওয়া একটা টোকেন **চিরকাল**
     * নতুন access টোকেন বানাতে পারত — লম্বা মেয়াদটা তখন কার্যত অসীম।
     *
     * ঘোরানোর দ্বিতীয় লাভ: একটা টোকেন দুইবার ব্যবহার হলে সেটা চুরির
     * চিহ্ন, আর এখন সেটা ধরা পড়ে (দ্বিতীয়বার ৪০১)।
     */
    public function refresh(Request $request): JsonResponse
    {
        $current = $this->refreshTokenFrom($request);

        if ($current === null) {
            /*
             * ⭐ একই ফোনের দুই-তিনটা নবায়ন একসাথে, বা উত্তরটা পথে হারানো — বের করে দেওয়া নয় (মালিক, ২০ নভেম্বর ২০২৬: "লগইন থাকবে যতক্ষণ না
             * নিজে বের হন"; লাইভের খাতা: নভেম্বরে ৯৫৯ নবায়ন ২০০, ৫২৯ নবায়ন ৪০১ — একই সেকেন্ডে একই ফোনের একটা ২০০, বাকিগুলো ৪০১, আর
             * ৪০১ পেয়ে অ্যাপ মানুষকে বের করে দিত)। [[answerARepeatedRefresh()]]।
             */
            $again = $this->answerARepeatedRefresh($request);
            if ($again !== null) {
                return $again;
            }

            $this->refuseAReusedToken($request);

            return response()->json(['message' => 'Unauthenticated.'], 401); // ⓘ Laravel-এর নিজের ৪০১-এর একই কথা — অ্যাপ এটাই চেনে
        }

        $user = $current->tokenable;
        /*
         * বার্তাসহ, কারণ `abilities` মিডলওয়্যারও ৪০৩ দেয় — আর দুইটা
         * খালি ৪০৩ দেখতে হুবহু এক। ব্যর্থ টেস্ট তখন বলে "কোথাও একটা
         * দেয়াল", কোনটা তা বলে না; আর ওই অস্পষ্টতাই মাপা আটকে দেয়।
         */
        abort_unless($user instanceof User, 403, 'staff-token-only');

        /*
         * ⛔ বরখাস্ত মানুষ নবায়ন পান না — নিরীক্ষা §১.৫, ২৭ সেপ্টেম্বর ২০২৬।
         *
         * আগে এই দরজা `is_active` দেখত না, তাই নিষ্ক্রিয় করার পরেও ফোন
         * প্রতিবার নতুন ৩০ দিনের জোড়া পেত — অর্থাৎ **চিরকাল** ভেতরে।
         * ⓘ [[RefuseInactiveAccounts]] প্রতিটা API অনুরোধেই এটা ধরে; এখানে
         * আবার দেখা হয় কারণ এই দরজাটাই চিরকালের চাবি, আর মিডলওয়্যার একদিন
         * কোনো গ্রুপ থেকে বাদ পড়তে পারে।
         */
        if (! $user->is_active) {
            RefuseInactiveAccounts::revokeStandingAccess($user);

            return response()->json(['message' => __('auth.dismissed')], 401);
        }

        /*
         * ⛔ নবায়নেও একই তালা — পুনঃনিরীক্ষা, ৯ অক্টোবর ২০২৬।
         *
         * ⚠️ নাহলে নিয়মটা চালুর আগে নেওয়া একটা refresh টোকেন প্রতি
         * ৩০ দিনে নিজেকে নতুন করে চিরকাল চলত, দুই ধাপ ছাড়াই।
         */
        if ($this->twoStepMissing($user)) {
            return response()->json(['message' => __('auth.two_step_set_up_on_web_first')], 403);
        }

        $data = $request->validate([
            'deviceId' => ['nullable', 'string', 'max:64'],
        ]);

        /*
         * ⛔ ডিভাইস টোকেনের নিজের নাম থেকে (`refresh:<deviceId>`) — ফোনের পাঠানো নামে নয় (পুরো ERP অডিট, ৯ অক্টোবর ২০২৬:
         * আগে body-র deviceId আগে নেওয়া হত, তাই চুরি যাওয়া একটা নবায়ন-টোকেন দিয়ে অন্য যেকোনো ফোনের নামে জোড়া বানানো যেত)।
         * ⓘ নামে ডিভাইস না থাকলে তবেই body — অ্যাপ ০.৪.৮ পর্যন্ত deviceId পাঠাত না ([[refreshTokenFrom()]], ৪ অক্টোবর ২০২৬)।
         */
        $deviceId = str_starts_with((string) $current->name, self::REFRESH.':')
            ? substr((string) $current->name, strlen(self::REFRESH) + 1)
            : (string) ($data['deviceId'] ?? '');

        if ($deviceId === '') {
            return response()->json(['message' => __('validation.required', ['attribute' => 'deviceId'])], 422);
        }

        /*
         * ⛔ একটা টোকেন একবারই — মুছে ফেলাটাই প্রমাণ: দুইটা নবায়ন একসাথে এলে কেবল যে মুছতে পেরেছে সে নতুন জোড়া পায়
         * (আগে দুটোই পেত)। ব্যবহার করা টোকেনের ছাপ রাখা হয়, যাতে পরে কেউ আবার আনলে চুরি বলে ধরা পড়ে ([[refuseAReusedToken()]])।
         */
        $plain = (string) $this->plainRefreshToken($request);
        $key = self::usedKey($plain);
        $record = ['user' => (int) $user->id, 'device' => $deviceId, 'at' => now()->getTimestamp()];

        /*
         * ⛔ "চলছে" দাগ মোছার **আগে**, আর পারমাণবিক (`Cache::add`) — দ্বিতীয় নিরীক্ষা, ২১ নভেম্বর ২০২৬: আগে দাগ বসত মোছার পরে, তাই
         * মাঝের ফাঁকে আসা একই ফোনের আরেকটা নবায়ন টোকেনও পেত না, দাগও পেত না — ৪০১, আর ফোন বের। এখন দাগ যে বসাতে পারে সেই জেতে;
         * বাকিরা তার জোড়ার জন্য অপেক্ষা করে।
         */
        if (! Cache::add($key, $record + ['pending' => true], now()->addDays(self::REFRESH_DAYS + 1))) {
            return $this->answerARepeatedRefresh($request, waitForTheWinner: true) ?? $this->tryAgainShortly();
        }

        /*
         * ⛔ মোছা আর নতুন জোড়া এক লেনদেনে — দ্বিতীয় নিরীক্ষা, ২১ নভেম্বর ২০২৬: আগে মোছার পরে `issue()` ভাঙলে (ডেটাবেসের হেঁচকি) পুরনো
         * টোকেন মরা, নতুনটা নেই, দাগ "চলছে" — ফোনের পরের চেষ্টাগুলো শেষে চুরি বলে ধরা পড়ে সব বাতিল হত। এখন ভাঙলে মোছাও ফেরে,
         * দাগ ওঠে, আর ফোন পায় ৫০৩ "একটু পরে" — যা অ্যাপ সাময়িক ধরে, টোকেন রাখে।
         */
        try {
            $body = DB::transaction(function () use ($current, $user, $deviceId): ?array {
                if (PersonalAccessToken::query()->whereKey($current->getKey())->delete() !== 1) {
                    return null; // ⓘ দাগ ছাড়া কেউ আগেই মুছেছে (পুরনো কোডের সাথে deploy-এর মুহূর্ত) — নিচে
                }

                return $this->issue($user, $deviceId);
            });
        } catch (\Throwable $failed) {
            Cache::forget($key);
            report($failed);

            return $this->tryAgainShortly();
        }

        if ($body === null) {
            Cache::forget($key);

            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $this->rememberTheSuccessor($key, $plain, $record, $body);

        return response()->json($body);
    }

    /** ৫০৩ — সার্ভার একটু পরে; অ্যাপ এটা সাময়িক ধরে, টোকেন রাখে, আবার চেষ্টা করে ([[ApiClient]]) */
    private function tryAgainShortly(): JsonResponse
    {
        return response()->json(['message' => __('auth.try_again_shortly')], 503)->header('Retry-After', '2');
    }

    /**
     * জেতা জোড়ার চিহ্ন — লম্বা মেয়াদে কেবল সারি-নম্বর (পুনঃব্যবহার ধরার জন্য); জোড়ার লেখা নিজে কেবল টক্কর-জানালার জন্য, আলাদা চাবিতে, ছোট
     * মেয়াদে (দ্বিতীয় নিরীক্ষা, ২১ নভেম্বর ২০২৬: আগে এক বছর ক্যাশে থাকত — ডেটাবেসের কপি আর APP_KEY পেলে চালু টোকেন)।
     *
     * @param  array<string, mixed>  $record
     * @param  array<string, mixed>  $body
     */
    private function rememberTheSuccessor(string $key, string $plain, array $record, array $body): void
    {
        Cache::put(self::pairKey($plain), Crypt::encryptString(json_encode($body, JSON_THROW_ON_ERROR)),
            now()->addSeconds(self::GRACE_SECONDS + 60));
        Cache::put($key, $record + [
            'access_id' => self::tokenId((string) $body['accessToken']),
            'refresh_id' => self::tokenId((string) $body['refreshToken']),
        ], now()->addDays(self::REFRESH_DAYS + 1));
    }

    private static function pairKey(string $plain): string
    {
        return 'refresh-pair:'.hash('sha256', $plain);
    }

    /**
     * ⭐ ঘোরানো (rotate) একটা নবায়ন-টোকেন আবার এলে — চুরি না ভুল, আলাদা করা (মালিক, ২০ নভেম্বর ২০২৬: "লগআউট কেবল নিজে বের হলে, ফোন বাদ
     * দিলে, পাসওয়ার্ড বদলালে, প্রশাসক বন্ধ করলে")।
     *
     * ── লাইভের খাতায় যা দেখা গেল (২০ নভেম্বর ২০২৬) ─────────────────────────────────
     *     103.205.132.152 21:38:45 /auth/refresh 401
     *     103.205.132.152 21:38:45 /auth/refresh 401
     *     103.205.132.152 21:38:45 /auth/refresh 200
     * ফোনে সামনের অ্যাপ, পেছনের সিঙ্ক (WorkManager), উইজেট আর বিজ্ঞপ্তির পেছনের কাজ — চারটা আলাদা isolate, প্রত্যেকে নিজে নবায়ন করে।
     * জেতে একটা; বাকিরা ৪০১ পায়, আর অ্যাপ ৪০১-কে "সেশন শেষ" ধরে টোকেন মুছে লগইনের পর্দা দেখাত। তারপরেই খাতায় নতুন `/auth/login`।
     *
     * ── এখন (Auth0/Okta-র "rotation overlap/leeway"-এর মতো) ──────────────────────────
     * 1. [[GRACE_SECONDS]]-এর মধ্যে একই পুরনো টোকেন → জেতা নবায়নের **একই জোড়া** ফেরত (এনক্রিপ্ট করে রাখা)। জেতাটা তখনো চলছে হলে
     *    কয়েক সেকেন্ড অপেক্ষা।
     * 2. তার পরে, কিন্তু নতুন জোড়াটা কখনো ব্যবহারই হয়নি → উত্তরটা পথে হারিয়েছিল (দুর্বল নেট): অব্যবহৃত জোড়া মুছে নতুন জোড়া।
     * 3. নতুন জোড়া ব্যবহার হয়ে গেছে, তারপরেও পুরনোটা এল → সত্যিকারের পুনঃব্যবহার: আগের মতোই সব বাতিল ([[refuseAReusedToken()]])।
     * ⛔ মানুষ বন্ধ, বা দুই ধাপ বাধ্যতামূলক অথচ নেই → কিছুই ফেরত নয়।
     */
    private function answerARepeatedRefresh(Request $request, bool $waitForTheWinner = false): ?JsonResponse
    {
        $plain = $this->plainRefreshToken($request);
        if ($plain === null) {
            return null;
        }
        $key = self::usedKey($plain);

        /*
         * ⓘ জেতাটা চলছে ("pending") — তার জোড়ার জন্য অপেক্ষা। ⛔ দাগটা উঠে গেলে (জেতাটা ভেঙে লেনদেন ফিরিয়েছে, পুরনো টোকেন আবার
         * বৈধ) বা সময় পেরোলে ৪০১ নয়, ৫০৩ "একটু পরে" — অ্যাপ টোকেন রেখে আবার চেষ্টা করে (দ্বিতীয় নিরীক্ষা, ২১ নভেম্বর ২০২৬)।
         */
        $used = Cache::get($key);
        $sawPending = is_array($used) && ($used['pending'] ?? false) === true;
        $deadline = microtime(true) + self::WINNER_WAIT_SECONDS;
        while (($waitForTheWinner && ! is_array($used)) || (is_array($used) && ($used['pending'] ?? false) === true)) {
            if (microtime(true) >= $deadline) {
                return $this->tryAgainShortly();
            }
            usleep(200_000);
            $used = Cache::get($key);
            $sawPending = $sawPending || (is_array($used) && ($used['pending'] ?? false) === true);
        }
        if (! is_array($used)) {
            return $sawPending ? $this->tryAgainShortly() : null;
        }
        if (! isset($used['refresh_id'])) {
            return null;
        }

        /*
         * ⓘ মানুষটা জেতা জোড়ার নিজের নবায়ন-টোকেন থেকে — সেটা না থাকলে (বের হওয়া, ফোন বাদ, পাসওয়ার্ড বদল, প্রশাসক বন্ধ) কিছুই ফেরত নয়।
         * ব্যবহারকারীর তালিকা খোঁজা নয় ([[EveryUserListAsksWhichCompanyTest]]), আর ক্যাশের `user` সংখ্যায় ভরসাও নয়।
         */
        $successorRefresh = PersonalAccessToken::query()->whereKey((int) $used['refresh_id'])->first();
        $user = $successorRefresh?->tokenable;
        if (! $user instanceof User || (int) $user->getKey() !== (int) ($used['user'] ?? 0)
            || ! $user->is_active || $this->twoStepMissing($user)) {
            return null;
        }
        $deviceId = (string) ($used['device'] ?? '');
        $age = now()->getTimestamp() - (int) ($used['at'] ?? 0);

        if ($age <= self::GRACE_SECONDS) {
            $sealed = Cache::get(self::pairKey($plain));
            try {
                $pair = is_string($sealed) ? json_decode(Crypt::decryptString($sealed), true, 512, JSON_THROW_ON_ERROR) : null;
            } catch (\Throwable) {
                $pair = null;
            }
            // ⓘ জেতা জোড়াটা এর মধ্যে বাতিল হয়ে থাকলে উপরেই ফেরত নেই (তার নবায়ন-টোকেন থেকেই মানুষটা)
            if (! is_array($pair)) {
                return null;
            }

            return response()->json($pair);
        }

        /*
         * ⓘ ২: উত্তর হারানো — নতুন জোড়াটা আছে, তার access টোকেন একবারও ব্যবহার হয়নি।
         * ⛔ কেবল [[LOST_ANSWER_SECONDS]]-এর মধ্যে, আর কেবল একই ফোনের নামে (দ্বিতীয় নিরীক্ষা, ২১ নভেম্বর ২০২৬): আগে সময়ের সীমা ছিল না,
         * ফোনের নামও দেখা হত না — আগে চুরি যাওয়া পুরনো টোকেন দিনের পর দিন পরে এনে কেউ নতুন জোড়া পেতেন, আর আসল ফোনের (অব্যবহৃত)
         * জোড়া মুছে আসল মানুষকেই বের করে দিতেন। সীমার পরে এটা সাধারণ পুনঃব্যবহার — সব বাতিল ([[refuseAReusedToken()]])।
         */
        $sentDevice = PhoneInput::posted($request, 'deviceId', '');
        if ($age > self::LOST_ANSWER_SECONDS || $deviceId === '' || ! hash_equals($deviceId, $sentDevice)) {
            return null;
        }
        $successorAccess = PersonalAccessToken::query()->whereKey((int) ($used['access_id'] ?? 0))->first();
        if ($successorRefresh->last_used_at !== null
            || ($successorAccess !== null && $successorAccess->last_used_at !== null)) {
            return null;
        }

        try {
            $body = DB::transaction(fn (): array => $this->issue($user, $deviceId));
        } catch (\Throwable $failed) {
            report($failed);

            return $this->tryAgainShortly();
        }
        $this->rememberTheSuccessor($key, $plain, ['user' => (int) $user->id, 'device' => $deviceId, 'at' => now()->getTimestamp()], $body);

        return response()->json($body);
    }

    /** উত্তর-হারানোর পথ কতক্ষণ খোলা — দুর্বল নেটে আবার চেষ্টা এর মধ্যেই হয়; তার পরে পুরনো টোকেন মানে চুরি */
    private const LOST_ANSWER_SECONDS = 900;

    /** Sanctum-এর লেখা টোকেন "id|গোপন" — সারি-নম্বরটা */
    private static function tokenId(string $plain): int
    {
        return (int) strstr($plain, '|', true);
    }

    /** একই পুরনো টোকেন এই সময়ের মধ্যে আবার এলে একই জোড়া (একই ফোনের isolate-গুলোর টক্কর, দুর্বল নেটে আবার পাঠানো) */
    private const GRACE_SECONDS = 120;

    /** হারা নবায়ন জেতাটার জোড়ার জন্য কতক্ষণ অপেক্ষা করে */
    private const WINNER_WAIT_SECONDS = 5;

    /**
     * ⛔ ব্যবহার হয়ে যাওয়া নবায়ন-টোকেন আবার এলে — চুরির চিহ্ন (পুরো ERP অডিট, ৯ অক্টোবর ২০২৬; OAuth-এর refresh-token
     * rotation-এর "reuse detection")। ঘোরানোর পরে আসল ফোন নতুন টোকেন রাখে; পুরনোটা যে আনে সে অন্য কেউ, অথবা আসল ফোন আর
     * চোর দুজনই একই টোকেন পেয়েছে। তাই ঐ ফোনের নামের সব টোকেন বাতিল — দুজনকেই আবার লগইন করতে হয়, আর চোর বেরিয়ে যায়।
     * ⓘ ঘোরানোর পর এক মিনিটের মধ্যে আবার এলে বাতিল নয়: দুর্বল নেটে একই নবায়ন দুবার যেতে পারে, আর তখন আসল ফোনকে বের করে
     * দেওয়া ভুল হত।
     */
    private function refuseAReusedToken(Request $request): void
    {
        $plain = $this->plainRefreshToken($request);
        $used = is_string($plain) && $plain !== '' ? Cache::get(self::usedKey($plain)) : null;

        if (! is_array($used) || now()->getTimestamp() - (int) ($used['at'] ?? 0) < self::REUSE_GRACE_SECONDS) {
            return;
        }

        PersonalAccessToken::query()
            ->where('tokenable_type', (new User)->getMorphClass())
            ->where('tokenable_id', (int) ($used['user'] ?? 0))
            ->whereIn('name', [
                $this->tokenName((string) ($used['device'] ?? ''), self::ACCESS),
                $this->tokenName((string) ($used['device'] ?? ''), self::REFRESH),
            ])
            ->delete();
    }

    private const REUSE_GRACE_SECONDS = 60;

    private static function usedKey(string $plain): string
    {
        return 'refresh-used:'.hash('sha256', $plain);
    }

    /** নবায়ন-টোকেনের লেখা — হেডারে, না পেলে body-তে */
    private function plainRefreshToken(Request $request): ?string
    {
        $plain = $request->bearerToken();
        if (! is_string($plain) || $plain === '') {
            $plain = $request->input('refreshToken');
        }

        return is_string($plain) && $plain !== '' ? $plain : null;
    }

    /**
     * ⛔ নবায়নের টোকেন — হেডারে, না পেলে body-তে (`refreshToken`); অ্যাপ ০.৪.৮ পর্যন্ত body-তেই পাঠাত, হেডার ছাড়া, আর
     * দরজা কেবল হেডার পড়ত — প্রতিটা নবায়ন ৪০১, ৩০ মিনিট পরে সব ফোন চুপ (মালিক, ৪ অক্টোবর ২০২৬)।
     * ⓘ পাহারা আগের মতোই, কেবল এখানে স্পষ্ট: টোকেন আছে, মেয়াদ ফুরোয়নি, ক্ষমতা `refresh` (access টোকেনে নবায়ন নয়),
     * আর ব্যবহার করা টোকেন মুছে যায় বলে দ্বিতীয়বার চলে না।
     */
    /**
     * দুই ধাপ এই মানুষের জন্য বাধ্যতামূলক, অথচ এখনো বসানো হয়নি।
     *
     * ⓘ "বাধ্যতামূলক" এর সংজ্ঞা একটাই, ওয়েবের তালার সাথে ভাগ করা
     * ([[SuperAdminMustHaveTwoSteps::isRequiredFor()]]): দুই জায়গায় দুইটা
     * নিয়ম হলে একদিন একটা বদলাত, অন্যটা নয়।
     */
    private function twoStepMissing(User $user): bool
    {
        /*
         * ⓘ নবায়নের দরজায় কোম্পানির প্রসঙ্গ বসানো থাকে না, তাই রোলটা
         * তাঁর চলতি কোম্পানিতেই পড়া হয় — ওয়েবের তালা যেখানে পড়ে।
         */
        $required = $user->current_company_id === null
            ? SuperAdminMustHaveTwoSteps::isRequiredFor($user)
            : CompanyContext::forCompany((int) $user->current_company_id,
                fn (): bool => SuperAdminMustHaveTwoSteps::isRequiredFor($user));

        return $required && ! $this->mfa->isOn($user);
    }

    private function refreshTokenFrom(Request $request): ?PersonalAccessToken
    {
        $plain = $request->bearerToken();

        if (! is_string($plain) || $plain === '') {
            $plain = $request->input('refreshToken');
        }

        if (! is_string($plain) || $plain === '') {
            return null;
        }

        $token = PersonalAccessToken::findToken($plain);

        if ($token === null || ! $token->can(self::REFRESH)
            || ($token->expires_at !== null && $token->expires_at->isPast())) {
            return null;
        }

        return $token;
    }

    /**
     * `POST /auth/logout` — এই ফোনের সব টোকেন বাতিল।
     *
     * ── কেন এই ডিভাইসেরগুলোই, সবগুলো নয় ────────────────────────────
     * একজনের দুইটা ফোন থাকতে পারে। একটা থেকে বেরোলে অন্যটাও বেরিয়ে
     * যাওয়া মানে গুদামের ট্যাবটা বন্ধ হয়ে যেত কারণ সেলসম্যান নিজের
     * ফোনে লগআউট করেছেন।
     *
     * ⚠️ `sync_devices`-এর সারিটা **থাকে**। ওটা পরিচয় নয়, একটা
     * হ্যান্ডসেট — আর ওয়াটারমার্কটা ওই হ্যান্ডসেটের, ব্যক্তির নয়।
     * মুছে দিলে পরের লগইনে পুরো ক্যাটালগ আবার নামত।
     */
    public function logout(Request $request): JsonResponse
    {
        $user = $request->user();
        /*
         * বার্তাসহ, কারণ `abilities` মিডলওয়্যারও ৪০৩ দেয় — আর দুইটা
         * খালি ৪০৩ দেখতে হুবহু এক। ব্যর্থ টেস্ট তখন বলে "কোথাও একটা
         * দেয়াল", কোনটা তা বলে না; আর ওই অস্পষ্টতাই মাপা আটকে দেয়।
         */
        abort_unless($user instanceof User, 403, 'staff-token-only');

        /*
         * ⛔ কোন যন্ত্র — ডাকা টোকেনের নিজের নাম থেকে (`sync:<deviceId>`), শরীরের ঘর থেকে নয় (Api/Sync নিরীক্ষা, ১৪ অক্টোবর ২০২৬;
         * [[ALogoutLeftItsOwnTokensAliveTest]])। ⚠️ শরীরে অন্য নাম গেলে ডাকা জোড়াটাই বেঁচে থাকত (প্রবেশের ৩০ মিনিট, নবায়নের
         * ৩০ দিন), আর নাম না দিলে সব যন্ত্রের টোকেন মুছত। ⓘ নামহীন পুরনো টোকেনে আগের মতো শরীরের ঘর।
         */
        $current = (string) ($user->currentAccessToken()->name ?? '');
        $deviceId = str_starts_with($current, self::ACCESS.':')
            ? substr($current, strlen(self::ACCESS.':'))
            : trim(PhoneInput::posted($request, 'deviceId', ''));

        // ⭐ বের হলে এই ফোনে আর বার্তা নয় — FCM টোকেন মোছা ([[PushTokenController]], ২ অক্টোবর ২০২৬)
        if ($deviceId !== '') {
            SyncDevice::query()->withoutGlobalScopes()
                ->where('device_id', $deviceId)->where('user_id', $user->id)
                ->update(['push_token' => null, 'push_token_at' => null]);
        }

        $tokens = $user->tokens();

        if ($deviceId !== '') {
            /*
             * ⚠️ `whereIn`, দুইটা শর্ত `orWhere` দিয়ে নয়।
             *
             * ── কী ভাঙত ─────────────────────────────────────────────
             * `$user->tokens()` মানে `tokenable_id = X`। তার সাথে
             * `->where(A)->orWhere(B)` জুড়লে SQL দাঁড়ায়
             *
             *     WHERE tokenable_id = X AND name = A OR name = B
             *
             * আর `AND`-এর অগ্রাধিকার বেশি, তাই এটা পড়া হয়
             *
             *     (tokenable_id = X AND name = A) OR (name = B)
             *
             * অর্থাৎ **`orWhere`-টা ব্যবহারকারীর সীমানা ছাড়িয়ে যেত**:
             * একজন লগআউট করলে ওই একই deviceId-র নামে অন্য যেকোনো
             * ব্যবহারকারীর refresh টোকেনও মুছে যেত। একটা ফোন হাতবদল
             * হলে ঠিক ওই নামটাই আবার ব্যবহার হয়, তাই ঘটনাটা কল্পনা নয়।
             *
             * লেখার সময়ই ধরা পড়েছে, চলার আগে — কিন্তু ধরনটা মনে রাখার
             * মতো: **`orWhere` সবসময় একটা গোষ্ঠীর ভেতরে**, নাহলে সে
             * উপরের প্রতিটা শর্ত বাতিল করে দেয়।
             */
            $tokens->whereIn('name', [
                $this->tokenName($deviceId, self::ACCESS),
                $this->tokenName($deviceId, self::REFRESH),
            ]);
        }

        $tokens->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * একটা নতুন জোড়া।
     *
     * টোকেনের নামে `deviceId` বসানো হয় যাতে লগআউট ঠিক ওই ফোনেরগুলোই
     * বাতিল করতে পারে — Sanctum টোকেনের সাথে ডিভাইসের কোনো সম্পর্ক
     * নিজে থেকে রাখে না।
     *
     * @return array<string, mixed>
     */
    private function issue(User $user, string $deviceId): array
    {
        /*
         * একই ডিভাইসের পুরনো জোড়াটা আগে সরানো হয়।
         *
         * নাহলে প্রতিটা লগইনে দুইটা করে সারি জমত, আর ছয় মাস পরে একটা
         * ফোনের পঞ্চাশটা বৈধ টোকেন থাকত — যার প্রতিটাই চুরির একটা
         * সুযোগ, অথচ একটাও ব্যবহার হচ্ছে না।
         */
        $user->tokens()
            ->whereIn('name', [
                $this->tokenName($deviceId, self::ACCESS),
                $this->tokenName($deviceId, self::REFRESH),
            ])
            ->delete();

        $access = $user->createToken(
            $this->tokenName($deviceId, self::ACCESS),

            /*
             * একটাই access টোকেন, দুইটা চাবি।
             *
             * ⓘ আলাদা টোকেন দিলে ফোনকে দুইটা রাখতে ও দুইটাই নবায়ন
             * করতে হত, আর একটার মেয়াদ শেষ হলে অ্যাপের অর্ধেক কাজ
             * করত — অর্ধেক না-করা সবচেয়ে বিভ্রান্তিকর অবস্থা।
             */
            [self::ACCESS, self::APP],
            now()->addMinutes(self::ACCESS_MINUTES),
        );

        $refresh = $user->createToken(
            $this->tokenName($deviceId, self::REFRESH),
            [self::REFRESH],
            now()->addDays(self::REFRESH_DAYS),
        );

        return [
            /*
             * নামগুলো `api_client.dart` যা পড়ে — `accessToken` আর
             * `refreshToken`। বদলালে ফোন নবায়ন করতে পারবে না, আর
             * ব্যর্থতাটা দেখাবে "সেশন শেষ" হিসেবে, যা কারণ লুকায়।
             */
            'accessToken' => $access->plainTextToken,
            'refreshToken' => $refresh->plainTextToken,
            'expiresInSeconds' => self::ACCESS_MINUTES * 60,
            'user' => [
                'id' => (string) $user->public_id,
                'name' => $user->name,
                'email' => $user->email,

                /*
                 * রোল ও অনুমতি — অ্যাপ এগুলো দিয়ে **মেনু** সাজায়,
                 * সিদ্ধান্ত নেয় না।
                 *
                 * ⚠️ ফোনে লুকানো একটা সারি নিরাপত্তা নয়। আসল ছাঁকনি
                 * সার্ভারে: প্রতিটা `SyncsToDevices::requiredPermission()`
                 * আর প্রতিটা মডিউলের নিজের নিয়ম। এটা কেবল যাতে
                 * সেলসম্যানকে এমন বোতাম দেখানো না হয় যেটা চাপলে ৪০৩।
                 */
                'roles' => $user->getRoleNames()->all(),
                'permissions' => $user->getAllPermissions()->pluck('name')->all(),
            ],
        ];
    }

    private function tokenName(string $deviceId, string $kind): string
    {
        return $kind.':'.$deviceId;
    }
}
