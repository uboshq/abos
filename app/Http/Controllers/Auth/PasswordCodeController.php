<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Core\Engines\Audit\AuditEngine;
use App\Core\Security\CredentialCheck;
use App\Core\Security\PasswordResetCodes;
use App\Core\Support\MailReach;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RefuseInactiveAccounts;
use App\Models\User;
use App\Notifications\PasswordResetCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ পাসওয়ার্ড ভুলে গেলে — নাম → কোড → নতুন পাসওয়ার্ড, লগইনের একই কার্ডে (মালিকের অনুমোদিত নমুনা, ৭ ডিসেম্বর ২০২৬,
 * পর্দা ৬–৮)।
 *
 * ── পুরনো লিংকের পথের চারটা সিদ্ধান্ত এখানেও, হুবহু ─────────────────────
 * ([[PasswordResetController]]-এর মাথায় লেখা)
 * **১ · নাম থাকুক বা না থাকুক, উত্তর একই।** অচেনা নামেও কোডের পর্দা আসে, আর কোনো কোড সেখানে মেলে না।
 * **২ · বদলের পরে ঢোকানো হয় না** — নইলে ইমেইল দখল করেই দুই ধাপ এড়ানো যেত। মানুষ স্বাভাবিক দরজা দিয়ে ঢোকেন।
 * **৩ · `remember_token`, ফোনের টোকেন আর বিশ্বস্ত কম্পিউটার সব বাতিল** ([[RefuseInactiveAccounts::revokeStandingAccess()]])
 *     — নমুনার "বদলানোর পর অন্য সব ডিভাইস থেকে বের করে দেওয়া হবে"।
 * **৪ · খাতায় `password_reset`** — মালিকের হাতে বসানো (`password_set`) থেকে আলাদা।
 *
 * ── যা নতুন ──────────────────────────────────────────────────────────
 * নাম চাওয়া হয় লগইনের মতোই — ইমেইল, মোবাইল বা ব্যবহারকারী ([[CredentialCheck::identify()]]); কোড যায় তাঁর খাতার
 * ইমেইলে। কোডের নিয়ম [[PasswordResetCodes]]-এ (৫ মিনিট, একবার, পাঁচ ভুলে মরে, ছাপ কেবল)। ⛔ সেশনেও ভুল গোনা হয় —
 * অচেনা নামে কোনো কোড নেই, তবু সেখানেও পাঁচ ভুলে পর্দা গোড়ায় ফেরে, তাই আচরণ দেখে নাম চেনা যায় না।
 *
 * ⓘ throttle রুটে ([[routes/auth.php]]): পাঠানো মিনিটে ৫ (লিংকের পথের সাথে একই থলে), কোড আর বদল মিনিটে ১০।
 */
class PasswordCodeController extends Controller
{
    /** সেশনে যাত্রার অবস্থা — নাম, কে (থাকলে), কবে পাঠানো, কয়টা ভুল, কবে কোড মিলল। */
    public const JOURNEY = 'login.reset';

    /** কোড মেলার পর নতুন পাসওয়ার্ড দেওয়ার সময়। */
    public const NEW_PASSWORD_MINUTES = 10;

    public function __construct(
        private readonly CredentialCheck $credentials,
        private readonly PasswordResetCodes $codes,
        private readonly AuditEngine $audit,
    ) {}

    /** ধাপ ১ → ২: নাম নেওয়া, কোড পাঠানো (থাকলে), আর সবসময় কোডের পর্দা। */
    public function send(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'identifier' => ['required', 'string', 'max:191'],
        ]);

        // ⛔ চিঠি যাবে না তো "পাঠানো হয়েছে" বলা নয় — লিংকের পথের একই নিয়ম ([[NoScreenPromisesALetterItCannotSendTest]])
        if (MailReach::silent()) {
            return back()->withInput()->withErrors(['identifier' => __('core.profile.email_no_mailer')]);
        }

        $user = $this->reachable($data['identifier']);

        $request->session()->put(self::JOURNEY, [
            'identifier' => $data['identifier'],
            'user' => $user?->getKey(),
            'sent_at' => now()->getTimestamp(),
            'tries' => 0,
            'verified_at' => null,
        ]);

        $this->mail($user);

        return redirect()->route('password.code');
    }

    /** ধাপ ২-এর পর্দা। */
    public function showCode(Request $request): View|RedirectResponse
    {
        $journey = $this->journey($request);

        if ($journey === null) {
            return redirect()->route('password.request');
        }

        return view('auth.signin', [
            'step' => 'forgot_code',
            'sentTo' => $this->sentTo((string) $journey['identifier']),
            'resendIn' => max(0, (int) $journey['sent_at'] + PasswordResetCodes::RESEND_SECONDS - now()->getTimestamp()),
        ]);
    }

    /** "আবার পাঠান" — এক মিনিট পরে, একই নামে। */
    public function again(Request $request): RedirectResponse
    {
        $journey = $this->journey($request);

        if ($journey === null) {
            return redirect()->route('password.request');
        }

        if ((int) $journey['sent_at'] + PasswordResetCodes::RESEND_SECONDS > now()->getTimestamp()) {
            return redirect()->route('password.code');
        }

        if (MailReach::silent()) {
            return redirect()->route('password.code')->withErrors(['code' => __('core.profile.email_no_mailer')]);
        }

        $user = $this->reachable((string) $journey['identifier']);

        $request->session()->put(self::JOURNEY, [...$journey, 'user' => $user?->getKey(), 'sent_at' => now()->getTimestamp(), 'tries' => 0]);

        $this->mail($user);

        return redirect()->route('password.code')->with('code_sent_again', true);
    }

    /** ধাপ ২ → ৩: কোড মেলানো। */
    public function check(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:32'],
        ]);

        $journey = $this->journey($request);

        if ($journey === null) {
            return redirect()->route('password.request');
        }

        $journey['tries'] = (int) $journey['tries'] + 1;

        // ⛔ পাঁচ ভুলে যাত্রা গোড়ায় — নাম থাকুক বা না থাকুক একই (উপরের নোট)
        if ($journey['tries'] > PasswordResetCodes::MAX_TRIES) {
            $request->session()->forget(self::JOURNEY);

            return redirect()->route('password.request')->withErrors(['identifier' => __('auth.reset_code_dead')]);
        }

        $user = $journey['user'] !== null ? User::query()->whereKey((int) $journey['user'])->first() : null;

        if ($user === null || ! $this->codes->check($user, $data['code'])) {
            $request->session()->put(self::JOURNEY, $journey);

            return redirect()->route('password.code')->withErrors(['code' => __('auth.reset_code_wrong')]);
        }

        $request->session()->put(self::JOURNEY, [...$journey, 'verified_at' => now()->getTimestamp()]);

        return redirect()->route('password.code.new');
    }

    /** ধাপ ৩-এর পর্দা — কেবল কোড মেলার পরে, দশ মিনিটের মধ্যে। */
    public function showNew(Request $request): View|RedirectResponse
    {
        if ($this->verifiedUser($request) === null) {
            return redirect()->route('password.request');
        }

        // ⓘ টাইপ করা নামটা লুকানো username ঘরে — পাসওয়ার্ড-ম্যানেজার নতুনটা ঠিক নামের নিচে রাখে (কোড মেলার পরে, তাই নিরাপদ)
        return view('auth.signin', ['step' => 'forgot_new', 'typed' => (string) $this->journey($request)['identifier']]);
    }

    /** নতুন পাসওয়ার্ড বসানো। */
    public function store(Request $request): RedirectResponse
    {
        $user = $this->verifiedUser($request);

        if ($user === null) {
            return redirect()->route('password.request')->withErrors(['identifier' => __('auth.reset_code_dead')]);
        }

        $data = $request->validate([
            // ⛔ কর্মীর দরজার সমান নিয়ম — ৮ অক্ষর (বড় ক্ষমতায় ১২, [[LongerForTopRoles]]), অক্ষর ও সংখ্যা, ফাঁসের তালিকা ([[NoDoorIsWeakerThanTheStaffDoorTest]])
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()->uncompromised(), \App\Core\Security\LongerForTopRoles::for($user)],
        ]);

        // ⭐ "আগের পাসওয়ার্ড চলবে না" (নমুনা, পর্দা ৮) — একই পাসওয়ার্ড আবার বসালে রিসেটের কোনো মানে থাকত না
        if (Hash::check($data['password'], (string) $user->getAuthPassword())) {
            throw ValidationException::withMessages(['password' => __('auth.reset_same_password')]);
        }

        // ⓘ `hashed` cast — সাদা লেখাটাই দিতে হয় ([[PasswordResetController::store()]]-এর একই সতর্কতা)
        $user->forceFill([
            'password' => $data['password'],
            'remember_token' => Str::random(60),
        ])->save();

        $this->audit->recordAction($user, 'password_reset');
        RefuseInactiveAccounts::revokeStandingAccess($user);

        $request->session()->forget(self::JOURNEY);

        // ⛔ ঢোকানো নয় — স্বাভাবিক দরজায়, যেখানে দুই ধাপ আগের মতোই চায়
        return redirect()->route('login')->with('password_reset', true);
    }

    /**
     * চিঠি যাওয়ার মতো মানুষ — চালু, আর ইমেইল আছে। নইলে null, আর পর্দা তবু একই।
     */
    private function reachable(string $identifier): ?User
    {
        $user = $this->credentials->identify($identifier);

        return $user !== null && $user->is_active && filled($user->email) ? $user : null;
    }

    private function mail(?User $user): void
    {
        if ($user === null) {
            return;
        }

        $code = $this->codes->issue($user);

        // ⓘ null মানে এক মিনিটের মধ্যে আবার চাওয়া — চিঠি যায় না, আগেরটা এখনো চলে
        if ($code !== null) {
            $user->notify(new PasswordResetCode($code));
        }
    }

    /**
     * পর্দায় কোথায় গেল — টাইপ করা ইমেইল হলে সেটাই ঢেকে, নইলে সাধারণ কথা।
     *
     * ⛔ নাম বা মোবাইল দিলে তাঁর খাতার ইমেইল দেখানো হয় না, ঢেকেও নয় — "a•••@x.com" দেখালেই বোঝা যেত নামটা আছে,
     * আর ঠিকানার অর্ধেকও ফাঁস হত। টাইপ করা ইমেইল ঢেকে দেখানোয় নতুন কিছু জানা যায় না।
     */
    private function sentTo(string $identifier): string
    {
        $identifier = trim($identifier);

        if (! str_contains($identifier, '@')) {
            return __('auth.reset_code_sent_generic');
        }

        [$local, $domain] = explode('@', $identifier, 2);

        return __('auth.reset_code_sent_to', ['address' => mb_substr($local, 0, 1).'•••••@'.$domain]);
    }

    /** @return array<string, mixed>|null */
    private function journey(Request $request): ?array
    {
        $journey = $request->session()->get(self::JOURNEY);

        return is_array($journey) && isset($journey['identifier'], $journey['sent_at']) ? $journey : null;
    }

    private function verifiedUser(Request $request): ?User
    {
        $journey = $this->journey($request);

        if ($journey === null || $journey['verified_at'] === null || $journey['user'] === null) {
            return null;
        }

        if ((int) $journey['verified_at'] + self::NEW_PASSWORD_MINUTES * 60 < now()->getTimestamp()) {
            return null;
        }

        $user = User::query()->whereKey((int) $journey['user'])->first();

        return $user !== null && $user->is_active ? $user : null;
    }
}
