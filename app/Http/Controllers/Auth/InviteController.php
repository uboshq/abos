<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Core\Engines\Audit\AuditEngine;
use App\Core\Security\InviteLinks;
use App\Core\Security\SingleSignOn;
use App\Core\Services\LoginJournal;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RefuseInactiveAccounts;
use App\Models\Company;
use App\Models\LoginAttempt;
use App\Models\SsoApp;
use App\Models\User;
use App\Models\UserInvite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

/**
 * ⭐ লগইনের আমন্ত্রণ — যাঁকে লিংক পাঠানো হলো, তাঁর দিক (নমুনা, ৯ ডিসেম্বর ২০২৬, পর্দা ২–৫; [[InviteLinks]])।
 *
 *   invite.show      (GET)  লিংক খোলা — "স্বাগতম", জোড়ার বোতাম (কোম্পানিতে চালু যেগুলো), অথবা নিজের পাসওয়ার্ড
 *   invite.password  (POST) নিজের পাসওয়ার্ড — কর্মীর দরজার সমান নিয়ম; লিংক খরচ; ⛔ ঢোকানো নয়, লগইন পাতায়
 *   invite.sso       (POST) Google / Microsoft / অফিসের SSO জোড়া শুরু — ফেরায় [[SingleSignOn::INVITE]]; জোড়া আর খরচ একসাথে
 *
 * ── ⛔ ঢোকানো হয় না ──────────────────────────────────────────────────
 * পাসওয়ার্ড বসানো বা জোড়ার পরে মানুষটি লগইন পাতায় যান, আর সেখানে স্বাভাবিক দরজা — দুই ধাপ, তালা, কোম্পানির নীতি সব
 * আগের মতো ([[PasswordCodeController::store()]]-এর একই সিদ্ধান্ত ২)। লিংকটা দরজা নয়, কেবল চাবি বানানোর পথ।
 *
 * ── ⛔ লিংক আর চলে না — একটাই উত্তর ─────────────────────────────────
 * মেয়াদ শেষ, আগেই ব্যবহার, বাতিল, অ্যাকাউন্ট বন্ধ বা কোম্পানিতে আর নেই — সব একই পর্দা (পর্দা ৫); কোনটা, তা বলা হয় না।
 * প্রতিটা ঢোকার খাতায় (`invite:` + চাবির ছাপের ১২ অক্ষর — চাবি নিজে নয়)।
 */
final class InviteController extends Controller
{
    public function __construct(
        private readonly InviteLinks $invites,
        private readonly SingleSignOn $sso,
        private readonly AuditEngine $audit,
        private readonly LoginJournal $journal,
    ) {}

    public function show(Request $request, string $token): View
    {
        [$invite, $user] = $this->openOrNull($token);

        if ($invite === null || $user === null) {
            return $this->dead($token);
        }

        $company = (int) $invite->company_id;

        return view('auth.signin', [
            'step' => 'invite',
            'pageTitle' => __('auth.invite.page_title'),
            'token' => $token,
            'who' => $user,
            'companyName' => Company::query()->whereKey($company)->first()?->name() ?? '',
            'until' => $invite->expires_at,
            // ⓘ কেবল এই কোম্পানিতে চালু আর চাবি বসানো উপায় — নমুনার তিন বোতামের যেগুলো আছে
            'ssoWays' => array_values(array_filter(SsoApp::PROVIDERS, fn (string $p): bool => $this->sso->app($company, $p) !== null)),
            'twoStep' => (bool) $user->two_step_required,
        ]);
    }

    public function password(Request $request, string $token): RedirectResponse|View
    {
        [$invite, $user] = $this->openOrNull($token);

        if ($invite === null || $user === null) {
            return $this->dead($token);
        }

        $data = $request->validate([
            // ⛔ কর্মীর দরজার সমান নিয়ম — ৮ অক্ষর (বড় ক্ষমতায় ১২, [[LongerForTopRoles]]), অক্ষর ও সংখ্যা, ফাঁসের তালিকা ([[NoDoorIsWeakerThanTheStaffDoorTest]])
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()->uncompromised(), \App\Core\Security\LongerForTopRoles::for($user)],
        ]);

        // ⛔ খরচ আর পাসওয়ার্ড একসাথে — দুই ট্যাবে একসাথে চাপলে একটাই জেতে, হারাটা কিছু বদলায় না
        $set = DB::transaction(function () use ($invite, $user, $data): bool {
            if (! $this->invites->spend($invite, UserInvite::PASSWORD)) {
                return false;
            }

            // ⓘ `hashed` cast — সাদা লেখাটাই দিতে হয় ([[PasswordResetController::store()]]-এর একই সতর্কতা)
            $user->forceFill(['password' => $data['password'], 'remember_token' => Str::random(60)])->save();
            $this->audit->recordAction($user, 'password_set_by_invite');

            return true;
        });

        if (! $set) {
            return $this->dead($token);
        }

        RefuseInactiveAccounts::revokeStandingAccess($user);

        return redirect()->route('login')->with('invite_done', ['how' => UserInvite::PASSWORD, 'email' => null]);
    }

    public function sso(Request $request, string $token): RedirectResponse|View
    {
        $data = $request->validate(['provider' => ['required', 'string', Rule::in(SsoApp::PROVIDERS)]]);

        [$invite, $user] = $this->openOrNull($token);

        if ($invite === null || $user === null) {
            return $this->dead($token);
        }

        $request->session()->put(SingleSignOn::INVITE_SESSION, ['token' => $token]);
        $url = $this->sso->start($request, SingleSignOn::INVITE, (int) $invite->company_id, (int) $user->getKey(), $data['provider']);

        if ($url === null) {
            $request->session()->forget(SingleSignOn::INVITE_SESSION);

            return redirect()->route('invite.show', $token)
                ->withErrors(['sso' => __('auth.sso.link_off', ['provider' => __('auth.sso.name.'.$data['provider'])])]);
        }

        return redirect()->away($url);
    }

    /** @return array{0: UserInvite|null, 1: User|null} */
    private function openOrNull(string $token): array
    {
        $invite = $this->invites->open($token);

        return [$invite, $invite === null ? null : $this->invites->personOf($invite)];
    }

    private function dead(string $token): View
    {
        return self::deadCard($this->journal, $token);
    }

    /** ⭐ পর্দা ৫ — একটাই কথা; খাতায় চাবির ছাপের টুকরো (চাবি নিজে নয়)। provider থেকে ফেরার পথও এটাই দেখায়। */
    public static function deadCard(LoginJournal $journal, string $token): View
    {
        $journal->failed('invite:'.substr(hash('sha256', $token), 0, 12), null, LoginAttempt::INVITE_DEAD);

        return view('auth.signin', ['step' => 'invite_dead', 'pageTitle' => __('auth.invite.page_title')]);
    }
}
