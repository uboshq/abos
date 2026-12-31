<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Payments;

/**
 * ⓘ গেটওয়ের সার্ভার থেকে মিলিয়ে আনা ফল — ব্রাউজার বা IPN-এর কথা নয় (D3, 19 Dec 2026)।
 * `ok` সত্যি কেবল তখনই যখন সই/হ্যাশ মিলেছে **আর** গেটওয়ের নিজের সার্ভার বলেছে টাকা এসেছে।
 */
final class Verified
{
    /** @param array<string, mixed> $raw */
    public function __construct(
        public readonly bool $ok,
        public readonly string $tranId,
        public readonly ?string $gatewayRef,
        public readonly ?string $amount,
        public readonly ?string $currency,
        public readonly array $raw = [],
        public readonly ?string $reason = null,
        /** ⓘ গেটওয়ে উত্তর দেয়নি বা এখনো খোলা — কিছুই ঠিক হয়নি, তাই "ব্যর্থ"-ও নয়; পরে আবার জিজ্ঞেস ([[OnlinePayments::recheckDue()]]) */
        public readonly bool $pending = false,
    ) {}

    /** @param array<string, mixed> $raw */
    public static function no(string $tranId, string $reason, array $raw = []): self
    {
        return new self(false, $tranId, null, null, null, $raw, $reason);
    }

    /** @param array<string, mixed> $raw */
    public static function wait(string $tranId, string $reason, array $raw = []): self
    {
        return new self(false, $tranId, null, null, null, $raw, $reason, true);
    }
}
