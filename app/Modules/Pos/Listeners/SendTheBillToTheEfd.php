<?php

declare(strict_types=1);

namespace App\Modules\Pos\Listeners;

use App\Core\Support\CompanyContext;
use App\Modules\Pos\Services\EfdLink;
use App\Modules\Sales\Events\InvoiceConfirmed;
use App\Modules\Sales\Models\SalesInvoice;
use Throwable;

/**
 * ⭐ কাউন্টারের বিল পাকা হলেই EFD/SDC যন্ত্রে ([[EfdLink::queue()]]; ১৭ ডিসেম্বর ২০২৬)।
 * ⛔ এখানে কিছু ভাঙলেও বিক্রি ফেরে না — ভুলটা লেখা থাকে, বিল লগে থাকলে পরে আবার চেষ্টা।
 */
final class SendTheBillToTheEfd
{
    public function __construct(private readonly EfdLink $efd) {}

    public function handle(InvoiceConfirmed $event): void
    {
        try {
            $invoice = SalesInvoice::query()->withoutGlobalScopes()->where('public_id', $event->publicId)->first();
            if ($invoice === null || $invoice->idempotency_key === null) {
                return;
            }

            CompanyContext::forCompany((int) $invoice->company_id, fn () => $this->efd->queue($invoice));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
