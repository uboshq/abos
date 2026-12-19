<?php

declare(strict_types=1);

namespace App\Modules\Sales\Events;

use App\Core\Events\DomainEvent;
use App\Modules\Sales\Models\SalesInvoice;

/**
 * A confirmed bill was cancelled by its cancellation paper ([[\App\Modules\Sales\Services\SalesInvoiceService::reverseForCancellation()]]):
 * the books are already turned back. A module that took something at confirmation (Beauty: a package session, a wallet
 * amount) gives it back here, once - a cancelled bill used to keep the session spent (Abos CO, 19 Dec 2026).
 */
final class InvoiceCancelled extends DomainEvent
{
    public static function from(SalesInvoice $invoice, string $paperNo): self
    {
        return new self(
            publicId: (string) $invoice->public_id,
            payload: [
                'invoice_id' => (int) $invoice->id,
                'document_no' => (string) $invoice->document_no,
                'paper_no' => $paperNo,
            ],
        );
    }
}
