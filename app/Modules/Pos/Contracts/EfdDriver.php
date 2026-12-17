<?php

declare(strict_types=1);

namespace App\Modules\Pos\Contracts;

use App\Modules\Pos\Models\EfdDevice;
use App\Modules\Sales\Models\SalesInvoice;

/**
 * ⭐ EFD/SDC যন্ত্রের সাথে কথা বলার পথ ([[EfdDrivers]]; ১৭ ডিসেম্বর ২০২৬) — card terminal-এর driver-এর মতো।
 */
interface EfdDriver
{
    public function key(): string;

    /**
     * বিলটা যন্ত্রে পাঠায়।
     *
     * ⓘ ফেরত `['efd_no' => …, 'qr' => …]` = যন্ত্র তখনই নম্বর দিল; `null` = হাতের যন্ত্র, নম্বর পরে হাতে বসবে।
     * ⛔ যন্ত্র ফেরালে বা সাড়া না দিলে \RuntimeException — লগে "ব্যর্থ" হয়, পরে আবার চেষ্টা।
     *
     * @return array{efd_no: string, qr: string|null}|null
     */
    public function send(EfdDevice $device, SalesInvoice $invoice): ?array;
}
