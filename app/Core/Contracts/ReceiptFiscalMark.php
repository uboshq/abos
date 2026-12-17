<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ রসিদে সরকারি যন্ত্রের ছাপ (NBR EFD/SDC নম্বর + QR) — বিক্রয় Pos চেনে না, চুক্তি চেনে (১৭ ডিসেম্বর ২০২৬)।
 * ⓘ Pos বন্ধ থাকলে কোরের খালি বাস্তবায়ন ([[NoReceiptFiscalMark]]) — রসিদে সারিটাই আসে না।
 */
interface ReceiptFiscalMark
{
    /** @return array{label: string, number: string, device: string, qr: string|null}|null */
    public function forInvoice(int $invoiceId): ?array;
}
