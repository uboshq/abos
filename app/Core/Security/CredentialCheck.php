<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Services\LoginJournal;
use App\Core\Support\LoginMobile;
use App\Models\LoginAttempt;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * "এই পরিচয় ও পাসওয়ার্ড কি সত্যি" — এক জায়গায়, সব দরজার জন্য।
 *
 * ── কেন এটা আলাদা করা হলো, ২ সেপ্টেম্বর ২০২৬ ───────────────────────
 * যাচাইটা [[LoginController::store()]]-এর ভেতরে ছিল, আর ওয়েবে সেটা
 * ঠিকঠাক কাজ করত। তারপর মোবাইলের `POST /api/v1/auth/login` লাগল।
 *
 * **নকল করলে যা হত, আর এটাই এই ফাইলের অস্তিত্বের কারণ:** তালা, throttle
 * আর `login_history` তিনটাই বসানো ছিল ওয়েবের দরজায়। দ্বিতীয় দরজাটা
 * ওগুলো ছাড়া বানালে **আক্রমণকারী কেবল প্রথম দরজাটা ব্যবহার করা বন্ধ
 * করে দিতেন**। দুইটার একটাতে তালা মানে তালা নেই।
 *
 * আর খাতাটাও অন্ধ হত: `UNKNOWN` আর `WRONG_PASSWORD` আলাদা করে লেখার
 * পুরো কারণটাই হলো "কেউ নাম আন্দাজ করছে" আর "কেউ পাসওয়ার্ড আন্দাজ
 * করছে" — দুইটা সম্পূর্ণ আলাদা ঘটনা — আলাদা করে চেনা। API কিছু না
 * লিখলে ফোনের দিকটা ওই তফাতে অন্ধ থাকত।
 *
 * ── এখানে যা **নেই**, আর কেন ────────────────────────────────────────
 * `Auth::login()`, `session()->regenerate()`, দুই-দরজার কুকি, redirect —
 * একটাও নয়। ওগুলো ব্রাউজারের জিনিস, আর টোকেন-ক্লায়েন্টের কাছে কোনো
 * মানে রাখে না। এই শ্রেণিটা **একটা ফল ফেরত দেয়, একটা উত্তর নয়** —
 * তাই ডাকা যায় ওয়েব কন্ট্রোলার থেকে, API থেকে, এমনকি একটা কমান্ড
 * থেকেও।
 *
 * throttle-ও এখানে নেই: ওটা রুটের জিনিস (`throttle:10,1`), আর একটা
 * সার্ভিস সেটা বহন করতে পারে না। **প্রতিটা নতুন দরজায় সেটা আলাদা করে
 * বসাতে হবে**, আর ওয়েবেরটার চেয়ে ঢিলা নয়।
 */
final class CredentialCheck
{
    public function __construct(
        private readonly LoginJournal $logins,
        private readonly MfaService $mfa,
        private readonly LoginLock $lock,
    ) {}

    /**
     * সফল হলে ব্যবহারকারী; নাহলে ছোঁড়ে।
     *
     * @param  string|null  $code  দুই ধাপের কোড, চালু থাকলে
     *
     * @throws ValidationException তালাবদ্ধ, বা পরিচয়/পাসওয়ার্ড ভুল
     * @throws MfaCodeRequired পাসওয়ার্ড ঠিক, কোড বাকি বা ভুল
     */
    public function verify(string $identifier, string $password, ?string $code = null): User
    {
        /*
         * তালাটা আগে — পাসওয়ার্ড যাচাইয়ের আগেও, ব্যবহারকারী খোঁজারও আগে।
         *
         * ── দুইটা আলাদা কারণ, দুইটাই দরকারি ─────────────────────────
         * **পরে বসালে** তালাবদ্ধ অবস্থাতেও প্রতিটা চেষ্টায় একটা bcrypt
         * যাচাই চলত — আক্রমণকারী ঢুকতে না পারলেও সার্ভারের CPU খরচ
         * করাতে পারতেন।
         *
         * **আর তালাটা টাইপ করা নামের উপর**, যে ব্যবহারকারীতে সেটা
         * মেলে তাঁর উপর নয়। নাহলে ভুল নামে চেষ্টা গোনাই হত না, আর
         * আক্রমণকারী নামের জগৎটা বিনামূল্যে হেঁটে যেতে পারতেন — যে
         * আক্রমণটা ঠেকানোর জন্যই তালাটা লেখা।
         */
        if (($minutes = $this->lock->locked($identifier)) !== null) {
            $this->logins->failed($identifier, null, LoginAttempt::LOCKED);

            throw ValidationException::withMessages([
                'identifier' => __('auth.locked', ['minutes' => $minutes]),
            ]);
        }

        $user = $this->findUser($identifier);

        /*
         * পাসওয়ার্ড **সবসময়** যাচাই হয়, ব্যবহারকারী না থাকলেও — একটা
         * ডামি হ্যাশের বিরুদ্ধে।
         *
         * অস্তিত্বহীন নামে সাথে সাথে উত্তর দিলে আক্রমণকারী **সময় মেপেই**
         * বুঝে ফেলেন কোন নামগুলো আসল, লগইন না করেই। এই লাইনটা তাই
         * অপচয় নয়, উত্তরটাকে সমান-সময়ের করার একমাত্র উপায় (সেকশন ১৬.৫)।
         */
        $hash = $user?->password ?? '$2y$12$'.str_repeat('.', 53);
        $passwordOk = Hash::check($password, $hash);

        if ($user === null || ! $passwordOk || ! $user->is_active) {
            /*
             * খাতায় আসল কারণটাই বসে, যদিও পর্দা তা বলে না।
             *
             * পর্দা তিনটা ক্ষেত্রেই একই বার্তা দেয় — নাহলে বার্তা পড়ে
             * বা সময় মেপে কেউ ব্যবহারকারীর তালিকা বের করে ফেলতেন।
             *
             * কিন্তু নিরাপত্তা পর্যালোচনায় ঠিক ওই তফাতটাই দরকার: অচেনা
             * নামে পঁচিশটা চেষ্টা মানে কেউ **নাম** আন্দাজ করছেন; একটা
             * চেনা নামে পঁচিশটা মানে কেউ **পাসওয়ার্ড** আন্দাজ করছেন।
             * দুইটা আলাদা ঘটনা, আর দুইটার ব্যবস্থাও আলাদা।
             */
            $this->logins->failed(
                $identifier,
                $user,
                match (true) {
                    $user === null => LoginAttempt::UNKNOWN,
                    ! $passwordOk => LoginAttempt::WRONG_PASSWORD,
                    default => LoginAttempt::INACTIVE,
                },
            );

            $this->alertIfJustLocked($identifier, $user);

            throw ValidationException::withMessages([
                // এক বার্তা, সব ক্ষেত্রে। "এই নামে কেউ নেই" বললে
                // ব্যবহারকারীর তালিকা বের করা যায়।
                'identifier' => __('auth.failed'),
            ]);
        }

        /*
         * দ্বিতীয় ধাপ — চালু থাকলে, আর **ঢোকার আগে**।
         *
         * কোড চাওয়ার আগেই কাউকে ঢুকিয়ে দিলে ওই মুহূর্তেই তিনি ভেতরে —
         * মাঝের একটা অনুরোধেই গোটা ব্যবস্থা খোলা। তাই কোড না মেলা
         * পর্যন্ত এই পদ্ধতি কোনো ব্যবহারকারী ফেরত দেয় না, আর কোনো
         * দরজাই খোলে না।
         */
        if ($this->mfa->isOn($user)) {
            $code = trim((string) $code);

            if ($code === '') {
                $this->logins->failed($identifier, $user, LoginAttempt::NEEDS_CODE);

                throw new MfaCodeRequired(__('auth.code_needed'));
            }

            if (! $this->mfa->verify($user, $code)) {
                $this->logins->failed($identifier, $user, LoginAttempt::WRONG_CODE);

                throw new MfaCodeRequired(__('auth.code_wrong'), wasWrong: true);
            }
        }

        return $user;
    }

    /**
     * ⭐ দ্বিতীয় ধাপ একাই — পাসওয়ার্ড আগেই মিলেছে, এখন কেবল কোড (মালিকের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ১২)।
     *
     * ⓘ আগে দ্বিতীয় ধাপে নাম আর পাসওয়ার্ড আবার টাইপ করতে হত — কার্ডটা কোডের ঘর জুড়ে আবার পুরো ফর্ম দেখাত। এখন
     * পাসওয়ার্ড মেলার পর ব্যবহারকারী সেশনে "অপেক্ষায়" থাকেন ([[LoginController]]), আর এই পদ্ধতি কেবল কোডটা দেখে।
     *
     * ⛔ পাহারা [[verify()]]-এর সমান: তালা আগে (ভুল কোড তালা বাড়ায়), খাতায় `wrong_code`, আর অচল বা বন্ধ অ্যাকাউন্টে
     * কিছুই খোলে না — মাঝের পাঁচ মিনিটে কেউ অ্যাকাউন্টটা বন্ধ করে দিলে কোড ঠিক হলেও দরজা বন্ধ।
     *
     * @throws ValidationException তালাবদ্ধ, বা অ্যাকাউন্ট আর চালু নেই
     * @throws MfaCodeRequired কোড নেই বা মেলেনি
     */
    public function secondStep(User $user, string $identifier, string $code): User
    {
        if (($minutes = $this->lock->locked($identifier)) !== null) {
            $this->logins->failed($identifier, $user, LoginAttempt::LOCKED);

            throw ValidationException::withMessages([
                'identifier' => __('auth.locked', ['minutes' => $minutes]),
            ]);
        }

        $user->refresh();

        if (! $user->is_active || ! $this->mfa->isOn($user)) {
            $this->logins->failed($identifier, $user, LoginAttempt::INACTIVE);

            throw ValidationException::withMessages(['identifier' => __('auth.failed')]);
        }

        $code = trim($code);

        if ($code === '') {
            throw new MfaCodeRequired(__('auth.code_needed'));
        }

        if (! $this->mfa->verify($user, $code)) {
            $this->logins->failed($identifier, $user, LoginAttempt::WRONG_CODE);

            throw new MfaCodeRequired(__('auth.code_wrong'), wasWrong: true);
        }

        return $user;
    }

    /**
     * ⭐ এই ভুলেই তালা পড়ল — অ্যাকাউন্টের মানুষটাকে ইমেইলে জানানো (মালিকের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ৫: "ইমেইলে
     * সতর্কবার্তা যায়")।
     *
     * ⓘ চিঠি যায় কেবল **অ্যাকাউন্টের নিজের** ঠিকানায় — অচেনা নামে কাউকে নয়, আর পর্দায় কিছুই বদলায় না, তাই নাম
     * চেনার কোনো পথ খোলে না। ⛔ এক তালায় একটাই চিঠি (ক্যাশের `add`, তালার সময় ধরে) — নইলে তালার পরের প্রতিটা
     * চেষ্টা আরেকটা চিঠি পাঠাত। মেইল বসানো না থাকলে চুপ ([[MailReach]]); চিঠি না গেলেও লগইনের উত্তর একই।
     */
    private function alertIfJustLocked(string $identifier, ?User $user): void
    {
        if ($user === null || blank($user->email) || \App\Core\Support\MailReach::silent()) {
            return;
        }

        if ($this->lock->until($identifier) === null) {
            return;
        }

        if (! \Illuminate\Support\Facades\Cache::add('login:lock-alert:'.$user->getKey(), true, now()->addMinutes(LoginLock::MINUTES))) {
            return;
        }

        try {
            $user->notify(new \App\Notifications\LoginLockedAlert(request()->ip(), (string) request()->userAgent()));
        } catch (\Throwable $e) {
            // ⓘ চিঠি না গেলে লগইনের উত্তর বদলায় না — খাতার একই নিয়ম ([[LoginJournal]])
            report($e);
        }
    }

    /**
     * ⭐ টাইপ করা পরিচয়ে কে — "পাসওয়ার্ড ভুলে গেছেন"-এর প্রথম ধাপের জন্য (মালিকের নমুনা, পর্দা ৬: "ইমেইল, মোবাইল বা
     * ব্যবহারকারী")।
     *
     * ⓘ খোঁজার নিয়ম লগইনের সাথে হুবহু এক ([[findUser()]]) — দুই জায়গায় দুই নিয়ম হলে একদিন লগইনে মেলা নাম রিসেটে
     * মিলত না। ⛔ ফলটা কেবল চিঠি পাঠানোর সিদ্ধান্তে লাগে; পর্দা কখনো বলে না মিলেছে কি না।
     */
    public function identify(string $identifier): ?User
    {
        return $this->findUser($identifier);
    }

    /**
     * ঢোকাটা খাতায় তোলা — যে দরজা দিয়েই হোক।
     *
     * ── কেন এটা এখানে, কন্ট্রোলারে নয় ──────────────────────────────
     * দুইটা জিনিস, আর দুইটাই **দরজা-নিরপেক্ষ**: কে কখন ঢুকলেন
     * (`login_history`) আর তাঁর শেষ ঢোকার সময় (`last_login_at`)। ফোন
     * দিয়ে ঢুকলে সেগুলো না লেখা হলে "কে কখন ঢুকেছে" প্রশ্নের উত্তরটা
     * অর্ধেক হয়ে যেত — আর ঠিক ওই অর্ধেকটাই মাঠের মানুষ।
     *
     * এটা [[verify()]] থেকে আলাদা, কারণ ওয়েবের দরজায় সফল যাচাইয়ের
     * পরেও কিছু কাজ বাকি থাকে (`Auth::login`, সেশন)। কন্ট্রোলার সেগুলো
     * সেরে তারপর এটা ডাকে, যাতে খাতায় "ঢুকেছেন" লেখাটা সত্যিই ঢোকার
     * পরে বসে।
     */
    public function recordSuccess(string $identifier, User $user): void
    {
        $user->forceFill(['last_login_at' => now()])->save();

        /*
         * `last_login_at` কেবল **শেষ** বারটা রাখে — পরেরটা আগেরটাকে
         * ঢেকে দেয়। তাই "গত সপ্তাহে ইনি কবে কবে ঢুকেছিলেন" প্রশ্নের
         * উত্তর ওই ঘরটায় কোনোদিন ছিল না; সেটা এই খাতায়।
         */
        $this->logins->succeeded($identifier, $user);
    }

    /**
     * ⛔ `name` আর মেলানো হয় না — ১৪ সেপ্টেম্বর ২০২৬।
     *
     * ⓘ এর আগে এখানে লেখা ছিল *"ওই ঘর যেদিন যোগ হবে, সেদিন এখানে
     * একটা লাইন"* — মোবাইলের ঘরটার কথা, যেটা ২ সেপ্টেম্বর টেবিলে ছিল
     * না। ⭐ ঘরটা আজ যোগ হয়েছে, আর লাইনটা এই নিচেই।
     *
     * ── কী ভুল ছিল ───────────────────────────────────────────────────
     * ⚠️ `users.name`-এ unique সূচক **নেই** (মেপে দেখা: আছে কেবল
     * `users_email_unique` ও `users_public_id_unique`), আর নিজের নাম
     * প্রোফাইল পাতা থেকে যে কেউ নিজেই বদলাতে পারেন।
     *
     * ⛔ তাই একজন নিজের নামের ঘরে আরেকজনের **ইমেইল** বসিয়ে দিলে ঐ
     * ঠিকানা দিয়ে খোঁজায় দুইটা সারি মিলত, আর `first()` কোনটা ফেরাবে
     * তার কোনো নিয়ম নেই। ⓘ যাঁর ইমেইল, তাঁর পাসওয়ার্ড তখন ভুল সারির
     * বিপরীতে মেলানো হত — অর্থাৎ **তিনি নিজের অ্যাকাউন্টে ঢুকতে
     * পারতেন না**, আর কারণটা তাঁর পর্দায় লেখা থাকত "ভুল পাসওয়ার্ড"।
     *
     * ⭐ এখন পরিচয় তিনটা, আর তিনটাই **unique বা নিজস্ব**:
     *
     *     login_id  → নিজের বাছা আইডি, ডাটাবেজে unique
     *     email     → unique
     *     mobile    → নিজের নম্বর
     *
     * ⓘ আর এতে লগইনের ঘরের লেবেলটাও সত্যি হলো: *"ব্যবহারকারীর নাম,
     * ইমেইল বা মোবাইল"* — মোবাইল এতদিন লেখা ছিল, মেলানো হত না।
     *
     * ── ⚠️ মোবাইল unique নয়, আর সেটা জেনেবুঝে ───────────────────────
     * একই নম্বর দুইজনের হতে পারে (স্বামী-স্ত্রী, বাবা-ছেলে একই দোকানে)।
     * ⛔ তাই নম্বর দিয়ে খুঁজলে দুইটা সারি মিলতে পারে — এবং তখন
     * **কাউকেই ফেরানো হয় না**, নিচের দ্বিতীয় প্রশ্নটা দেখুন। ⓘ চুপ করে
     * প্রথমটা ফেরানো মানে ঠিক আজকের ভুলটাই নতুন ঘরে ফিরিয়ে আনা।
     *
     * ── ⓘ `whereNotNull` কেন ─────────────────────────────────────────
     * ⚠️ যাঁদের `login_id` বা `mobile` খালি, তাঁরা সবাই NULL। খালি
     * পরিচয় দিয়ে খুঁজলে যাতে তাঁরা কেউ না মেলেন — যদিও খালি স্ট্রিং
     * ভ্যালিডেশনেই আটকায়, এই দেয়ালটা সস্তা।
     *
     * ── পুরনো নোট, এখনো খাটে ─────────────────────────────────────────
     * বন্ধনীটা জরুরি: `User`-এ `SoftDeletes` আছে, তাই Eloquent নিজে
     * `deleted_at is null` জোড়ে। ⛔ বন্ধনী ছাড়া `AND`-এর অগ্রাধিকার
     * বেশি হয়ে যেত আর নরম-মোছা ব্যবহারকারীও ফিরে আসতেন।
     */
    private function findUser(string $identifier): ?User
    {
        $identifier = trim($identifier);

        if ($identifier === '') {
            return null;
        }

        $matches = User::query()
            ->where(function ($query) use ($identifier): void {
                $query->where('email', $identifier)
                    ->orWhere(fn ($q) => $q->whereNotNull('login_id')->where('login_id', $identifier))
                    // ⓘ "01711-000000" লিখলেও মেলে — নম্বর এখন লগইনের ছাঁদে বসে ([[LoginMobile]], ৯ অক্টোবর ২০২৬)
                    ->orWhere(fn ($q) => $q->whereNotNull('mobile')
                        // ⓘ মোবাইলে কেবল চালু লগইন — একই মানুষের পুরনো নিষ্ক্রিয় অ্যাকাউন্টের একই নম্বর চালুজনকে আটকায় না
                        // (cb-র রিভিউ, fe, ১১ অক্টোবর ২০২৬; [[OneMobileBelongsToOneLiveLoginTest]]); ইমেইল আর আইডি আগের মতোই
                        // নিষ্ক্রিয়কেও খোঁজে, যাতে তিনি "অ্যাকাউন্ট বন্ধ" বার্তাটা পান
                        ->where('is_active', true)
                        ->whereIn('mobile', array_values(array_unique([$identifier, (string) LoginMobile::normalise($identifier)]))));
            })
            ->limit(2)
            ->get();

        /*
         * ⛔ একের বেশি মিললে কাউকেই নয়।
         *
         * ⚠️ এটাই আজকের ভুলটার আসল শিক্ষা: অস্পষ্টতার মুখে চুপ করে
         * একটা বেছে নেওয়া মানে ভুলটা লুকিয়ে ফেলা। ⓘ কেউ তাঁর নম্বর
         * দিয়ে ঢুকতে না পারলে তিনি ইমেইল বা আইডি দিয়ে ঢুকবেন, আর
         * ব্যবস্থাটা কখনো ভুল মানুষকে ভেতরে ঢোকাবে না।
         */
        return $matches->count() === 1 ? $matches->first() : null;
    }
}
