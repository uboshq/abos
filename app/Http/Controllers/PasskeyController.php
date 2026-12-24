<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Core\Security\LoginWays;
use App\Core\Security\MfaService;
use App\Core\Security\PasskeyRefused;
use App\Core\Security\PasskeyService;
use App\Core\Security\SingleSignOn;
use App\Core\Security\TrustedComputers;
use App\Core\Support\CompanyContext;
use App\Core\Support\Device;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Api\MeDevicesController;
use App\Models\SsoApp;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * ⭐ আঙুল বা মুখ চালু করা, আর "আমার ডিভাইস ও লগইন" — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬ (পর্দা ১৪–১৬, ২৭)।
 *
 * ⓘ সবই নিজের অ্যাকাউন্টে, নিজের সিদ্ধান্ত — দুই ধাপের লগইনের মতোই ([[MfaController]])। পর্দাগুলো লগইনের একই কাচের কার্ডে
 * (ABOS-এর নিজের নকশা; নকল চেহারায় ঢোকে না — মালিক, ২৮ নভেম্বর ২০২৬)।
 *
 * ⛔ কিছুই নতুন করে লেখা নয়: ফোনের তালিকা আর বের করা [[MeDevicesController]]-এর, বিশ্বস্ত কম্পিউটার [[TrustedComputers]]-এর,
 * ব্যাকআপ কোড [[MfaController::codes()]]-এর। এখানে কেবল এক পাতায় জোড়া।
 */
class PasskeyController extends Controller
{
    public function __construct(
        private readonly PasskeyService $passkeys,
        private readonly TrustedComputers $trusted,
        private readonly MfaService $mfa,
        private readonly LoginWays $ways,
    ) {}

    /** পর্দা ১৪ — "পরের বার Windows Hello দিয়ে ঢুকবেন?" */
    public function offer(Request $request): View|RedirectResponse
    {
        // ⓘ কোম্পানির নীতি বন্ধ (পর্দা ২৮; [[LoginWays]]) — প্রস্তাব নেই, সোজা যেখানে যাচ্ছিলেন
        if (! $this->ways->passkeyHere()) {
            return redirect()->intended(route('dashboard'));
        }

        return view('auth.signin', [
            'step' => 'passkey_offer',
            'pageTitle' => __('auth.card.passkey_icon'),
            'who' => $this->user($request),
            'lock' => $this->lockName($request),
        ]);
    }

    /** "এখন না" — যেখানে যেতে চেয়েছিলেন সেখানে; পরের পাসওয়ার্ড-লগইনে আবার জিজ্ঞেস */
    public function later(): RedirectResponse
    {
        return redirect()->intended(route('dashboard'));
    }

    /** "আর জিজ্ঞেস করবেন না" — চিরকালের; চালু করা যায় আমার ডিভাইস থেকে */
    public function never(Request $request): RedirectResponse
    {
        $this->user($request)->forceFill(['passkey_offer_off_at' => now()])->save();

        return redirect()->intended(route('dashboard'));
    }

    /** চালু করার প্রশ্ন — JSON */
    public function options(Request $request): JsonResponse
    {
        // ⛔ কোম্পানির নীতি বন্ধ — নতুন চাবি নয় (পর্দা ২৮)
        abort_unless($this->ways->passkeyHere(), 403);

        return response()->json($this->passkeys->registrationOptions($this->user($request), $request));
    }

    /**
     * চালু করা — মিললে পর্দা ১৬ (প্রস্তাব থেকে) বা তালিকা (আমার ডিভাইস থেকে); না মিললে ৪২২, পর্দা নিজেই ভুল দেখায়।
     */
    public function store(Request $request): JsonResponse
    {
        $user = $this->user($request);
        abort_unless($this->ways->passkeyHere(), 403);

        try {
            $key = $this->passkeys->register($user, $request, (array) $request->json()->all(), Device::name($request->userAgent()));
        } catch (PasskeyRefused $refused) {
            Log::info('passkey add refused', ['reason' => $refused->reason, 'user' => $user->getKey()]);

            return response()->json(['message' => __('auth.card.passkey_add_failed')], 422);
        }

        $to = $request->query('from') === 'devices'
            ? route('me.devices')
            : route('passkey.done', ['key' => $key->public_id]);

        if ($request->query('from') === 'devices') {
            $request->session()->flash('status', __('auth.card.passkey_on_title'));
        }

        return response()->json(['redirect' => $to]);
    }

    /** পর্দা ১৬ — "আঙুল বা মুখ চালু হয়েছে · এই কম্পিউটার: Chrome · Windows · ৭ ডিসেম্বর" */
    public function done(Request $request): View|RedirectResponse
    {
        $key = $this->user($request)->passkeys()->where('public_id', PhoneInput::text($request, 'key'))->first();

        if ($key === null) {
            return redirect()->route('me.devices');
        }

        return view('auth.signin', [
            'step' => 'passkey_on',
            'pageTitle' => __('auth.card.passkey_on_title'),
            'passkey' => $key,
        ]);
    }

    /**
     * পর্দা ২৭ — প্রোফাইল › আমার ডিভাইস ও লগইন: আঙুল/মুখের চাবি, ফোন, বিশ্বস্ত কম্পিউটার, Authenticator, ব্যাকআপ কোড।
     */
    public function devices(Request $request, MeDevicesController $phones, SingleSignOn $sso): View
    {
        $user = $this->user($request);

        return view('auth.signin', [
            'step' => 'devices',
            'wide' => true,
            'pageTitle' => __('auth.devices.title'),
            'passkeys' => $this->passkeys->liveFor($user),
            'phones' => $phones->listFor($user),
            'computers' => $this->trusted->liveFor($user),
            'twoStep' => $this->mfa->isOn($user),
            'codesLeft' => $this->mfa->recoveryCodesLeft($user),
            // ⓘ কোম্পানির নীতি বন্ধ — "যোগ করুন" নেই; পুরনো চাবি তালিকায় থাকে, বাদ দেওয়া যায় (পর্দা ২৮)
            'passkeyAllowed' => $this->ways->passkeyHere(),
            // ⭐ "এটা আমি নই" — মিলে যাওয়ার পর্দার শেষ প্রবেশ চিনতে পারেননি (পর্দা ১৯): কী করবেন, উপরে লাল ঘরে
            'notMe' => $request->query('not_me') === '1',
            // ⭐ নিজের Google / Microsoft / SSO জোড়া, আর এই কোম্পানিতে চালু provider ([[SingleSignOn]])
            'ssoLinks' => $sso->linksOf($user, (int) CompanyContext::id()),
            'ssoWays' => array_values(array_filter(SsoApp::PROVIDERS,
                fn (string $p) => $sso->app((int) CompanyContext::id(), $p) !== null)),
        ]);
    }

    /** একটা আঙুল/মুখের চাবি বাতিল */
    public function destroy(Request $request, string $passkey): RedirectResponse
    {
        abort_unless($this->passkeys->forget($this->user($request), $passkey), 404);

        return redirect()->route('me.devices')->with('status', __('auth.devices.removed'));
    }

    /** একটা ফোন বের করা — [[MeDevicesController::signOut()]]-এর একই পথ (অ্যাপের `DELETE /me/devices/{id}`) */
    public function signOutPhone(Request $request, string $device, MeDevicesController $phones): RedirectResponse
    {
        abort_unless($phones->signOut($this->user($request), $device), 404);

        return redirect()->route('me.devices')->with('status', __('auth.devices.removed'));
    }

    /** একটা বিশ্বস্ত কম্পিউটার বাতিল — এর পরে সেখানে আবার ছয় অঙ্ক চাওয়া হবে */
    public function forgetComputer(Request $request, string $computer): RedirectResponse
    {
        abort_unless($this->trusted->forget($this->user($request), $computer), 404);

        return redirect()->route('me.devices')->with('status', __('auth.devices.removed'));
    }

    /**
     * কম্পিউটারের নিজের তালার নাম — প্রস্তাবের শিরোনামে (নমুনা: "Windows Hello দিয়ে ঢুকবেন?")।
     * ⓘ User-Agent কেবল নাম বাছে; কিছু আটকায় না, তাই ভুল হলেও ক্ষতি নেই — সাধারণ নামে ফেরে।
     */
    private function lockName(Request $request): string
    {
        $ua = (string) $request->userAgent();

        return match (true) {
            str_contains($ua, 'Windows') => __('auth.card.lock_windows'),
            str_contains($ua, 'Mac OS') || str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => __('auth.card.lock_apple'),
            default => __('auth.card.lock_other'),
        };
    }

    private function user(Request $request): User
    {
        $user = $request->user();

        abort_unless($user instanceof User, 403);

        return $user;
    }
}
