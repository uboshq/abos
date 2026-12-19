<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Listeners;

use App\Modules\Beauty\Prepaid\PrepaidReturns;
use App\Modules\Sales\Events\InvoiceCancelled;
use App\Modules\Sales\Models\SalesInvoice;

/** A cancelled bill gives back what it took from a package or a wallet, and the income is turned back ([[PrepaidReturns::cancelled()]]) */
final class GivePrepaidBackWhenTheBillIsCancelled
{
    public function __construct(private readonly PrepaidReturns $returns) {}

    public function handle(InvoiceCancelled $event): void
    {
        $invoice = SalesInvoice::query()->where('public_id', $event->publicId)->first();
        if ($invoice === null) {
            return;
        }
        // the bill is already cancelled in the books - a prepaid mistake does not stop it; the log carries it
        try {
            $this->returns->cancelled((int) $invoice->id, (string) ($event->payload['paper_no'] ?? $invoice->document_no));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
