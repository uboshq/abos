<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * ⭐ তালাবন্ধ পর্দা — কাউন্টারের "লক" (Ctrl+L; মালিক, ৩১ ডিসেম্বর ২০২৬: "শীঘ্রই" লেখা আর নয়)।
 *
 * ⛔ ঢাকনাটা কেবল পর্দায় থাকলে তালা নয় — পাশের ট্যাবে ঠিকানা লিখলেই খুলত। তাই তালা সেশনে: লক থাকা অবস্থায় এই লগইনের কোনো পাতা
 *   বা অনুরোধ চলে না, কেবল যে পর্দা তালা দিয়েছে তার বলা রুটগুলো (নিজের পাতা, খোলার দরজা, লগআউট)।
 * ⓘ কোন মডিউল তালা দিল কোর জানে না — সেশনের সারিতে `back` (ফেরার ঠিকানা) আর `allow` (রুটের নাম) সেই পর্দাই লেখে।
 */
final class ScreenLock
{
    public const KEY = 'screen_lock';

    public function handle(Request $request, Closure $next): Response
    {
        $lock = $request->hasSession() && $request->user() !== null ? $request->session()->get(self::KEY) : null;

        if (! is_array($lock) || in_array((string) $request->route()?->getName(), (array) ($lock['allow'] ?? []), true)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => __('core.screen_locked')], 423);
        }

        return redirect()->to((string) ($lock['back'] ?? '/'));
    }
}
