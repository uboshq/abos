<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Customer\Models\Customer;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ পুরনো কেনায় বিক্রেতার মোবাইলে কোড — নমুনা s4-এর "OTP পাঠান" (মালিক, ৩১ ডিসেম্বর ২০২৬: "শীঘ্রই" আর নয়)।
 *
 * ⓘ সুইচ `sales.buy_seller_otp` শুরুতে বন্ধ — SMS খরচ দোকানের, তাই দোকান চালু করে। চালু থাকলে কোড না মিললে কেনা হয় না ([[TradeInService::buyBack()]])।
 */
final class SellerOtp extends CounterCode
{
    public const SETTING = 'sales.buy_seller_otp';

    protected static function purpose(): string
    {
        return 'seller';
    }

    protected function setting(): string
    {
        return self::SETTING;
    }

    protected function text(string $code): string
    {
        return (string) __('sales::counter.buy_otp_sms', ['code' => $code]);
    }

    /** ⛔ কেনা জমার সময় — সুইচ চালু আর কোড না মিললে কিছুই কেনা হয় না */
    public function assertAgreed(Customer $seller, int $userId): void
    {
        if (! $this->agreed($seller, $userId)) {
            throw ValidationException::withMessages(['trade_in.otp' => __('sales::counter.buy_otp_needed')]);
        }
    }
}
