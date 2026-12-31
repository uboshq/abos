<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Customer\Models\Customer;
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
final class PointsOtp extends CounterCode
{
    public const SETTING = 'sales.points_otp';

    protected static function purpose(): string
    {
        return 'points';
    }

    protected function setting(): string
    {
        return self::SETTING;
    }

    protected function text(string $code): string
    {
        return (string) __('sales::counter.pts_otp_sms', ['code' => $code]);
    }

    protected function alsoSend(Customer $customer, string $body): void
    {
        if (! filled($customer->email)) {
            return;
        }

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

    /** ⛔ বিল জমার সময় — সুইচ চালু আর সম্মতি নেই হলে পয়েন্ট খাটে না */
    public function assertAgreed(Customer $customer, int $userId): void
    {
        if (! $this->agreed($customer, $userId)) {
            throw ValidationException::withMessages(['points' => __('sales::counter.pts_otp_needed')]);
        }
    }
}
