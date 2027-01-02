<?php

declare(strict_types=1);

namespace App\Modules\Sales\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Sales\Models\InvoicePayLink;
use App\Modules\Sales\Services\InvoicePayLinks;

/** গেটওয়ের একটা চেষ্টার দরজা — চাবি আমাদের এলোমেলো নম্বর; টাকার প্রমাণ গেটওয়ে নিজে ([[InvoicePayLinks::complete()]]) */
final class InvoicePaymentTryDoor implements OpensByToken
{
    public function module(): string
    {
        return 'sales';
    }

    public function tokenParameter(): string
    {
        return 'tran';
    }

    public function shape(): string
    {
        return '/^'.InvoicePayLinks::TRAN_SHAPE.'$/';
    }

    public function reason(): string
    {
        return 'Sales gateway try - the gateway returns or tells us (IPN) by our random number; never the browser word, verified at the gateway and booked once; the result page shows only paid or not';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $links = app(InvoicePayLinks::class);
        $payment = $links->forTran($token);
        $link = $payment === null ? null : InvoicePayLink::acrossAllCompanies()->find($payment->pay_link_id);

        return $payment === null || $link === null ? null : new TokenDoorKey($payment->company_id, $links->invoiceOf($link)->branch_id, $payment);
    }
}
