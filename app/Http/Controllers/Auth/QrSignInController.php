<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Core\Security\CredentialCheck;
use App\Core\Security\IdleClock;
use App\Core\Security\LastSignIn;
use App\Core\Security\QrSignIn;
use App\Core\Support\CompanyContext;
use App\Core\Support\QrCode;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * ⭐ ফোনে QR দিয়ে কম্পিউটারে ঢোকা — দুই দিকের দরজা (মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২১–২২; [[QrSignIn]])।
 *
 * ── কম্পিউটার (লগইনের আগে, `guest`) ──────────────────────────────────
 *   start   নতুন QR (SVG) — ৬০ সেকেন্ড
 *   status  "কী হলো?" — প্রতি দুই সেকেন্ডে; স্ক্যানের পরে সংখ্যাটা
 *   finish  অনুমোদিত হলে ঢোকা — পর্দা ১৯-এর একই "স্বাগতম"
 *   cancel  "✕" — অপেক্ষা মোছা
 *
 * ── ফোন (ঢোকা মানুষ) ──────────────────────────────────────────────────
 *   open     স্ক্যান করা ঠিকানা — কোন ব্রাউজার, কোথা থেকে, কোন কোম্পানি, তিনটা সংখ্যা
 *   approve  বাছা সংখ্যা মিললে অনুমোদন; ⛔ না মিললে বাতিল, দ্বিতীয় চেষ্টা নেই
 *   deny     "না, আমি নই"
 *
 * ⛔ ফোনের পাতা নিজের মানুষটাকেই দেখায় — ঠিকানায় অন্য কারও id নেই, চাবি ছাড়া কিছু নয়; তাই আলাদা অনুমতির চাবি লাগে না
 * (নিজের ঢোকা, `me.devices`-এর জাত)।
 */
final class QrSignInController extends Controller
{
    public function __construct(
        private readonly QrSignIn $qr,
        private readonly IdleClock $idle,
        private readonly LastSignIn $lastSignIn,
        private readonly CredentialCheck $credentials,
    ) {}

    public function start(Request $request): JsonResponse
    {
        $started = $this->qr->start($request);
        $url = route('qr.open', ['token' => $started['token']]);

        // ⓘ ঠিকানাটাও ফেরে — এই সেশনেরই চাবি, পর্দায় QR হয়ে আগেই দেখা যায়; পরীক্ষা আর সহায়ক প্রযুক্তি ছবি না পড়েও পায়
        return response()->json([
            'svg' => QrCode::svg($url, scale: 4, quiet: 2, title: __('auth.card.qr_title')),
            'url' => $url,
            'seconds' => $started['seconds'],
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        return response()->json($this->qr->status($request));
    }

    public function finish(Request $request): JsonResponse
    {
        $done = $this->qr->finish($request);

        if ($done === null) {
            return response()->json(['message' => __('auth.card.qr_failed')], 422);
        }

        $user = $done['user'];

        // ⓘ ফোনে মানুষটা যে কোম্পানিতে, কম্পিউটারও সেখানে — সদস্যপদ আবার দেখা ([[User::switchCompany()]])
        if ((int) $user->current_company_id !== $done['company']) {
            try {
                $user->switchCompany($done['company']);
            } catch (ValidationException) {
                return response()->json(['message' => __('auth.card.qr_failed')], 422);
            }
        }

        $last = $this->lastSignIn->lineFor($user);

        Auth::login($user);
        $request->session()->regenerate();
        $this->idle->start($request);

        $this->credentials->recordSuccess((string) ($user->login_id ?: ($user->email ?: $user->name)), $user);

        return response()->json([
            'redirect' => redirect()->intended(route('dashboard'))->getTargetUrl(),
            'welcome' => __('auth.card.welcome', ['name' => $user->name]),
            'last' => $last,
            'notMe' => route('me.devices', ['not_me' => 1]),
        ]);
    }

    public function cancel(Request $request): JsonResponse
    {
        $this->qr->dropWaiting($request);

        return response()->json(['ok' => true]);
    }

    /** ফোন — স্ক্যান করা ঠিকানা (নমুনা, পর্দা ২২-এর দ্বিতীয় ফোন) */
    public function open(Request $request, string $token): View
    {
        $user = $this->me($request);
        $seen = $this->qr->scan($token, $user, CompanyContext::id() ?? ($user->current_company_id === null ? null : (int) $user->current_company_id));

        return view('auth.signin', [
            'step' => 'qr_phone',
            'pageTitle' => __('auth.card.qr_phone_title'),
            'who' => $user,
            'token' => $token,
            'seen' => $seen,
            'result' => session('qr_result'),
        ]);
    }

    public function approve(Request $request, string $token): RedirectResponse
    {
        $data = $request->validate(['number' => ['required', 'integer', 'between:10,99']]);

        $result = $this->qr->approve($token, $this->me($request), (int) $data['number']);

        return redirect()->route('qr.open', ['token' => $token])->with('qr_result', $result);
    }

    public function deny(Request $request, string $token): RedirectResponse
    {
        $this->qr->deny($token, $this->me($request));

        return redirect()->route('qr.open', ['token' => $token])->with('qr_result', 'denied');
    }

    private function me(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
