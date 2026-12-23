<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Core\Security\CredentialCheck;
use App\Core\Security\IdleClock;
use App\Core\Security\InviteLinks;
use App\Core\Security\LastSignIn;
use App\Core\Security\LoginLock;
use App\Core\Security\MfaService;
use App\Core\Security\SingleSignOn;
use App\Core\Security\TrustedComputers;
use App\Core\Services\LoginJournal;
use App\Core\Support\CompanyContext;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Models\LoginAttempt;
use App\Models\SsoApp;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * ⭐ Google, Microsoft আর অফিসের SSO — লগইনের দরজা আর নিজের জোড়া (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬,
 * পর্দা ১, ২৪, ২৫, ২৭; [[SingleSignOn]])।
 *
 *   login.sso        (POST, দরজা)  কোন কোম্পানির অ্যাপ — লেখা ইমেইলের ডোমেইন বা একমাত্র অ্যাপ; তারপর provider-এর পাতা
 *   login.sso.back   (GET, খোলা)    provider ফেরত পাঠাল — প্রমাণ, জোড়া, দুই ধাপ, ভিতরে (বা কারণসহ লগইনের কার্ডে)
 *   me.sso.link      (POST, নিজের)  আবার পাসওয়ার্ড দিয়ে নিজের অ্যাকাউন্ট জোড়া শুরু
 *   me.sso.unlink    (DELETE, নিজের) আবার পাসওয়ার্ড দিয়ে নিজের জোড়া খোলা
 *
 * ⛔ পাহারা পাসওয়ার্ডের দরজার সমান: অ্যাকাউন্ট বন্ধ, কোম্পানিতে নেই, তালা পড়া — তিনটাতেই ফেরে; দুই ধাপ চালু থাকলে কোড
 * লাগে (বিশ্বস্ত কম্পিউটার ছাড়া); সফল আর ব্যর্থ দুটোই `login_history`-তে, provider-এর নামসহ (`google:…`)।
 */
final class SingleSignOnController extends Controller
{
    public function __construct(
        private readonly SingleSignOn $sso,
        private readonly CredentialCheck $credentials,
        private readonly LoginLock $lock,
        private readonly MfaService $mfa,
        private readonly TrustedComputers $trusted,
        private readonly IdleClock $idle,
        private readonly LastSignIn $lastSignIn,
        private readonly LoginJournal $journal,
        private readonly InviteLinks $invites,
    ) {}

    /** ⭐ Google / Microsoft / SSO বোতাম (পর্দা ১) → provider-এর পাতা (পর্দা ২৪) */
    public function start(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'string', Rule::in(SsoApp::PROVIDERS)],
            'identifier' => ['nullable', 'string', 'max:191'],
        ]);

        $request->session()->forget([LoginController::PENDING, LoginController::LOCKED, SingleSignOn::TICKET]);

        $companyId = $this->sso->companyFor($data['provider'], (string) ($data['identifier'] ?? ''));
        $url = $companyId === null ? null : $this->sso->start($request, SingleSignOn::LOGIN, $companyId, null, $data['provider']);

        if ($url === null) {
            return redirect()->route('login')
                ->withInput($request->only('identifier'))
                ->withErrors(['sso' => __('auth.sso.which', ['provider' => __('auth.sso.name.'.$data['provider'])])]);
        }

        return redirect()->away($url);
    }

    /**
     * ⭐ ফোনের অ্যাপ থেকে Google / Microsoft / SSO (RFC 8252) — অ্যাপ ফোনের browser-এ এই ঠিকানা খোলে, নিজের S256 challenge
     * আর ফোনের deviceId নিয়ে; এখান থেকে provider-এর পাতা। ⓘ GET, কারণ browser-এ খোলা হয় (OAuth-এর authorize-এর মতো);
     * নিজে কাউকে ঢোকায় না। না হলে অ্যাপে ফেরে কারণসহ (`?error=`)।
     */
    public function appStart(Request $request): RedirectResponse
    {
        $provider = PhoneInput::text($request, 'provider', '');
        $challenge = PhoneInput::text($request, 'challenge', '');
        $device = PhoneInput::text($request, 'device', '');
        $typed = mb_substr(PhoneInput::text($request, 'identifier', ''), 0, 191);
        $flavor = SingleSignOn::flavor($request->query('app'));

        if (! in_array($provider, SsoApp::PROVIDERS, true) || ! SingleSignOn::validChallenge($challenge) || ! SingleSignOn::validDevice($device)) {
            return redirect()->away(SingleSignOn::appReturn(['error' => 'bad_request'], $flavor));
        }

        $request->session()->forget([SingleSignOn::APP_SESSION, SingleSignOn::INVITE_SESSION]);

        $companyId = $this->sso->companyFor($provider, $typed);

        if ($companyId !== null) {
            $request->session()->put(SingleSignOn::APP_SESSION, ['challenge' => $challenge, 'device' => $device, 'flavor' => $flavor]);
        }

        $url = $companyId === null ? null : $this->sso->start($request, SingleSignOn::APP, $companyId, null, $provider);

        return redirect()->away($url ?? SingleSignOn::appReturn(['error' => 'which', 'provider' => $provider], $flavor));
    }

    /**
     * ⭐ provider ফেরত পাঠাল (পর্দা ২৫) — মিললে সরাসরি ভিতরে ("স্বাগতম"), না মিললে কারণসহ লগইনের কার্ডে।
     */
    public function back(Request $request): RedirectResponse|View
    {
        // ⓘ কোন অ্যাপ — back() সেশনের যাত্রাটা তুলে নেয়, তাই আগেই পড়া
        $trip = $request->session()->get(SingleSignOn::APP_SESSION);
        $flavor = SingleSignOn::flavor(is_array($trip) ? ($trip['flavor'] ?? null) : null);
        $out = $this->sso->back($request);
        $provider = $out['provider'];
        $name = $provider === '' ? __('auth.sso.name.any') : __('auth.sso.name.'.$provider);

        if ($out['purpose'] === SingleSignOn::LINK) {
            return isset($out['error'])
                ? redirect()->route('me.devices')->withErrors(['sso' => __('auth.sso.link_'.$out['error'], ['provider' => $name])])
                : redirect()->route('me.devices')->with('status', __('auth.sso.linked', ['provider' => $name]));
        }

        if ($out['purpose'] === SingleSignOn::INVITE) {
            return $this->inviteBack($request, $out, $name);
        }

        /*
         * ⭐ অ্যাপের যাত্রা — ব্রাউজারে কেউ ঢোকেন না; টিকিট অ্যাপে যায় নিজের scheme-এ, আর অ্যাপ সেটা নিজের verifier দিয়ে
         * টোকেনে বদলায় ([[AuthController::sso()]] — সেখানে বন্ধ অ্যাকাউন্ট, তালা আর দুই ধাপ)। ⓘ না মেলার খাতা ব্রাউজারের মতোই।
         */
        if ($out['purpose'] === SingleSignOn::APP) {
            if (isset($out['error'])) {
                if (in_array($out['error'], ['refused', 'not_linked'], true)) {
                    $this->journal->failed(
                        ($provider ?: 'sso').':'.($out['subject'] ?? 'refused'),
                        null,
                        $out['error'] === 'not_linked' ? LoginAttempt::SSO_NOT_LINKED : LoginAttempt::SSO_REFUSED,
                    );
                }

                return redirect()->away(SingleSignOn::appReturn(['error' => $out['error'], 'provider' => $provider], $flavor));
            }

            return redirect()->away(SingleSignOn::appReturn(['code' => (string) $out['ticket'], 'provider' => $provider], $flavor));
        }

        if (isset($out['error'])) {
            if (in_array($out['error'], ['refused', 'not_linked'], true)) {
                $this->journal->failed(
                    ($provider ?: 'sso').':'.($out['subject'] ?? 'refused'),
                    null,
                    $out['error'] === 'not_linked' ? LoginAttempt::SSO_NOT_LINKED : LoginAttempt::SSO_REFUSED,
                );
            }

            return $this->refused($out['error'], $provider, $name);
        }

        $company = (int) $out['company'];
        // ⛔ মানুষটাকে তোলা হয় কেবল এই কোম্পানির সদস্যদের মধ্যে থেকে — ছাঁকনিটা কোয়েরিতেই, পরে মিলিয়ে দেখায় নয়
        //    (EveryUserListAsksWhichCompanyTest; সদস্য না হলে নিচে "off" — canAccessCompany-র একই উত্তর)
        $user = User::query()->whereHas('companies', fn ($q) => $q->whereKey($company))->find((int) $out['user']);

        // ⛔ বন্ধ অ্যাকাউন্ট, কোম্পানিতে আর নেই, বা কোম্পানি উপায়টা বন্ধ করেছে — একই উত্তর
        if ($user === null || ! $user->is_active || ! $user->canAccessCompany($company) || ! $this->sso->stillOffered($company, (int) $out['link'])) {
            $this->journal->failed($provider.':'.($user?->login_id ?: $user?->email ?: 'unknown'), $user, LoginAttempt::SSO_OFF);

            return $this->refused('off', $provider, $name);
        }

        $lockName = (string) ($user->login_id ?: $user->email);
        $journalName = $provider.':'.$lockName;

        // ⛔ পাসওয়ার্ডে তালা পড়া অ্যাকাউন্ট SSO দিয়েও খোলে না — তালা মানুষের, দরজার নয়
        if ($this->lock->until($lockName) !== null) {
            $this->journal->failed($journalName, $user, LoginAttempt::LOCKED);
            $request->session()->put(LoginController::LOCKED, $lockName);

            return redirect()->route('login');
        }

        $ticket = ['ticket' => (string) $out['ticket'], 'company' => $company, 'provider' => $provider, 'journal' => $journalName];

        /*
         * ⭐ দুই ধাপ চালু — কার্ডে কোড (পর্দা ১২), টিকিট সেশনে অপেক্ষায়। ⛔ টিকিট খরচ হয় কোড মেলার পরে
         * ([[LoginController::code()]]); ভুল কোডে টিকিট থাকে, পাঁচ মিনিট পর্যন্ত।
         */
        if ($this->mfa->isOn($user) && ! $this->trusted->recognises($user, $request)) {
            $request->session()->put(LoginController::PENDING, [
                'user' => $user->getKey(),
                'identifier' => $lockName,
                'remember' => false,
                'passkey_ok' => false,
                'until' => now()->addMinutes(LoginController::PENDING_MINUTES)->getTimestamp(),
                'sso' => $ticket,
            ]);

            return redirect()->route('login');
        }

        if (! $this->sso->spend($ticket['ticket'], $company)) {
            return $this->refused('expired', $provider, $name);
        }

        return $this->welcome($request, $user, $journalName, $provider, $out['email'] ?? null);
    }

    /**
     * ⭐ "স্বাগতম" — নাম, অ্যাকাউন্ট · provider, গত লগইন, "এটা আমি নই"; এক মুহূর্ত পরে পাতা (নমুনা, পর্দা ২৫)।
     * ⓘ দুই ধাপের পরের পথটা [[LoginController::code()]]-এ — সেখানে সাধারণ শেষ ধাপ।
     */
    private function welcome(Request $request, User $user, string $journalName, string $provider, ?string $email): View
    {
        $last = $this->lastSignIn->lineFor($user);

        Auth::login($user);
        $request->session()->regenerate();
        $this->idle->start($request);
        $this->credentials->recordSuccess($journalName, $user);

        return view('auth.signin', [
            'step' => 'sso_welcome',
            'who' => $user,
            'provider' => __('auth.sso.name.'.$provider),
            'email' => $email,
            'last' => $last,
            'next' => redirect()->intended(route('dashboard'))->getTargetUrl(),
        ]);
    }

    /**
     * ⭐ আমন্ত্রণের লিংক থেকে জোড়া শেষ (নমুনা, ৯ ডিসেম্বর ২০২৬, পর্দা ৪) — জুড়লে লগইন পাতায় "… যুক্ত হলো"; ⛔ ঢোকানো নয়।
     * ⓘ না জুড়লে আর লিংক তখনো খোলা — লিংকের পর্দায় কারণসহ, আবার চেষ্টা; লিংক আর না চললে পর্দা ৫।
     *
     * @param  array{provider: string, error?: string, email?: string|null}  $out
     */
    private function inviteBack(Request $request, array $out, string $name): RedirectResponse|View
    {
        $trip = (array) $request->session()->pull(SingleSignOn::INVITE_SESSION, []);
        $token = (string) ($trip['token'] ?? '');

        if (! isset($out['error'])) {
            return redirect()->route('login')->with('invite_done', ['how' => $out['provider'], 'email' => $out['email'] ?? null]);
        }

        if ($out['error'] !== 'invite_dead' && $this->invites->open($token) !== null) {
            return redirect()->route('invite.show', $token)
                ->withErrors(['sso' => __('auth.sso.link_'.$out['error'], ['provider' => $name])]);
        }

        return InviteController::deadCard($this->journal, $token);
    }

    /** ⭐ না মিললে কারণসহ বার্তা, "অন্য … অ্যাকাউন্ট", তারপর "অথবা" আর পাসওয়ার্ড (নমুনা, পর্দা ২৫-এর নিচের অর্ধেক) */
    private function refused(string $why, string $provider, string $name): RedirectResponse
    {
        $known = ['expired', 'cancelled', 'off', 'refused', 'not_linked'];

        return redirect()->route('login')
            ->with('sso_again', in_array($provider, SsoApp::PROVIDERS, true) ? $provider : null)
            ->withErrors(['sso' => __('auth.sso.'.(in_array($why, $known, true) ? $why : 'refused'), ['provider' => $name])]);
    }

    /**
     * ⭐ নিজের Google / Microsoft / SSO অ্যাকাউন্ট জোড়া — আমার ডিভাইস পাতা থেকে, ⛔ আবার পাসওয়ার্ড দিয়ে (NEXUS-এর
     * MfaController-এর একই নিয়ম: খোলা ব্রাউজারে বসা অন্য কেউ নিজের অ্যাকাউন্ট জুড়ে দিতে পারেন না)।
     */
    public function link(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'provider' => ['required', 'string', Rule::in(SsoApp::PROVIDERS)],
            'password' => ['required', 'string'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $companyId = (int) CompanyContext::id();
        $name = __('auth.sso.name.'.$data['provider']);

        if (! Hash::check($data['password'], (string) $user->getAuthPassword())) {
            return redirect()->route('me.devices')->withErrors(['sso_password' => __('auth.sso.password_wrong')]);
        }

        $url = $this->sso->start($request, SingleSignOn::LINK, $companyId, (int) $user->getKey(), $data['provider']);

        if ($url === null) {
            return redirect()->route('me.devices')->withErrors(['sso' => __('auth.sso.link_off', ['provider' => $name])]);
        }

        return redirect()->away($url);
    }

    /** ⭐ নিজের জোড়া খোলা — ⛔ আবার পাসওয়ার্ড, কেবল নিজের সারি, এই কোম্পানির; অন্যের public_id-তে ৪০৪ */
    public function unlink(Request $request, string $link): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string']]);

        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($data['password'], (string) $user->getAuthPassword())) {
            return redirect()->route('me.devices')->withErrors(['sso_password' => __('auth.sso.password_wrong')]);
        }

        abort_unless($this->sso->unlink($user, (int) CompanyContext::id(), $link), 404);

        return redirect()->route('me.devices')->with('status', __('auth.sso.unlinked'));
    }
}
