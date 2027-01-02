<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Payments;

use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Support\ConnectionCheck;

/**
 * একটা পেমেন্ট গেটওয়ের চালক (D3, 19 Dec 2026)।
 *
 * ⛔ নিয়ম তিনটা, প্রতিটা চালকের:
 *   ১. `start()` গেটওয়ের পাতার ঠিকানা ফেরায়; টাকার অঙ্ক আমাদের কাছ থেকে, ব্রাউজার থেকে নয়।
 *   ২. `verify()` ব্রাউজার বা IPN-এর কথা বিশ্বাস করে না — সই/হ্যাশ মেলায়, তারপর গেটওয়ের সার্ভারে আবার জিজ্ঞেস করে।
 *   ৩. চাবি কেবল [[PaymentGateway::secret()]] থেকে; লগে বা ভুলের বার্তায় চাবি যায় না।
 */
interface Gateway
{
    /** @param array{success: string, fail: string, cancel: string, ipn: string} $urls */
    public function start(PaymentGateway $account, OnlinePayment $payment, array $buyer, array $urls): StartedPayment;

    /** @param array<string, mixed> $input ফেরার বা IPN-এর অনুরোধের ঘরগুলো */
    public function verify(PaymentGateway $account, OnlinePayment $payment, array $input): Verified;

    /**
     * ⭐ ক্রেতা না ফিরলে বা উত্তর হারালে — ব্রাউজারের কিছু ছাড়াই গেটওয়ের সার্ভারকে আমাদের নম্বরে জিজ্ঞেস (৩১ ডিসেম্বর ২০২৬)।
     * ⛔ এখানে টাকা কাটা হয় না, কেবল জানা; উত্তর না এলে বা চেষ্টা এখনো খোলা থাকলে [[Verified::wait()]]।
     */
    public function recheck(PaymentGateway $account, OnlinePayment $payment): Verified;

    /** ⭐ চাবি কাজ করে কি না — গেটওয়েকে জিজ্ঞেস, কোনো টাকা বা অর্ডার ছাড়া (৩১ ডিসেম্বর ২০২৬) */
    public function check(PaymentGateway $account): ConnectionCheck;

    /** ⓘ ফেরত — সফল হলে গেটওয়ের ফেরতের নম্বর; `null` = গেটওয়ে ফেরত দেয়নি। ⛔ পাঠিয়ে উত্তর না এলে [[RefundUnsure]], `null` নয় */
    public function refund(PaymentGateway $account, OnlinePayment $payment, string $amount, string $reason): ?string;
}
