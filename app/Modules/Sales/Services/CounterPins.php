<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Sales\Models\CounterPin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * কাউন্টার-পিন — বসানো আর মেলানো (POS পরিকল্পনার ধাপ ২, ৪ ডিসেম্বর ২০২৬)।
 *
 * ⓘ কোথায় লাগে: শিফট খোলায় যিনি ড্রয়ারের টাকা হাতে দিলেন তাঁর পিন; শিফটের মাঝে টাকা তোলায় সাক্ষীর পিন; পরে কাউন্টারে
 *   ম্যানেজারের তাৎক্ষণিক অনুমোদন (ধাপ ৩) — একই যন্ত্র।
 * ⛔ পিন চার থেকে ছয় অঙ্ক, কেবল অঙ্ক; সব এক অঙ্ক (১১১১) বা টানা (১২৩৪) নয় — কাউন্টারে সবার চোখের সামনে টেপা হয়।
 * ⛔ ভুল পাঁচবারে ১৫ মিনিটের তালা; তালা চলাকালীন ঠিক পিনও নয় (অনুমান ঠেকাতে)। ঠিক পিনে গোনা শূন্যে ফেরে।
 * ⓘ কোম্পানি ধরে — এক মানুষের দুই কোম্পানিতে দুই পিন হতে পারে।
 */
final class CounterPins
{
    public const MAX_ATTEMPTS = 5;

    public const LOCK_MINUTES = 15;

    /** নিজের পিন বসানো বা বদলানো */
    public function set(User $user, string $pin): CounterPin
    {
        $this->assertShape($pin);

        return DB::transaction(function () use ($user, $pin): CounterPin {
            $row = CounterPin::query()->where('user_id', $user->id)->lockForUpdate()->first() ?? new CounterPin(['user_id' => $user->id]);
            $row->forceFill([
                'pin_hash' => Hash::make($pin),
                'failed_attempts' => 0,
                'locked_until' => null,
                'set_at' => now(),
                'updated_by' => auth()->id(),
            ]);
            if (! $row->exists) {
                $row->forceFill(['created_by' => auth()->id()]);
            }
            $row->save();

            return $row;
        });
    }

    public function has(int $userId): bool
    {
        return CounterPin::query()->where('user_id', $userId)->exists();
    }

    /**
     * এই মানুষের পিন কি এটাই — না হলে, বা তালা থাকলে, ঘরের নাম ধরে বাংলায় ফেরত।
     *
     * ⛔ লেনদেনের বাইরে ডাকুন — ভুলের গোনা যেন ফেরা লেনদেনের সাথে মুছে না যায় ([[countFailure()]])।
     */
    public function verify(int $userId, string $pin, string $field = 'pin'): void
    {
        /*
         * ⛔ চলে-যাওয়া কর্মীর পিন আর কিছু খোলে না (ব্যবসার নিয়ম ভাঙার খোঁজ, ২৩ ডিসেম্বর ২০২৬): চাকরি ছাড়লে এই কোম্পানিতে
         *   প্রবেশ বন্ধ হয় ([[\App\Modules\Hr\Services\LeaversLoseTheirLogin]]), কিন্তু পিনের সারি থেকে যেত — তাঁর পিনে পুরনো
         *   ফোন গাইডের বেশি দামে কেনা, হাতে-লেখা কার্ড স্লিপ, ড্রয়ারের সাক্ষী সবই চলত। এখন মানুষটা সক্রিয়, আর এই কোম্পানিতে সক্রিয়।
         */
        $user = User::query()->find($userId);
        if ($user === null || ! $user->is_active || ! $user->companies()->whereKey((int) CompanyContext::id())->exists()) {
            throw ValidationException::withMessages([$field => __('sales::shift.pin_user_gone', ['name' => $user->name ?? ''])]);
        }

        $row = CounterPin::query()->where('user_id', $userId)->first();

        if ($row === null) {
            throw ValidationException::withMessages([$field => __('sales::shift.pin_not_set', ['name' => User::query()->find($userId)->name ?? ''])]);
        }
        if ($row->isLocked()) {
            throw ValidationException::withMessages([$field => __('sales::shift.pin_locked', ['minutes' => (int) ceil(now()->diffInSeconds($row->locked_until) / 60)])]);
        }

        if (Hash::check($pin, $row->pin_hash)) {
            if ($row->failed_attempts > 0) {
                $row->forceFill(['failed_attempts' => 0])->saveQuietly();
            }

            return;
        }

        $attempts = $this->countFailure((int) $row->id);

        throw ValidationException::withMessages([$field => $attempts >= self::MAX_ATTEMPTS
            ? __('sales::shift.pin_locked', ['minutes' => self::LOCK_MINUTES])
            : __('sales::shift.pin_wrong', ['left' => self::MAX_ATTEMPTS - $attempts])]);
    }

    /**
     * ভুলের গোনা — সারিতে তালা দিয়ে, যাতে একসাথে দুই ভুল চেষ্টা একটা হয়ে না যায়।
     *
     * ⛔ ডাকনেওয়ালা লেনদেন খোলার **আগে** [[verify()]] ডাকেন ([[ShiftService]]) — নইলে ফেরা লেনদেনের সাথে ভুলের গোনাও
     *   মুছে যেত, আর পিন অনুমান করা যেত অসীমবার।
     */
    private function countFailure(int $rowId): int
    {
        return DB::transaction(function () use ($rowId): int {
            $row = CounterPin::query()->whereKey($rowId)->lockForUpdate()->firstOrFail();
            $attempts = $row->failed_attempts + 1;
            $row->forceFill([
                'failed_attempts' => $attempts >= self::MAX_ATTEMPTS ? 0 : $attempts,
                'locked_until' => $attempts >= self::MAX_ATTEMPTS ? now()->addMinutes(self::LOCK_MINUTES) : null,
            ])->saveQuietly();

            return $attempts;
        });
    }

    private function assertShape(string $pin): void
    {
        $digits = str_split($pin);
        $runUp = '0123456789';
        $runDown = '9876543210';

        $bad = preg_match('/^\d{4,6}$/', $pin) !== 1
            || count(array_unique($digits)) === 1
            || str_contains($runUp, $pin)
            || str_contains($runDown, $pin);

        if ($bad) {
            throw ValidationException::withMessages(['pin' => __('sales::shift.pin_shape')]);
        }
    }
}
