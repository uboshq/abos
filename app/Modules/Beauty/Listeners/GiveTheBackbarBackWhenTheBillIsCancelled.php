<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Listeners;

use App\Modules\Beauty\Backbar\BeautyBackbarStore;
use App\Modules\Sales\Events\InvoiceCancelled;
use App\Modules\Sales\Models\SalesInvoice;

/** A cancelled bill's back-bar goods (colour, developer, mask) go back on the shelf, once each ([[BeautyBackbarStore::cancelledLines()]]) */
final class GiveTheBackbarBackWhenTheBillIsCancelled
{
    public function __construct(private readonly BeautyBackbarStore $store) {}

    public function handle(InvoiceCancelled $event): void
    {
        $invoice = SalesInvoice::query()->where('public_id', $event->publicId)->first();
        if ($invoice === null) {
            return;
        }
        try {
            foreach ($this->store->cancelledLines((int) $invoice->id) as $key) {
                $this->store->giveBack($key);
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
