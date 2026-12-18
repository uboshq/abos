<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Modules\Customer\Models\Customer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ পয়েন্ট ভাঙানোর আগে গ্রাহকের সম্মতি — মোবাইলে (আর ইমেইল থাকলে সেখানেও) ছয় অঙ্কের কোড,
 * কাউন্টারে কোড মিললে তবেই বিলে পয়েন্ট খাটে (মালিক, ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⛔ নম্বরটা গ্রাহকের খাতার নম্বরই হতে হবে — নইলে যে-কেউ নিজের ফোনে কোড এনে
 *    অন্যের পয়েন্ট ভাঙাত।
 * ⓘ কোড কেবল হ্যাশ হয়ে ক্যাশে থাকে, ৫ মিনিট; ৫ বার ভুল হলে নতুন কোড লাগে।
 *    মিলে গেলে ৩০ মিনিট ঐ ক্যাশিয়ার আর ঐ গ্রাহকের জন্য "সম্মতি আছে"।
 */
final class PointsOtp
{
    public const SETTING = 'sales.points_otp';

    private const CODE_TTL = 300;

    private const OK_TTL = 1800;

    private const MAX_TRIES = 5;

    public function __construct(private readonly SettingsService $settings) {}

    public function on(): bool
    {
        return $this->settings->enabled(self::SETTING);
    }

    public static function okKey(int $userId, int $customerId): string
    {
        return 'pos.points_ok.'.$userId.'.'.$customerId;
    }

    private static function codeKey(int $userId, int $customerId): string
    {
        return 'pos.points_otp.'.$userId.'.'.$customerId;
    }

    /** ⓘ শেষ ১০ অঙ্ক মেলানো — +88, 88, 0 আগে থাকুক বা না থাকুক */
    private static function tail(string $phone): string
    {
        return substr((string) preg_replace('/\D+/', '', $phone), -10);
    }

    public function send(Customer $customer, int $userId, string $phone): void
    {
        $own = trim((string) $customer->phone);

        if ($own === '' || strlen(self::tail($phone)) < 10 || self::tail($phone) !== self::tail($own)) {
            throw ValidationException::withMessages(['phone' => __('sales::counter.pts_phone_mismatch')]);
        }

        $code = (string) random_int(100000, 999999);
        Cache::put(self::codeKey($userId, (int) $customer->id), ['hash' => hash('sha256', $code), 'tries' => 0], self::CODE_TTL);

        $body = __('sales::counter.pts_otp_sms', ['code' => $code]);
        app(SmsOutboxService::class)->queue($own, $body, 'points_otp', (int) $customer->id);

        if (filled($customer->email)) {
            // ⭐ মেইল সারিতে — ধীর মেইল-সার্ভার কাউন্টার আটকায় না (লাইভ-পূর্ব রিভিউ, ২০ ডিসেম্বর ২০২৬)
            $to = (string) $customer->email;
            $subject = (string) __('sales::counter.pts_otp_subject');
            $customerId = (int) $customer->id;
            dispatch(function () use ($to, $subject, $body, $customerId): void {
                try {
                    Mail::raw($body, fn ($m) => $m->to($to)->subject($subject));
                } catch (\Throwable $e) {
                    // ⓘ ইমেইল না গেলেও SMS-এর কোড চলে — বিক্রি আটকায় না; ⛔ লগে কোড বা লেখা নয়
                    Log::warning('points otp mail failed', ['customer' => $customerId, 'error' => class_basename($e)]);
                }
            });
        }
    }

    public function verify(Customer $customer, int $userId, string $code): bool
    {
        $key = self::codeKey($userId, (int) $customer->id);
        $held = Cache::get($key);

        if (! is_array($held) || ($held['tries'] ?? 0) >= self::MAX_TRIES) {
            Cache::forget($key);

            return false;
        }

        if (! hash_equals((string) $held['hash'], hash('sha256', trim($code)))) {
            $held['tries'] = (int) ($held['tries'] ?? 0) + 1;
            Cache::put($key, $held, self::CODE_TTL);

            return false;
        }

        Cache::forget($key);
        Cache::put(self::okKey($userId, (int) $customer->id), true, self::OK_TTL);

        return true;
    }

    /** ⛔ বিল জমার সময় — সুইচ চালু আর সম্মতি নেই হলে পয়েন্ট খাটে না */
    public function assertAgreed(Customer $customer, int $userId): void
    {
        if ($this->on() && ! Cache::has(self::okKey($userId, (int) $customer->id))) {
            throw ValidationException::withMessages(['points' => __('sales::counter.pts_otp_needed')]);
        }
    }
}
