<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Core\Security\IdleClock;
use App\Core\Services\WebInsideApp;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ লগইনের পরে একবার — "কতক্ষণ কিছু না করলে বেরিয়ে যাবেন?" (মালিক, ৮ ডিসেম্বর ২০২৬; [[IdleChoiceController]])।
 *
 * ⓘ যিনি এখনো বাছেননি (`users.idle_minutes` খালি), লগইনের দরজা পেরোনো সেশনে ([[IdleClock::running()]]) প্রথম পাতা খোলার
 * সময় কার্ডে যান; যেখানে যাচ্ছিলেন সেটা `url.intended`-এ — বাছার পরে সেখানেই। বাছা হয়ে গেলে আর কখনো নয়; বদলানো প্রোফাইলে।
 * ⛔ কেবল পাতা খোলা (GET, মানুষের হাত) — পেছনের জিজ্ঞাসা, ফর্ম জমা, অ্যাপের ভিতরের ওয়েব-জানালা, আর বের হওয়া ছোঁয় না।
 */
final class AsksForIdleMinutesOnce
{
    /**
     * এই পাতাগুলো কার্ডের দিকে ফেরায় না — নিজে কার্ড, বের হওয়া, আর লগইনের পরের অন্য ধাপ (আঙুল/মুখের প্রস্তাব, দুই ধাপের
     * চালু করা)। ⓘ ওই ধাপগুলোও `url.intended` ধরে রাখে — মাঝে ঢুকলে তাদের "যেখানে যাচ্ছিলেন" মুছে যেত; প্রশ্নটা আসে পরের পাতায়।
     */
    private const LEAVE_ALONE = ['me.idle', 'logout', 'passkey.offer', 'passkey.options', 'passkey.store', 'mfa', 'idle.alive'];

    public function __construct(private readonly IdleClock $clock) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->getAttribute('idle_minutes') !== null
            || ! $request->isMethod('GET') || $request->expectsJson() || ! $request->hasSession()
            || ! $this->clock->running($request) || ! $this->clock->isHuman($request)
            || $request->session()->get(WebInsideApp::SESSION) === true
            || $request->routeIs(...self::LEAVE_ALONE)) {
            return $next($request);
        }

        $request->session()->put('url.intended', $request->fullUrl());

        return redirect()->route('me.idle');
    }
}
