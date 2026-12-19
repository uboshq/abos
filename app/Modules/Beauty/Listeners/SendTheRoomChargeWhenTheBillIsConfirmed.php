<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Listeners;

use App\Modules\Beauty\Pms\RoomCharges;
use App\Modules\Sales\Events\InvoiceConfirmed;
use App\Modules\Sales\Models\SalesInvoice;

/**
 * ⭐ রুমে যাওয়া বিল নিশ্চিত → PMS-এ পাঠানোর সারিতে ([[RoomCharges::confirmed()]]; পরিকল্পনার সারি 95) — ধরে রাখা বিলে নয়।
 */
final class SendTheRoomChargeWhenTheBillIsConfirmed
{
    public function handle(InvoiceConfirmed $event): void
    {
        $id = SalesInvoice::query()->withoutGlobalScopes()->where('public_id', $event->publicId)->value('id');
        if ($id === null) {
            return;
        }
        try {
            app(RoomCharges::class)->confirmed((int) $id);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
