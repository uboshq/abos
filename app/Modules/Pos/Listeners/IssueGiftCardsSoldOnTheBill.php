<?php

declare(strict_types=1);

namespace App\Modules\Pos\Listeners;

use App\Core\Support\CompanyContext;
use App\Modules\Pos\Services\BillGiftCards;
use App\Modules\Sales\Events\InvoiceConfirmed;
use App\Modules\Sales\Models\SalesInvoice;

/**
 * ⭐ বিল নিশ্চিত হলে তার গিফট-কার্ড সারির কার্ড খোলা আর টাকাটা বিক্রি থেকে দায়ে (২১৫১) সরানো ([[BillGiftCards::issueFor()]])।
 * ⓘ একবারই — চাবি বিল + সারি; আবার চললে কিছুই দ্বিগুণ হয় না। ⛔ ভুল চুপ করে গেলানো হয় না: কার্ড টাকার জিনিস।
 */
final class IssueGiftCardsSoldOnTheBill
{
    public function __construct(private readonly BillGiftCards $cards) {}

    public function handle(InvoiceConfirmed $event): void
    {
        $invoice = SalesInvoice::query()->withoutGlobalScopes()->where('public_id', $event->publicId)->first();
        if ($invoice === null) {
            return;
        }

        CompanyContext::forCompany((int) $invoice->company_id, fn () => $this->cards->issueFor($invoice));
    }
}
