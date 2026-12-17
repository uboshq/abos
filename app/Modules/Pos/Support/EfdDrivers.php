<?php

declare(strict_types=1);

namespace App\Modules\Pos\Support;

use App\Modules\Pos\Contracts\EfdDriver;
use App\Modules\Pos\Models\EfdDevice;
use App\Modules\Sales\Models\SalesInvoice;
use InvalidArgumentException;

/**
 * ⭐ EFD যন্ত্রের driver-এর তালিকা ([[EfdDriver]]; ১৭ ডিসেম্বর ২০২৬)।
 * ⓘ আজ কেবল `manual` — NBR-এর আসল API এলে এখানে একটা নতুন key আর class বসবে, বাকি কিছু বদলাবে না।
 */
final class EfdDrivers
{
    public const MANUAL = 'manual';

    /** @var array<string, EfdDriver> ⓘ পরে আসা driver (আসল NBR API, বা টেস্টের নকল যন্ত্র) */
    private array $extra = [];

    public function extend(EfdDriver $driver): void
    {
        $this->extra[$driver->key()] = $driver;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_values(array_unique([self::MANUAL, ...array_keys($this->extra)]));
    }

    public function for(string $key): EfdDriver
    {
        if (isset($this->extra[$key])) {
            return $this->extra[$key];
        }

        return match ($key) {
            self::MANUAL => new class implements EfdDriver
            {
                public function key(): string
                {
                    return EfdDrivers::MANUAL;
                }

                // ⓘ যন্ত্রে ক্যাশিয়ার নিজে তোলেন; যন্ত্রের ছাপা নম্বর লগে হাতে বসে ([[EfdLink::recordManual()]])
                public function send(EfdDevice $device, SalesInvoice $invoice): ?array
                {
                    return null;
                }
            },
            default => throw new InvalidArgumentException('pos::efd.unknown_driver'),
        };
    }
}
