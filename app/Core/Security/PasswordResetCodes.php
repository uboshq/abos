<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;

/**
 * ⭐ পাসওয়ার্ড ভুলে গেলে ৬ অঙ্কের কোড — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬ (পর্দা ৬–৮: নাম → কোড →
 * নতুন পাসওয়ার্ড, একই কার্ডে; "৬ অঙ্ক · ৫ মিনিট মেয়াদ · আবার পাঠানো যায়")।
 *
 * ── চারটা দেয়াল ───────────────────────────────────────────────────────
 * **এক · কেবল ছাপ।** কোডটা ক্যাশে bcrypt হয়ে বসে; সাদা কোড কেবল চিঠিতে। ক্যাশ-ফাইল পড়তে পারলেও কোড মেলে না।
 *
 * **দুই · পাঁচ মিনিট।** [[MINUTES]] পরে মান নিজেই মরে — ক্যাশের মেয়াদ আর ভিতরের `expires` দুটোই, যাতে ক্যাশের
 * ঘড়ি একটু ঢিলা হলেও পুরনো কোড না চলে।
 *
 * **তিন · একবারই।** মিললে `pull` — পড়া আর মোছা একসাথে। ⓘ একই কোড নিয়ে দুইটা অনুরোধ একই মুহূর্তে এলে কেবল যে
 * আগে তুলল সে জেতে ([[check()]])।
 *
 * **চার · পাঁচবার ভুলে কোড মরে।** দশ লাখের মধ্যে একটা আন্দাজ — পাঁচ মিনিটে পাঁচ চেষ্টা মানে লাখে আধা। ⛔ সীমা না
 * থাকলে রুটের throttle (মিনিটে ১০, IP ধরে) বহু IP থেকে পেরোনো যেত।
 *
 * ── ⓘ কেন ক্যাশ, নতুন টেবিল বা `password_reset_tokens` নয় ───────────────
 * `password_reset_tokens` Laravel-এর ব্রোকারের — সেখানে কোডের ছাপ বসালে পুরনো লিংকের দরজা (`password.store`) ঐ
 * ছয় অঙ্ককেই টোকেন হিসেবে মেনে নিত, আর তার পাঁচ-ভুলের সীমা নেই। ⓘ আয়ু পাঁচ মিনিট, তাই [[MfaService::spend()]]-এর
 * মতোই ক্যাশ; নতুন টেবিল এমন সারিতে ভরত যা পাঁচ মিনিট পরে অর্থহীন।
 */
final class PasswordResetCodes
{
    public const DIGITS = 6;

    /** কোডের আয়ু — নমুনার "৫ মিনিট মেয়াদ"। */
    public const MINUTES = 5;

    /** আবার পাঠানোর আগে অপেক্ষা — নমুনার "আবার পাঠান (৫৫ সেকেন্ড)"। */
    public const RESEND_SECONDS = 60;

    /** কয়টা ভুলে কোড মরে। */
    public const MAX_TRIES = 5;

    /**
     * নতুন কোড — আগেরটা থাকলে সেটা বাতিল। এক মিনিটের মধ্যে দ্বিতীয়বার চাইলে null (চিঠি যায় না)।
     *
     * ⛔ এক মিনিটের ফাঁকটা মানুষ ধরে, IP ধরে নয় — রুটের throttle IP ধরে, তাই বহু IP থেকে একজনের ইনবক্সে চিঠি ঢালা
     * (mail bombing) এখানে থামে।
     */
    public function issue(User $user): ?string
    {
        if (! Cache::add($this->gapKey($user), true, self::RESEND_SECONDS)) {
            return null;
        }

        $code = str_pad((string) random_int(0, 10 ** self::DIGITS - 1), self::DIGITS, '0', STR_PAD_LEFT);

        Cache::put($this->key($user), [
            'hash' => Hash::make($code),
            'expires' => now()->addMinutes(self::MINUTES)->getTimestamp(),
            'tries' => 0,
        ], now()->addMinutes(self::MINUTES));

        return $code;
    }

    /**
     * কোডটা মেলে কি না — মিললে সাথে সাথে খরচ।
     */
    public function check(User $user, string $code): bool
    {
        $code = preg_replace('/\D/', '', $this->latinDigits($code)) ?? '';
        $entry = Cache::get($this->key($user));

        if (! is_array($entry) || ($entry['expires'] ?? 0) < now()->getTimestamp() || ($entry['tries'] ?? 0) >= self::MAX_TRIES) {
            return false;
        }

        if (strlen($code) !== self::DIGITS || ! Hash::check($code, (string) $entry['hash'])) {
            $entry['tries'] = (int) ($entry['tries'] ?? 0) + 1;

            // ⓘ বাকি আয়ু ধরে ফেরত — ভুল কোড মেয়াদ বাড়ায় না
            Cache::put($this->key($user), $entry, max(1, (int) $entry['expires'] - now()->getTimestamp()));

            return false;
        }

        // ⛔ পড়া আর মোছা একসাথে — দুইটা একই সাথের অনুরোধে কেবল একজন জেতে
        $taken = Cache::pull($this->key($user));

        return is_array($taken) && ($taken['hash'] ?? null) === $entry['hash'];
    }

    /** কোডটা এখনো বেঁচে আছে কি না — পাঁচ ভুল বা মেয়াদ শেষ হলে না। */
    public function alive(User $user): bool
    {
        $entry = Cache::get($this->key($user));

        return is_array($entry) && ($entry['expires'] ?? 0) >= now()->getTimestamp() && ($entry['tries'] ?? 0) < self::MAX_TRIES;
    }

    /** বাংলা অঙ্কে লেখা কোডও চলে — ফোনের বাংলা কিবোর্ড "৭৩১৯৪২" দেয়। */
    private function latinDigits(string $value): string
    {
        return strtr($value, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
    }

    private function key(User $user): string
    {
        return 'login:password-code:'.$user->getKey();
    }

    private function gapKey(User $user): string
    {
        return 'login:password-code-gap:'.$user->getKey();
    }
}
