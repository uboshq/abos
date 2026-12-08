<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Services\SettingsService;
use App\Models\User;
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
 *
 * ── ⭐ কত মিনিট — প্রত্যেকে নিজে বাছেন, কোম্পানি ছাদ বসায় (মালিক, ৮ ডিসেম্বর ২০২৬) ─────────────────
 * ⓘ মানদণ্ড NIST SP 800-63B (AAL2) আর OWASP ASVS V3 (সমন্বয়কের সিদ্ধান্ত): বাছাই ৫/১০/১৫/৩০/৬০ মিনিট, না বাছলে ৩০।
 * কোম্পানির সর্বোচ্চ (`system.auto_logout_minutes`, ৫–৬০, শুরুতে ৩০) — ⛔ কেউ তার বেশি পান না ([[minutesFor()]])।
 * আঙুল/মুখে আবার ঢোকা সহজ, তাই কড়া হওয়া চলে।
 * ⛔ নিষ্ক্রিয়তা যা-ই হোক, ঢোকার ১২ ঘণ্টা পরে আবার পরিচয় ([[capped()]], NIST-এর AAL2 পুনঃপ্রমাণ)।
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

    /** সেশনে — কখন ঢুকেছিলেন (unix সেকেন্ড), ১২ ঘণ্টার ছাদের জন্য */
    public const BORN = 'idle.born';

    /** কোম্পানির সর্বোচ্চের শুরুর মান (SystemAdmin `module.php`) — সেটিং না বসালে; আর মানুষ না বাছলে তাঁর মিনিট */
    public const DEFAULT_MINUTES = 30;

    /** কোম্পানির সর্বোচ্চের সীমা */
    public const MIN_MINUTES = 5;

    public const MAX_MINUTES = 60;

    /** মানুষের বাছাই (মিনিট) */
    public const CHOICES = [5, 10, 15, 30, 60];

    /** নিষ্ক্রিয়তা যা-ই হোক — ঢোকার এত ঘণ্টা পরে আবার পরিচয় */
    public const ABSOLUTE_HOURS = 12;

    public function __construct(private readonly SettingsService $settings) {}

    /**
     * কোম্পানির সর্বোচ্চ — ৫ থেকে ৬০।
     * ⓘ পুরনো "০ = কখনো নয়" বা খালি মান মানদণ্ডে চলে না: সেটা শুরুর ৩০; ৫-এর কম ৫, ৬০-এর বেশি ৬০।
     */
    public function companyMax(): int
    {
        $set = (int) $this->settings->get('system.auto_logout_minutes', self::DEFAULT_MINUTES);

        if ($set <= 0) {
            return self::DEFAULT_MINUTES;
        }

        return min(self::MAX_MINUTES, max(self::MIN_MINUTES, $set));
    }

    /** এই মানুষের মিনিট — নিজের বাছাই (না বাছলে ৩০), ⛔ কোম্পানির সর্বোচ্চের বেশি কখনো নয় */
    public function minutesFor(?User $user): int
    {
        $own = $user === null ? null : $user->getAttribute('idle_minutes');
        $chosen = $own === null ? self::DEFAULT_MINUTES : (int) $own;

        return min($this->companyMax(), max(self::MIN_MINUTES, $chosen));
    }

    /**
     * বাছাইয়ের তালিকা — কোম্পানির সর্বোচ্চ পর্যন্ত; সর্বোচ্চটা তালিকার বাইরে হলে (যেমন ২০) সেটাও শেষে।
     *
     * @return list<int>
     */
    public function choices(): array
    {
        $max = $this->companyMax();
        $list = array_values(array_filter(self::CHOICES, static fn (int $m): bool => $m <= $max));

        if (! in_array($max, $list, true)) {
            $list[] = $max;
        }

        return $list;
    }

    /** লগইনের দরজায় — ঘড়ি শুরু */
    public function start(Request $request): void
    {
        $request->session()->put(self::ON, true);
        $request->session()->put(self::LAST, now()->getTimestamp());
        $request->session()->put(self::BORN, now()->getTimestamp());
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

    /** নিষ্ক্রিয়তার মিনিট পেরিয়েছে কি না — এই মানুষের মিনিটে ([[minutesFor()]]) */
    public function expired(Request $request, ?User $user): bool
    {
        if (! $this->running($request)) {
            return false;
        }

        return (int) $request->session()->get(self::LAST, 0) + $this->minutesFor($user) * 60 < now()->getTimestamp();
    }

    /**
     * ঢোকার ১২ ঘণ্টা পেরিয়েছে কি না — কাজ চললেও।
     * ⓘ এই নিয়মের আগে শুরু হওয়া সেশনে জন্মের সময় নেই — প্রথম দেখায় এখন থেকেই গোনা শুরু।
     */
    public function capped(Request $request): bool
    {
        if (! $this->running($request)) {
            return false;
        }

        $born = $request->session()->get(self::BORN);

        if (! is_int($born)) {
            $request->session()->put(self::BORN, now()->getTimestamp());

            return false;
        }

        return $born + self::ABSOLUTE_HOURS * 3600 < now()->getTimestamp();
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
