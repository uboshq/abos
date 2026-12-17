<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\ReceiptFiscalMark;

/** ⓘ Pos বন্ধ — রসিদে EFD-র সারি নেই ([[ReceiptFiscalMark]]). */
final class NoReceiptFiscalMark implements ReceiptFiscalMark
{
    public function forInvoice(int $invoiceId): ?array
    {
        return null;
    }
}
