<?php

declare(strict_types=1);

namespace App\Modules\Sales\Http\Controllers;

use App\Core\Support\PhoneInput;
use App\Http\Middleware\ScreenLock;
use App\Modules\Sales\Services\CounterPins;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ কাউন্টারের পর্দা-লক — Ctrl+L, খোলে নিজের কাউন্টার-পিনে (মালিক, ৩১ ডিসেম্বর ২০২৬)।
 *
 * ⓘ কার্ট হারায় না: পাতা বদলায় না, উপরে ঢাকনা পড়ে; তালাটা সেশনে ([[ScreenLock]]), তাই পাতা নতুন করে খুললেও বা পাশের ট্যাবেও বন্ধ।
 * ⛔ পিন বসানো না থাকলে তালা দেওয়া হয় না — নইলে নিজের পর্দা নিজেই খুলতে পারতেন না। ভুল পিনের গোনা আর ১৫ মিনিটের তালা [[CounterPins]]-এর।
 */
final class CounterLockController implements HasMiddleware
{
    /** তালা থাকলেও যা চলে — পাতাটা নিজে, সেশন জাগিয়ে রাখা, খোলা আর লগআউট */
    private const ALLOW = ['sales.pos.index', 'sales.pos.alive', 'sales.pos.lock', 'sales.pos.unlock', 'logout'];

    public static function middleware(): array
    {
        return [new Middleware('can:sales.pos')];
    }

    public function lock(Request $request, CounterPins $pins): JsonResponse
    {
        $user = $request->user();

        if (! $pins->has((int) $user->id)) {
            return response()->json(['ok' => false, 'message' => __('sales::shift.pin_not_set', ['name' => $user->name])], 422);
        }

        $request->session()->put(ScreenLock::KEY, ['back' => route('sales.pos.index', ['counter' => 1]), 'allow' => self::ALLOW, 'at' => now()->timestamp]);

        return response()->json(['ok' => true]);
    }

    public function unlock(Request $request, CounterPins $pins): JsonResponse
    {
        $pins->verify((int) $request->user()->id, PhoneInput::posted($request, 'pin', ''));
        $request->session()->forget(ScreenLock::KEY);

        return response()->json(['ok' => true]);
    }
}
