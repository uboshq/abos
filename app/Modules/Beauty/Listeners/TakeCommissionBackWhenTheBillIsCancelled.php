<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Listeners;

use App\Modules\Beauty\Commission\BeautyCommissionFeed;
use App\Modules\Sales\Events\InvoiceCancelled;
use App\Modules\Sales\Models\SalesInvoice;

/** A cancelled bill's commission is turned back in full, once, in the month of the cancellation ([[BeautyCommissionFeed::cancelled()]]) */
final class TakeCommissionBackWhenTheBillIsCancelled
{
    public function __construct(private readonly BeautyCommissionFeed $feed) {}

    public function handle(InvoiceCancelled $event): void
    {
        $invoice = SalesInvoice::query()->where('public_id', $event->publicId)->first();
        if ($invoice === null) {
            return;
        }
        // the bill is already cancelled in the books - a commission mistake does not stop it; the log carries it
        try {
            $this->feed->cancelled((int) $invoice->id, now()->format('Y-m'));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
