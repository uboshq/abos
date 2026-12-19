<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Pms;

/**
 * PMS-এর উত্তর: accepted (ফোলিওতে বসেছে), sent (নিয়েছে, মেলানো পরে — হাতে বা PMS-এর ফিরতি খবরে), refused (ফিরিয়েছে — আবার পাঠালেও
 * একই হবে), retry (পৌঁছানো যায়নি বা PMS-এর নিজের ভুল — পরে আবার)।
 */
final class PmsResult
{
    public const ACCEPTED = 'accepted';

    public const SENT = 'sent';

    public const REFUSED = 'refused';

    public const RETRY = 'retry';

    private function __construct(public readonly string $status, public readonly ?string $ref, public readonly ?string $message) {}

    public static function accepted(?string $ref): self
    {
        return new self(self::ACCEPTED, $ref, null);
    }

    public static function sent(?string $ref = null): self
    {
        return new self(self::SENT, $ref, null);
    }

    public static function refused(string $message): self
    {
        return new self(self::REFUSED, null, $message);
    }

    public static function retry(string $message): self
    {
        return new self(self::RETRY, null, $message);
    }
}
