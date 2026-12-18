<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Support\Money;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Payments\Verified;

/**
 * ⭐ গ্যাপ ৬৮ — গেটওয়ে কত রাখল: টাকা এলে সারিতে লেখা, যাতে settlement মিলানোয় ([[CardSettlements]]) কর্মী জানেন কত ফি হওয়ার কথা।
 * ⓘ আগে গেটওয়ের নিজের কথা (SSLCommerz-এর amount − store_amount); না পেলে পদ্ধতির `fee_percent` থেকে হিসাব; কিছুই না থাকলে ফাঁকা।
 * ⛔ খাতায় এখানে কিছু নয় — টাকা clearing-এ পুরোটা বসে (কাউন্টারের কার্ড রসিদের একই পথ); ফি খরচে যায় settlement-এর সইয়ে।
 * ⛔ গেটওয়ের বলা ফি অঙ্কের বেশি বা ঋণাত্মক হলে মানা নয় — হার থেকে হিসাব।
 */
final class GatewayFees
{
    public const FROM_GATEWAY = 'gateway';

    public const FROM_RATE = 'rate';

    /** @return array{0:?string,1:?string} [ফি, কোথা থেকে] */
    public function for(OnlinePayment $payment, Verified $verified): array
    {
        $amount = (string) $payment->amount;
        $told = $this->told($verified->raw, $amount);

        if ($told !== null) {
            return [$told, self::FROM_GATEWAY];
        }

        $rate = PaymentGateway::query()->with('paymentMethod')->find($payment->gateway_id)?->paymentMethod?->fee_percent;

        if ($rate === null || ! is_numeric((string) $rate) || bccomp((string) $rate, '0', 4) <= 0) {
            return [null, null];
        }

        return [Money::round(bcdiv(bcmul($amount, (string) $rate, 6), '100', 6), 2), self::FROM_RATE];
    }

    /** @param  array<string, mixed>  $raw */
    private function told(array $raw, string $amount): ?string
    {
        $paid = $raw['amount'] ?? null;
        $kept = $raw['store_amount'] ?? null;

        if (! is_numeric($paid) || ! is_numeric($kept)) {
            return null;
        }

        $fee = bcsub((string) $paid, (string) $kept, 4);

        if (bccomp($fee, '0', 4) < 0 || bccomp($fee, $amount, 4) >= 0) {
            return null;
        }

        return Money::round($fee, 2);
    }
}
