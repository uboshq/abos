<?php

declare(strict_types=1);

namespace App\Core\Security;

use App\Core\Engines\Audit\AuditEngine;
use App\Core\Services\LoginJournal;
use App\Models\LoginAttempt;
use App\Models\SyncDevice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * ⭐ ফোনের অ্যাপ PIN দিয়ে খোলে — মালিকের অনুমোদিত লগইনের নমুনা, ৭ ডিসেম্বর ২০২৬, পর্দা ২৩ ("মোবাইল অ্যাপ খোলা — PIN বা
 * আঙুল · ফোনে পাসওয়ার্ড জমা থাকে না · ৫ বার ভুল PIN দিলে আবার পাসওয়ার্ড"); মালিকের আদেশ ৮ ডিসেম্বর ২০২৬।
 *
 * ── কোথায় থাকে ──────────────────────────────────────────────────────
 * ফোনের সারিতে ([[SyncDevice]], `sync_devices`) — PIN-এর কেবল bcrypt ছাপ, ভুলের গোনা, কবে বসানো। ⛔ PIN কখনো খোলা নয়,
 * খাতাতেও নয়। ফোনটা কোন যন্ত্র, তা ডাকা টোকেনের নিজের নাম থেকে (`sync:<deviceId>`) — শরীরের ঘর থেকে কখনো নয়।
 *
 * ── কে বসাতে পারেন ───────────────────────────────────────────────────
 * ⛔ কেবল যে ফোন আগে ঢুকেছে **আর** দুই ধাপের কোড পেরিয়েছে (`second_step_at`) — আর আবার পাসওয়ার্ড দিয়ে। পাসওয়ার্ড-মাত্র
 * ফোনে PIN বসলে চার অঙ্ক পাসওয়ার্ডের চেয়েও দুর্বল দরজা হত। কোম্পানি বন্ধ রাখলে ([[LoginWays::APP_PIN]]) বসে না, খোলেও না।
 *
 * ── ৫ বার ভুল ───────────────────────────────────────────────────────
 * পঞ্চম ভুলে এই ফোনের দুইটা টোকেনই (প্রবেশ + নবায়ন) মুছে যায়, PIN-ও — আবার পাসওয়ার্ড লাগে। ⓘ গোনা ফোনের সারিতে, সারি
 * তালা দিয়ে (`lockForUpdate`) — একসাথে পাঁচটা অনুরোধে পাঁচবার আন্দাজ চলে না।
 *
 * ⚠️ PIN অ্যাপের খোলার পাহারা — ফোনের নিজের চাবি-ঘরে (Keychain/Keystore) রাখা নবায়ন-টোকেনের জায়গা নেয় না।
 */
final class AppPin
{
    public const DIGITS = 4;

    public const TRIES = 5;

    public function __construct(
        private readonly LoginWays $ways,
        private readonly LoginJournal $journal,
        private readonly AuditEngine $audit,
    ) {}

    /**
     * বসানো বা বদল। ফল: 'set' · 'off' (কোম্পানি বন্ধ) · 'unverified' (দুই ধাপ পেরোনো ফোন নয়) · 'password' · 'weak'
     */
    public function set(User $user, string $deviceId, int $companyId, string $pin, string $password): string
    {
        if (! $this->ways->appPinIn($companyId)) {
            return 'off';
        }

        $device = $this->device($user, $deviceId, $companyId);

        if ($device === null || $device->getAttribute('second_step_at') === null) {
            return 'unverified';
        }

        if (! Hash::check($password, (string) $user->getAuthPassword())) {
            return 'password';
        }

        if (! self::strong($pin)) {
            return 'weak';
        }

        SyncDevice::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->whereKey($device->getKey())
            ->update(['pin_hash' => Hash::make($pin), 'pin_tries' => 0, 'pin_set_at' => now()]);
        // ⭐ কে কবে কোন ফোনে PIN বসাল — ব্যবহারকারীর নিজের অডিটে, আঙুলের চাবি আর বিশ্বস্ত কম্পিউটারের একই নিয়মে (passkey_added);
        //   সারিটা mass update, তাই মডেলের অডিট এটা দেখত না। ⛔ PIN বা ছাপ নয় — কেবল ঘটনা আর ফোনের নাম
        $this->audit->recordAction($user, 'app_pin_set', $deviceId);

        return 'set';
    }

    /**
     * অ্যাপ খুলতে PIN। ফল: ['ok'] · ['wrong', বাকি] · ['locked'] (ফোন বের) · ['off'] · ['not_set']
     *
     * @return array{0: string, 1?: int}
     */
    public function check(User $user, string $deviceId, int $companyId, string $pin): array
    {
        $name = 'pin:'.($user->login_id ?: ($user->email ?: $user->getKey()));

        if (! $this->ways->appPinIn($companyId)) {
            return ['off'];
        }

        return DB::transaction(function () use ($user, $deviceId, $companyId, $pin, $name): array {
            $device = SyncDevice::query()->withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('user_id', $user->getKey())
                ->where('device_id', $deviceId)
                ->lockForUpdate()
                ->first();

            $hash = (string) $device?->getAttribute('pin_hash');

            if ($device === null || $hash === '') {
                return ['not_set'];
            }

            if (preg_match('/^\d{'.self::DIGITS.'}$/', $pin) === 1 && Hash::check($pin, $hash)) {
                SyncDevice::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereKey($device->getKey())
                    ->update(['pin_tries' => 0, 'last_seen_at' => now()]);
                $this->journal->succeeded($name, $user);

                return ['ok'];
            }

            $tries = (int) $device->getAttribute('pin_tries') + 1;

            if ($tries >= self::TRIES) {
                // ⛔ পঞ্চম ভুল — PIN মোছা, এই ফোনের দুই টোকেন মোছা; আবার পাসওয়ার্ড (নমুনা, পর্দা ২৩)
                SyncDevice::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereKey($device->getKey())
                    ->update(['pin_hash' => null, 'pin_tries' => 0, 'pin_set_at' => null]);
                $user->tokens()
                    ->whereIn('name', ['sync:'.$deviceId, 'refresh:'.$deviceId])
                    ->delete();
                $this->journal->failed($name, $user, LoginAttempt::PIN_LOCKED);
                // ⓘ পঞ্চম ভুলে PIN মুছে গেল — চেষ্টাগুলো লগইনের খাতায়, মোছাটা মানুষের নিজের অডিটে (কোন ফোন)
                $this->audit->recordAction($user, 'app_pin_wiped', $deviceId);

                return ['locked'];
            }

            SyncDevice::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereKey($device->getKey())
                ->update(['pin_tries' => $tries]);
            $this->journal->failed($name, $user, LoginAttempt::WRONG_PIN);

            return ['wrong', self::TRIES - $tries];
        });
    }

    /** নিজের ফোনের PIN সরানো — আবার পাসওয়ার্ড দিয়ে খোলা */
    public function remove(User $user, string $deviceId, int $companyId): bool
    {
        $removed = SyncDevice::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('user_id', $user->getKey())
            ->where('device_id', $deviceId)
            ->update(['pin_hash' => null, 'pin_tries' => 0, 'pin_set_at' => null]) === 1;

        if ($removed) {
            $this->audit->recordAction($user, 'app_pin_removed', $deviceId);
        }

        return $removed;
    }

    /**
     * চার অঙ্ক, আর সহজে আন্দাজের নয় — সব এক অঙ্ক (১১১১) বা একটানা (১২৩৪, ৪৩২১) চলে না (NIST SP 800-63B-এর "সহজ গোপন
     * ফেরানো"-র নিয়ম, ছোট করে)।
     */
    public static function strong(string $pin): bool
    {
        if (preg_match('/^\d{'.self::DIGITS.'}$/', $pin) !== 1) {
            return false;
        }

        $digits = array_map('intval', str_split($pin));
        $steps = array_unique(array_map(fn (int $i) => $digits[$i + 1] - $digits[$i], range(0, self::DIGITS - 2)));

        // ⓘ ধাপ সবসময় এক — ০ (একই অঙ্ক), +১ বা −১ (একটানা)
        return ! (count($steps) === 1 && in_array(reset($steps), [0, 1, -1], true));
    }

    private function device(User $user, string $deviceId, int $companyId): ?SyncDevice
    {
        return SyncDevice::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('user_id', $user->getKey())
            ->where('device_id', $deviceId)
            ->first();
    }
}
