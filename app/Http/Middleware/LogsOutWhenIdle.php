<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Security\IdleClock;
use App\Core\Services\WebInsideApp;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ কোম্পানির নীতির মিনিট পার হলে বেরিয়ে যাওয়া, আর ফিরে ঢুকলে যেখানে ছিলেন সেখানেই — লগইনের নমুনা, পর্দা ২৬ ([[IdleClock]])।
 *
 * ⓘ কোম্পানির প্রসঙ্গের পরে বসে — নীতিটা কোম্পানির সেটিং। ⛔ সময় পেরোলে: লগআউট, সেশন নতুন, কার্ডের জন্য কে আর কত মিনিট
 * ([[IdleClock::AFTER]]), আর পাতা খোলার অনুরোধ হলে সেই ঠিকানা (`url.intended`) — ঢোকার পরে সেখানেই।
 * পেছনের জিজ্ঞাসা (fetch) পায় ৪০১, রিডাইরেক্ট নয় — রিয়েল-টাইম যেন লগইন-পাতা টেনে এনে পাতায় না বসায়।
 */
final class LogsOutWhenIdle
{
    public function __construct(private readonly IdleClock $clock) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $request->hasSession() || ! $user instanceof User) {
            return $next($request);
        }

        // ⛔ ফোনের চাবি (sanctum) বা অন্য দরজায় ঢোকা — সেখানে সেশনের guard নেই (viaRemember/logout নেই, ৫০০ দিত — Mac ৮ ডিসেম্বর)।
        //    ঘড়িটা শুধু ওয়েবের সেশন-দরজার; ফোনের নিজের তালা আছে।
        // ⓘ নাম দিয়ে দেখা (Sanctum::actingAs / auth:sanctum ডিফল্ট guard বদলায়) — Larastan guard()-কে সবসময় SessionGuard ভাবে,
        //    তাই `instanceof` তার চোখে "সবসময় সত্য" ছিল (PHPStan, Mac ৮ ডিসেম্বর)
        if (config('auth.guards.'.Auth::getDefaultDriver().'.driver') !== 'session') {
            return $next($request);
        }

        // ⓘ অ্যাপের ভিতরের ওয়েব-জানালা — ফোনের নিজের তালা আছে
        if ($request->session()->get(WebInsideApp::SESSION) === true) {
            return $next($request);
        }

        // ⓘ "মনে রাখুন"-এর কুকিতে ফেরা সেশন — লগইনের দরজা পেরোয়নি, তবু ঘড়ি চলে
        if (! $this->clock->running($request) && Auth::viaRemember()) {
            $this->clock->start($request);
        }

        // ⛔ ঢোকার ১২ ঘণ্টা পরে — কাজ চললেও আবার পরিচয় ([[IdleClock::capped()]])
        if ($this->clock->capped($request)) {
            return $this->signOut($request, $user, true);
        }

        // ⓘ এই মানুষের মিনিটে — নিজের বাছাই, কোম্পানির সর্বোচ্চের মধ্যে ([[IdleClock::minutesFor()]])
        if ($this->clock->expired($request, $user)) {
            return $this->signOut($request, $user);
        }

        if ($this->clock->isHuman($request)) {
            $this->clock->touch($request);
        }

        return $next($request);
    }

    private function signOut(Request $request, User $user, bool $capped = false): Response
    {
        $minutes = $this->clock->minutesFor($user);
        $human = $this->clock->isHuman($request) && ! $request->routeIs('idle.alive');
        $back = $human && $request->isMethod('GET') && ! $request->expectsJson() ? $request->fullUrl() : null;

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $request->session()->put(IdleClock::AFTER, ['user' => $user->getKey(), 'minutes' => $minutes, 'capped' => $capped]);

        if ($back !== null) {
            $request->session()->put('url.intended', $back);
        }

        if (! $human || $request->expectsJson()) {
            return response()->json(['message' => __('auth.card.idle_title'), 'redirect' => route('login')], 401);
        }

        return redirect()->route('login');
    }
}
