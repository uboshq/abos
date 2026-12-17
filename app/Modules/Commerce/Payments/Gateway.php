<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Payments;

use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\PaymentGateway;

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

    /** ⓘ ফেরত — সফল হলে গেটওয়ের ফেরতের নম্বর */
    public function refund(PaymentGateway $account, OnlinePayment $payment, string $amount, string $reason): ?string;
}
