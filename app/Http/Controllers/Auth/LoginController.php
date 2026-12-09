<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Core\Security\CredentialCheck;
use App\Core\Security\IdleClock;
use App\Core\Security\LastSignIn;
use App\Core\Security\LoginLock;
use App\Core\Security\LoginWays;
use App\Core\Security\MfaCodeRequired;
use App\Core\Security\MfaService;
use App\Core\Security\PasskeyRefused;
use App\Core\Security\PasskeyService;
use App\Core\Security\SingleSignOn;
use App\Core\Security\TrustedComputers;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Core\Support\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * লগইন — প্ল্যান সেকশন ১৬।
 *
 * কোম্পানি এখানে জিজ্ঞেস করা হয় না। v9 স্পেসিফিকেশনে লগইনের আগে একটা
 * Workspace ড্রপডাউন ছিল, কিন্তু সেকশন ১৬.৩-এ ধরা পড়েছে সেটা Zero Trust-এর
 * সাথে যায় না: ড্রপডাউনে সব কোম্পানির নাম দেখানো মানে যে কেউ URL খুলেই
 * জেনে যাবে সার্ভারে কোন কোন প্রতিষ্ঠান আছে।
 *
 * তাই ব্যবহারকারী শুধু নিজের পরিচয় দেয়; কোম্পানি ঠিক হয় লগইনের পরে, তার
 * নিজের রেকর্ড থেকে (ResolveCompanyContext)।
 */
class LoginController extends Controller
{
    /** "মনে রাখুন"-এর আইডির কুকি — কেবল আইডি, পাসওয়ার্ড কখনো নয় */
    public const REMEMBERED_ID = 'abos_remembered_id';

    /**
     * ⭐ পাসওয়ার্ড মিলেছে, কোড বাকি — সেশনে কে অপেক্ষায় (মালিকের লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ১২)।
     * ⓘ আইডি, টাইপ করা নাম, "মনে রাখুন", আর কতক্ষণ — পাসওয়ার্ড কখনো নয়।
     */
    public const PENDING = 'login.pending';

    /** ⭐ কোন নামে তালা পড়েছে — কার্ড তালার পর্দা আর উল্টো-গণনা দেখায় (নমুনা, পর্দা ৫)। */
    public const LOCKED = 'login.locked';

    /** ⭐ কার্ড ব্যাকআপ কোডের ঘর দেখাক — ভুল ব্যাকআপ কোডের পরে ফিরেও যেন একই ঘর (নমুনা, পর্দা ১৩)। */
    public const BACKUP = 'login.backup';

    /** অপেক্ষার আয়ু — পাঁচ মিনিটে কোড না দিলে আবার পাসওয়ার্ড থেকে। */
    public const PENDING_MINUTES = 5;

    public function __construct(
        private readonly CredentialCheck $credentials,
        private readonly LoginLock $lock,
        private readonly MfaService $mfa,
        private readonly TrustedComputers $trusted,
        private readonly PasskeyService $passkeys,
        private readonly IdleClock $idle,
        private readonly LastSignIn $lastSignIn,
        private readonly LoginWays $ways,
        private readonly SingleSignOn $sso,
    ) {}

    /**
     * ⭐ লগইনের একটাই পাতা — কাচের কার্ড (মালিক, ৭ ডিসেম্বর ২০২৬: "ওয়েলকাম পেজ যেটা আছে লগইন পেজের আগে যেটা আসে এই
     *   পেজটাকে টোটালি ডিলিট করে দাও")।
     * ⛔ আগে নতুন ব্রাউজার আগে আটটা বৈশিষ্ট্যের "পূর্ণ দরজা" দেখত (`auth.login`), আর ব্রাউজারে `abos_returning` কুকি বসলে
     *   তবে এই কার্ড। সেই পাতা, কুকি আর `?full` পথ — তিনটাই মোছা; এখন সবাই প্রথম দিন থেকেই এটা দেখেন।
     *
     * ⭐ কার্ডের ভিতরটা অবস্থা ধরে বদলায় — মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬ ("সব পর্দা, ক্রমে"):
     *   তালা (পর্দা ৫) · দ্বিতীয় ধাপ (১২) · Authenticator দিয়ে ঢোকা (১১) · সাধারণ (১)। ⓘ সব একই কার্ডে, নতুন পাতা নয়।
     */
    public function show(Request $request): View
    {
        $card = $this->card($request);

        /*
         * ⭐ Google · Microsoft · অফিসের SSO — সারিতে কেবল যেটা কোনো কোম্পানিতে চালু আর চাবি বসানো (নমুনা, পর্দা ১;
         * [[SingleSignOn::offeredAnywhere()]])। "অন্য … অ্যাকাউন্ট" — না মেলার পরে একই provider আবার (পর্দা ২৫)।
         */
        if (in_array($card['step'], ['sign_in', 'authenticator'], true)) {
            $card['ssoWays'] = $this->sso->offeredAnywhere();
            $card['ssoAgain'] = $request->session()->get('sso_again');
        }

        return view('auth.signin', $card);
    }

    /**
     * `/signin` — পুরনো বুকমার্ক আর ভুল লগইনের "ফেরত যাও" ঠিকানা; একই পাতা।
     * ⓘ redirect নয়: ভুল পাসওয়ার্ডের বার্তা (flash) একটা বাড়তি লাফে হারিয়ে যেত।
     */
    public function calm(Request $request): View
    {
        return $this->show($request);
    }

    /**
     * কার্ডের কোন অবস্থা — আর তার জন্য যা লাগে।
     *
     * @return array<string, mixed>
     */
    private function card(Request $request): array
    {
        /*
         * ⭐ আমন্ত্রণের লিংক থেকে পাসওয়ার্ড বসানো বা জোড়া শেষ (নমুনা, ৯ ডিসেম্বর ২০২৬, পর্দা ৩–৪; [[InviteController]]) —
         * একবারের খবর (flash); পাতা আবার খুললে সাধারণ কার্ড।
         */
        $invited = $request->session()->get('invite_done');

        if (is_array($invited) && is_string($invited['how'] ?? null)) {
            return ['step' => 'invite_done', 'how' => $invited['how'], 'email' => is_string($invited['email'] ?? null) ? $invited['email'] : null];
        }

        $locked = (string) $request->session()->get(self::LOCKED, '');

        if ($locked !== '') {
            $until = $this->lock->until($locked);

            if ($until !== null) {
                return ['step' => 'locked', 'lockedUntil' => $until];
            }

            // ⓘ সময় পেরিয়েছে — তালার পর্দা আর নয়, সাধারণ কার্ড
            $request->session()->forget(self::LOCKED);
        }

        if (($who = $this->pendingUser($request)) !== null) {
            /*
             * ⭐ ফোন হাতে নেই — ব্যাকআপ কোডের ঘর, একই কার্ডে (নমুনা, পর্দা ১৩)। ⓘ কতগুলো বাকি বলা নিরাপদ: পাসওয়ার্ড
             * আগেই মিলেছে। কোড মেলানো [[MfaService::verify()]]-এর পুরনো পথেই — একটা খরচ হলে আর চলে না।
             */
            if ($request->query('backup') === '1' || (bool) $request->session()->get(self::BACKUP)) {
                return ['step' => 'two_step_backup', 'who' => $who, 'codesLeft' => $this->mfa->recoveryCodesLeft($who)];
            }

            return ['step' => 'two_step', 'who' => $who];
        }

        /*
         * ⭐ নিরাপত্তার জন্য বেরিয়ে গেছেন — কে, কত মিনিট; আবার ঢুকলে যে পাতায় ছিলেন সেখানেই (নমুনা, পর্দা ২৬; [[LogsOutWhenIdle]])।
         * ⓘ দ্বিতীয় ধাপের পরে মাপা — পাসওয়ার্ড মিলে কোড বাকি থাকলে কোডের ঘরই। ভুল পাসওয়ার্ডের পরেও এই পর্দা (ভুলের
         * বার্তাসহ); "বদলান" ([[restart()]]) বা `?other=1`-এ সাধারণ কার্ড। নতুন ঢোকা ([[IdleClock::start()]]) চিহ্নটা মোছে।
         */
        $idle = $request->session()->get(IdleClock::AFTER);

        if (is_array($idle) && $request->query('other') !== '1') {
            $who = User::query()->find((int) ($idle['user'] ?? 0));

            if ($who !== null && $who->is_active) {
                return [
                    'step' => 'idle',
                    'who' => $who,
                    'typed' => (string) ($who->login_id ?: ($who->email ?: $who->mobile)),
                    'minutes' => (int) ($idle['minutes'] ?? 0),
                    // ⓘ ১২ ঘণ্টার ছাদে বের হলে অন্য কথা — নিষ্ক্রিয়তা নয় ([[IdleClock::capped()]])
                    'capped' => (bool) ($idle['capped'] ?? false),
                    'hasPasskey' => $this->passkeys->has($who) && $this->ways->passkeyFor($who),
                    'remember' => (string) $request->cookie(self::REMEMBERED_ID, '') !== '',
                ];
            }

            $request->session()->forget(IdleClock::AFTER);
        }

        if ($request->query('via') === 'authenticator') {
            return ['step' => 'authenticator'];
        }

        /*
         * ⭐ পরের দিন — নাম মনে আছে, আর সেই মানুষের আঙুল/মুখ চালু: বড় বোতাম এখন সেটাই, পাসওয়ার্ড নিচে (নমুনা, পর্দা ১৭)।
         * ⓘ কেবল "মনে রাখুন"-এর এনক্রিপ্ট করা কুকি থেকে — সার্ভারের বসানো, এই ব্রাউজারেরই; টাইপ করা অচেনা নাম দিয়ে "এর চাবি
         * আছে কি না" কখনো জানা যায় না। ভুল পাসওয়ার্ডের পরে (ভুলের বার্তা) আর `?other=1`-এ সাধারণ কার্ড।
         */
        $remembered = (string) $request->cookie(self::REMEMBERED_ID, '');

        if ($remembered !== '' && $request->query('other') !== '1' && ! $request->session()->has('errors')) {
            $who = $this->credentials->identify($remembered);

            if ($who !== null && $who->is_active && $this->passkeys->has($who) && $this->ways->passkeyFor($who)) {
                return ['step' => 'passkey_first', 'who' => $who, 'typed' => $remembered];
            }
        }

        return ['step' => 'sign_in'];
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'identifier' => ['required', 'string', 'max:191'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
            // ⭐ "এই কম্পিউটারে ৩০ দিন আর চাইবে না" — টিক শুরুতে খালি (মালিকের নমুনা, পর্দা ১১)
            'trust' => ['nullable', 'boolean'],
            // ⓘ ব্রাউজার বলল এই কম্পিউটারে আঙুল/মুখের তালা আছে — তবেই ঢোকার পরে প্রস্তাব (পর্দা ১৪; [[offersPasskey()]])
            'passkey_ok' => ['nullable', 'boolean'],
        ]);

        // ⓘ নতুন চেষ্টা মানে পুরনো অপেক্ষা আর তালার পর্দা শেষ — নইলে অন্য নামে ঢুকতে গেলেও আগের মানুষের কোডের ঘর আসত
        $request->session()->forget([self::PENDING, self::LOCKED]);

        /*
         * যাচাইটা এখানে নেই — [[CredentialCheck]]-এ, আর সেটাই API-র
         * দরজাও ডাকে (২ সেপ্টেম্বর ২০২৬)।
         *
         * ── কেন সরানো হলো ───────────────────────────────────────────
         * নামের উপর তালা, ডামি হ্যাশ, MFA আর `login_history` — চারটাই
         * এখানে লেখা ছিল, আর ওয়েবে ঠিকঠাক কাজ করত। মোবাইলের দরজাটা
         * বানাতে গিয়ে দেখা গেল নকল করলে **আক্রমণকারী কেবল এই দরজাটা
         * ব্যবহার করা বন্ধ করে দিতেন** — দুইটার একটাতে তালা মানে তালা
         * নেই।
         *
         * throttle এখানেই থাকে, রুটে (`throttle:10,1`) — একটা সার্ভিস
         * সেটা বহন করতে পারে না।
         */
        try {
            $user = $this->credentials->verify(
                $credentials['identifier'],
                $credentials['password'],
                $request->input('code'),
            );
        } catch (ValidationException $refused) {
            /*
             * ⭐ তালা পড়ল কি না — পড়লে কার্ড তালার পর্দা দেখায়, উল্টো-গণনাসহ (মালিকের নমুনা, পর্দা ৫)।
             * ⓘ টাইপ করা নামটাই সেশনে, কারণ তালাও নামের উপর — অ্যাকাউন্ট থাকুক বা না থাকুক একই পর্দা।
             */
            if ($this->lock->until($credentials['identifier']) !== null) {
                $request->session()->put(self::LOCKED, $credentials['identifier']);

                throw $refused;
            }

            throw $this->withTriesLeft($refused, $credentials['identifier']);
        } catch (MfaCodeRequired $needsCode) {
            $user = $this->credentials->identify($credentials['identifier']);

            /*
             * ⭐ এই কম্পিউটার ৩০ দিনের বিশ্বাস পেয়েছে — কোড চাওয়া হয় না ([[TrustedComputers]])।
             * ⛔ কেবল যখন কোড **দেওয়াই হয়নি**; ভুল কোড দিলে বিশ্বাস থাকলেও সেটা ভুলই, আর খাতায় `wrong_code` বসে গেছে।
             */
            if ($user !== null && ! $needsCode->wasWrong && $this->trusted->recognises($user, $request)) {
                return $this->finish($request, $user, $credentials['identifier'], (bool) ($credentials['remember'] ?? false));
            }

            /*
             * ⭐ পাসওয়ার্ড মিলেছে — মানুষটা এখন অপেক্ষায়; কার্ড নাম-পাসওয়ার্ড আবার চায় না, কেবল কোড (নমুনা, পর্দা ১২)।
             * ⓘ `verify()` এই ব্যতিক্রম ছোঁড়ে কেবল পাসওয়ার্ড মেলার পরে, তাই এখানে মানুষটা প্রমাণিত।
             */
            if ($user !== null) {
                $request->session()->put(self::PENDING, [
                    'user' => $user->getKey(),
                    'identifier' => $credentials['identifier'],
                    'remember' => (bool) ($credentials['remember'] ?? false),
                    'passkey_ok' => (bool) ($credentials['passkey_ok'] ?? false),
                    'until' => now()->addMinutes(self::PENDING_MINUTES)->getTimestamp(),
                ]);
            }

            /*
             * দ্বিতীয় ধাপের ঘরটা দেখানো — কোড বাকি, বা ভুল।
             *
             * ── কেন সার্ভিস এই উত্তরটা বানায় না ─────────────────────
             * `back()->withInput()` ব্রাউজারের আকার। সার্ভিসটা সেটা
             * ফেরত দিলে API-র উত্তরেও HTML-এর অর্থ ঢুকে যেত — একটা
             * redirect, JSON-এর ছদ্মবেশে। তাই সার্ভিস একটা **ঘটনা**
             * জানায়, আর প্রতিটা দরজা নিজের ভাষায় তার উত্তর দেয়।
             *
             * ⚠️ ভুল কোড তালা বাড়ায়, কোড না দেওয়া বাড়ায় না — পার্থক্যটা
             * [[LoginLock::locked()]]-এ, আর সেটা ইচ্ছাকৃত: কোড না দেওয়া
             * লগইনের স্বাভাবিক প্রথম ধাপ, প্রতিবারই ঘটে।
             */
            return back()
                ->withInput($request->only('identifier', 'remember'))
                ->with('mfa', true)
                ->withErrors(['code' => $this->codeMessage($needsCode, $credentials['identifier'])]);
        }

        // ⭐ কোড দিয়ে ঢুকলেন আর টিক দিলেন — এই কম্পিউটার ৩০ দিন আর চাইবে না (নমুনা, পর্দা ১১)
        if ((bool) ($credentials['trust'] ?? false) && $this->mfa->isOn($user)) {
            $this->trusted->trust($user, $request, Device::name($request->userAgent()));
        }

        return $this->finish($request, $user, $credentials['identifier'], (bool) ($credentials['remember'] ?? false), (bool) ($credentials['passkey_ok'] ?? false));
    }

    /**
     * ⭐ দ্বিতীয় ধাপ — পাসওয়ার্ড আগেই মিলেছে, কার্ডে কেবল ছয় অঙ্ক (মালিকের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ১২)।
     *
     * ⛔ পাহারা প্রথম ধাপের সমান: রুটে একই `throttle:login`, তালা আগে, ভুল কোড তালা বাড়ায় ([[CredentialCheck::secondStep()]])।
     * অপেক্ষার আয়ু পাঁচ মিনিট — তারপর আবার পাসওয়ার্ড থেকে।
     */
    public function code(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['nullable', 'string', 'max:32'],
            'trust' => ['nullable', 'boolean'],
            // ⓘ ব্যাকআপ কোডের ঘর থেকে এল কি না — ভুল হলে কার্ড সেই ঘরেই ফেরে (পর্দা ১৩)
            'backup' => ['nullable', 'boolean'],
        ]);

        $pending = (array) $request->session()->get(self::PENDING, []);
        $user = $this->pendingUser($request);

        if ($user === null) {
            $request->session()->forget(self::PENDING);

            return redirect()->route('login')->withErrors(['identifier' => __('auth.two_step_expired')]);
        }

        $identifier = (string) $pending['identifier'];

        try {
            $this->credentials->secondStep($user, $identifier, (string) ($data['code'] ?? ''));
        } catch (MfaCodeRequired $needsCode) {
            /*
             * ⭐ এই ভুল কোডেই তালা পড়ল — কার্ড তালার পর্দা দেখায়, উল্টো-গণনাসহ (নমুনা, পর্দা ৫); অপেক্ষা শেষ। ⓘ আগে কার্ড
             * কোডের ঘরেই থেকে যেত, আর পরের চেষ্টায় তবে "বন্ধ" বলত — অথচ তালা পড়েছে এখনই।
             */
            if ($needsCode->wasWrong && $this->lock->until($identifier) !== null) {
                $request->session()->forget(self::PENDING);
                $request->session()->put(self::LOCKED, $identifier);

                return redirect()->route('login');
            }

            return redirect()->route('login')
                ->with(self::BACKUP, $request->boolean('backup'))
                ->withErrors(['code' => $this->codeMessage($needsCode, $identifier)]);
        } catch (ValidationException $refused) {
            $request->session()->forget(self::PENDING);

            if ($this->lock->until($identifier) !== null) {
                $request->session()->put(self::LOCKED, $identifier);
            }

            throw $refused;
        }

        $request->session()->forget(self::PENDING);

        /*
         * ⭐ Google / Microsoft / SSO-র পরে কোড মিলল — ⛔ টিকিট খরচ এখন, কোড মেলার পরে (NEXUS-এর শিক্ষা খ, ৮ ডিসেম্বর
         * ২০২৬): ভুল কোডে উপরের `catch` ফিরিয়ে দেয়, টিকিট অক্ষত থাকে। মেয়াদ গেলে বা জোড়া খুললে আবার গোড়া থেকে।
         */
        $sso = is_array($pending['sso'] ?? null) ? $pending['sso'] : null;

        if ($sso !== null && ! $this->sso->spend((string) $sso['ticket'], (int) $sso['company'])) {
            return redirect()->route('login')->withErrors(['sso' => __('auth.sso.expired', ['provider' => __('auth.sso.name.'.$sso['provider'])])]);
        }

        if ((bool) ($data['trust'] ?? false)) {
            $this->trusted->trust($user, $request, Device::name($request->userAgent()));
        }

        return $this->finish($request, $user, $identifier, (bool) ($pending['remember'] ?? false), (bool) ($pending['passkey_ok'] ?? false), $sso === null ? null : (string) $sso['journal']);
    }

    /**
     * ⭐ আঙুল বা মুখ — প্রশ্ন (নমুনা, পর্দা ৩, ১৭, ১৮)। ⓘ নাম ছাড়া; কম্পিউটার নিজেই নিজের চাবি দেখায় ([[PasskeyService::loginOptions()]])।
     */
    public function passkeyOptions(Request $request): JsonResponse
    {
        return response()->json($this->passkeys->loginOptions($request));
    }

    /**
     * ⭐ আঙুল বা মুখ — উত্তর মিলল তো ভিতরে (পর্দা ১৯-এর আগের ধাপ), না মিললে পর্দা ২০।
     *
     * ⛔ পর্দায় একটাই বার্তা — কোন চাবি অচেনা বা কোন অ্যাকাউন্ট বন্ধ, তা বলা হয় না ([[PasskeyRefused]])। ⓘ ব্যর্থতা
     * `login_history`-তে বসে না: সেটা পাসওয়ার্ডের তালা গোনে, আর চাবির পরিচয় (যা গোপন নয়) দিয়ে ভুল সই পাঠিয়ে অন্যের
     * পাসওয়ার্ড-তালা নামিয়ে দেওয়া যেত। রুটের throttle-ই দেয়াল।
     */
    public function passkey(Request $request): JsonResponse
    {
        try {
            $user = $this->passkeys->login($request, (array) $request->json()->all());
        } catch (PasskeyRefused $refused) {
            Log::info('passkey sign-in refused', ['reason' => $refused->reason, 'ip' => $request->ip()]);

            return response()->json(['message' => __('auth.card.passkey_failed')], 422);
        }

        $request->session()->forget([self::PENDING, self::LOCKED]);

        // ⓘ আগের ঢোকা — এই ঢোকা খাতায় বসার আগে পড়া ([[LastSignIn]])
        $last = $this->lastSignIn->lineFor($user);

        Auth::login($user);
        $request->session()->regenerate();
        $this->idle->start($request);

        $this->credentials->recordSuccess((string) ($user->login_id ?: ($user->email ?: $user->name)), $user);

        /*
         * ⭐ "স্বাগতম, রহিম ভাই" · "ড্যাশবোর্ড খুলছে…" · গত লগইন · "এটা আমি নই" — কার্ডে এক মুহূর্ত, তারপর পাতা (নমুনা, পর্দা ১৯)।
         */
        return response()->json([
            'redirect' => redirect()->intended(route('dashboard'))->getTargetUrl(),
            'welcome' => __('auth.card.welcome', ['name' => $user->name]),
            'last' => $last,
            'notMe' => route('me.devices', ['not_me' => 1]),
        ]);
    }

    /**
     * ⭐ "বদলান" — অপেক্ষার মানুষটা নন, অন্য কেউ ঢুকবেন (নমুনা, পর্দা ১২-এর নামের পাশের লিংক)। ⓘ তালার পর্দাও মোছে,
     * কিন্তু তালা নয় — তালা খাতা থেকে গোনা, সেশন থেকে নয়।
     */
    public function restart(Request $request): RedirectResponse
    {
        $request->session()->forget([self::PENDING, self::LOCKED, IdleClock::AFTER]);

        return redirect()->route('login');
    }

    /**
     * ⭐ "নাম বা পাসওয়ার্ড মেলেনি" + "আর ৪ বার চেষ্টা করা যাবে" (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ৪)।
     *
     * ⓘ কেবল ওয়েবের কার্ডে — API-র উত্তর আগের মতো ([[CredentialCheck]] ছোঁয়া হয়নি)। ⛔ সংখ্যাটা টাইপ করা নামের
     * ([[LoginLock::remaining()]]), তাই অচেনা নামেও একই সংখ্যা — কোনটা ভুল, নাম না পাসওয়ার্ড, তা-ও বলে না।
     */
    private function withTriesLeft(ValidationException $refused, string $identifier): ValidationException
    {
        $message = (string) ($refused->errors()['identifier'][0] ?? '');
        $left = $this->lock->remaining($identifier);

        if ($message !== __('auth.failed') || $left < 1) {
            return $refused;
        }

        return ValidationException::withMessages([
            'identifier' => $message.' '.trans_choice('auth.card.tries_left', $left, ['count' => $left]),
        ]);
    }

    /** ভুল কোডেও একই গোনা — ভুল কোড তালা বাড়ায়, তাই মানুষটা জানুন আর কতবার। "কোড দিন" প্রথমবারে কিছু যোগ হয় না। */
    private function codeMessage(MfaCodeRequired $needsCode, string $identifier): string
    {
        $left = $needsCode->wasWrong ? $this->lock->remaining($identifier) : 0;

        return $left < 1
            ? $needsCode->getMessage()
            : $needsCode->getMessage().' '.trans_choice('auth.card.tries_left', $left, ['count' => $left]);
    }

    /**
     * অপেক্ষার মানুষটা — সময় পেরোলে, অ্যাকাউন্ট বন্ধ হলে বা দুই ধাপ আর চালু না থাকলে null।
     */
    private function pendingUser(Request $request): ?User
    {
        $pending = $request->session()->get(self::PENDING);

        if (! is_array($pending) || (int) ($pending['until'] ?? 0) < now()->getTimestamp()) {
            return null;
        }

        $user = User::query()->find((int) ($pending['user'] ?? 0));

        return $user !== null && $user->is_active && $this->mfa->isOn($user) ? $user : null;
    }

    /**
     * ঢোকানো — সব দরজার শেষ ধাপ এক জায়গায়: সেশন, "মনে রাখুন", খাতা।
     */
    private function finish(Request $request, User $user, string $identifier, bool $remember, bool $passkeyOk = false, ?string $journal = null): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();

        // ⭐ লগইনের দরজা পেরোল — কোম্পানির নীতির মিনিটের ঘড়ি শুরু ([[IdleClock]], পর্দা ২৬)
        $this->idle->start($request);

        /*
         * ⭐ "মনে রাখুন" মানে আইডিও — মালিক, ২ অক্টোবর ২০২৬: *"mone rakun butam thakar poreo id aber likte hoy keno?"*
         * ⓘ বের হলেও পরের বার ঘরটায় আইডি বসানো থাকে (এক বছর, এনক্রিপ্ট করা কুকি); ⛔ পাসওয়ার্ড কখনো নয়।
         * বাক্স খালি রেখে ঢুকলে আগের মনে রাখা আইডিও মুছে যায় — অন্যের যন্ত্রে নিজের আইডি থেকে না যায়।
         */
        if ($journal !== null) {
            // ⓘ Google / Microsoft / SSO দিয়ে ঢোকা — নাম লেখা হয়নি, তাই "মনে রাখুন"-এর কুকি যেমন ছিল তেমন থাকে
        } elseif ($remember) {
            Cookie::queue(self::REMEMBERED_ID, $identifier, 60 * 24 * 365);
        } else {
            Cookie::queue(Cookie::forget(self::REMEMBERED_ID));
        }

        /*
         * সফল ঢোকাটাও খাতায়।
         *
         * `last_login_at` কেবল **শেষ** বারটা রাখে — পরেরটা আগেরটাকে
         * ঢেকে দেয়। তাই "গত সপ্তাহে ইনি কবে কবে ঢুকেছিলেন" প্রশ্নের
         * উত্তর ওই ঘরটায় কোনোদিন ছিল না।
         */
        $this->credentials->recordSuccess($journal ?? $identifier, $user);

        if ($this->offersPasskey($user, $passkeyOk)) {
            return redirect()->route('passkey.offer');
        }

        return redirect()->intended(route('dashboard'));
    }

    /**
     * ⭐ "পরের বার Windows Hello দিয়ে ঢুকবেন?" — পাসওয়ার্ডে ঢোকার পরে একবার (মালিকের নমুনা, পর্দা ১৪)।
     *
     * ⓘ কেবল যখন ব্রাউজার নিজে বলেছে এই কম্পিউটারে আঙুল/মুখ/PIN-এর তালা আছে (`passkey_ok`, ফর্মের লুকানো ঘর —
     * `isUserVerifyingPlatformAuthenticatorAvailable()`); নেই তো প্রশ্নও নেই, কারণ "হ্যাঁ" চাপলে কিছুই হত না।
     * ⛔ "আর জিজ্ঞেস করবেন না" (`passkey_offer_off_at`) চিরকালের — প্রোফাইল › আমার ডিভাইস থেকে নিজে চালু করা যায়।
     * ⓘ যেতে-চাওয়া ঠিকানা (`url.intended`) সেশনে থেকে যায় — প্রস্তাবের পরে সেখানেই।
     */
    private function offersPasskey(User $user, bool $passkeyOk): bool
    {
        // ⓘ কোম্পানির নীতি বন্ধ রাখলে প্রস্তাবও নেই (পর্দা ২৮; [[LoginWays]])
        return $passkeyOk && $user->getAttribute('passkey_offer_off_at') === null && $this->ways->passkeyFor($user);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
