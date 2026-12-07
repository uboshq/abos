<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Services\SettingsService;
use Illuminate\Http\Request;

/**
 * ⭐ অনেকক্ষণ কিছু না করলে বেরিয়ে যাওয়া — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬ (পর্দা ২৬: "কোম্পানির নীতির মিনিট পার
 * হলে · যেখানে ছিলেন সেখানেই ফেরে")।
 *
 * ── আগে কী ছিল ────────────────────────────────────────────────────────
 * ⚠️ নিয়ন্ত্রণ-প্যানেলে `system.auto_logout_minutes` (শুরুতে ১৫) বসানো যেত, নিরাপত্তার পাতাও সংখ্যাটা দেখাত — কিন্তু **কোথাও
 * সেটা মানা হত না**: খোলা কম্পিউটারে সেশন চলত `SESSION_LIFETIME` (১২০ মিনিট) পর্যন্ত, প্রতিটা পোলিং সেটাকে আরও বাড়াত।
 *
 * ── কী "কাজ" ধরা হয় ───────────────────────────────────────────────────
 * কেবল মানুষের হাত: পাতা খোলা বা ফর্ম জমা (ব্রাউজারের `Sec-Fetch-Mode: navigate`), আর পাতার ভিতরে লেখা/ক্লিক/স্ক্রল — সেটা
 * ব্রাউজার মিনিটে বড়জোর একবার জানায় (`idle.alive`, [[idle-watch.js]])। ⛔ পেছনের জিজ্ঞাসা (১০ সেকেন্ডের রিয়েল-টাইম, ঘণ্টা,
 * মেইলের সংখ্যা) কাজ নয় — নইলে খোলা ট্যাব চিরকাল জেগে থাকত।
 *
 * ── কার ঘড়ি চলে ──────────────────────────────────────────────────────
 * যে সেশন কোনো লগইনের দরজা দিয়ে ঢুকেছে ([[start()]]: পাসওয়ার্ড, দুই ধাপ, আঙুল/মুখ) আর "মনে রাখুন"-এর কুকিতে ফেরা সেশন।
 * ⓘ অ্যাপের ভিতরের ওয়েব-জানালা বাদ — ফোনের নিজের তালা (PIN/আঙুল) আছে ([[LogsOutWhenIdle]])।
 */
final class IdleClock
{
    /** সেশনে — ঘড়ি চালু কি না, আর শেষ মানুষের কাজ কখন (unix সেকেন্ড) */
    public const ON = 'idle.on';

    public const LAST = 'idle.last';

    /** লগআউটের পরে কার্ডের জন্য — কে, কত মিনিট (পর্দা ২৬); নতুন লগইন বা "বদলান" মোছে */
    public const AFTER = 'login.idle';

    /** ব্রাউজার কত ঘন ঘন "আছি" জানায় — মিনিটে একবারের বেশি নয় */
    public const ALIVE_SECONDS = 60;

    /** নিয়ন্ত্রণ-প্যানেলের সংজ্ঞার শুরুর মান (SystemAdmin `module.php`) — সেটিং না বসালে */
    public const DEFAULT_MINUTES = 15;

    public function __construct(private readonly SettingsService $settings) {}

    /** কোম্পানির নীতি — ০ মানে কখনো নয় */
    public function minutes(): int
    {
        return max(0, (int) $this->settings->get('system.auto_logout_minutes', self::DEFAULT_MINUTES));
    }

    /** লগইনের দরজায় — ঘড়ি শুরু */
    public function start(Request $request): void
    {
        $request->session()->put(self::ON, true);
        $request->session()->put(self::LAST, now()->getTimestamp());
        $request->session()->forget(self::AFTER);
    }

    public function running(Request $request): bool
    {
        return $request->session()->get(self::ON) === true;
    }

    public function touch(Request $request): void
    {
        if ($this->running($request)) {
            $request->session()->put(self::LAST, now()->getTimestamp());
        }
    }

    public function expired(Request $request): bool
    {
        $minutes = $this->minutes();

        if ($minutes === 0 || ! $this->running($request)) {
            return false;
        }

        return (int) $request->session()->get(self::LAST, 0) + $minutes * 60 < now()->getTimestamp();
    }

    /**
     * মানুষের হাতের অনুরোধ কি না — পাতা খোলা/ফর্ম জমা, বা "আছি"-র ডাক।
     * ⓘ `Sec-Fetch-Mode` না থাকলে (পুরনো ব্রাউজার) পাতা খোলাই ধরা হয় — ভুল দিকে গেলে বড়জোর একটু বেশি জেগে থাকে।
     */
    public function isHuman(Request $request): bool
    {
        if ($request->routeIs('idle.alive')) {
            return true;
        }

        $mode = $request->headers->get('Sec-Fetch-Mode');

        return $mode === null || $mode === 'navigate';
    }
}
