<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Modules\Customer\Models\Customer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ কাউন্টারে মোবাইলে পাঠানো কোড — পয়েন্ট ভাঙানো ([[PointsOtp]]) আর পুরনো কেনার বিক্রেতা ([[SellerOtp]]) একই নিয়মে।
 *
 * ⛔ কোড যায় কেবল খাতার নিজের নম্বরে; ক্যাশে কোড নয়, তার ছাপ; ৫ মিনিট চলে, ৫ বার ভুলে বাতিল; মিললে ৩০ মিনিট ঐ ক্যাশিয়ারের জন্য।
 */
abstract class CounterCode
{
    protected const CODE_TTL = 300;

    protected const OK_TTL = 1800;

    protected const MAX_TRIES = 5;

    public function __construct(private readonly SettingsService $settings) {}

    /** ক্যাশের চাবির শুরু — দুই কাজের কোড কখনো একে অন্যের দরজা খোলে না */
    abstract protected static function purpose(): string;

    abstract protected function setting(): string;

    abstract protected function text(string $code): string;

    public function on(): bool
    {
        return $this->settings->enabled($this->setting());
    }

    public static function okKey(int $userId, int $customerId): string
    {
        return 'pos.'.static::purpose().'_ok.'.$userId.'.'.$customerId;
    }

    private static function codeKey(int $userId, int $customerId): string
    {
        return 'pos.'.static::purpose().'_otp.'.$userId.'.'.$customerId;
    }

    /** ⓘ শেষ ১০ অঙ্ক মেলানো — +88, 88, 0 আগে থাকুক বা না থাকুক */
    protected static function tail(string $phone): string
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
        Cache::put(self::codeKey($userId, (int) $customer->id), ['hash' => hash('sha256', $code), 'tries' => 0], static::CODE_TTL);

        $body = $this->text($code);
        app(SmsOutboxService::class)->queue($own, $body, static::purpose().'_otp', (int) $customer->id);
        $this->alsoSend($customer, $body);
    }

    protected function alsoSend(Customer $customer, string $body): void {}

    public function verify(Customer $customer, int $userId, string $code): bool
    {
        $key = self::codeKey($userId, (int) $customer->id);
        $held = Cache::get($key);

        if (! is_array($held) || ($held['tries'] ?? 0) >= static::MAX_TRIES) {
            Cache::forget($key);

            return false;
        }

        if (! hash_equals((string) $held['hash'], hash('sha256', trim($code)))) {
            $held['tries'] = (int) ($held['tries'] ?? 0) + 1;
            Cache::put($key, $held, static::CODE_TTL);

            return false;
        }

        Cache::forget($key);
        Cache::put(static::okKey($userId, (int) $customer->id), true, static::OK_TTL);

        return true;
    }

    protected function agreed(Customer $customer, int $userId): bool
    {
        return ! $this->on() || Cache::has(static::okKey($userId, (int) $customer->id));
    }
}
