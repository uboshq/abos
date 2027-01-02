<?php

declare(strict_types=1);

namespace App\Modules\Sales\TokenDoors;

use App\Core\Contracts\OpensByToken;
use App\Core\Support\TokenDoorKey;
use App\Modules\Sales\Services\InvoicePayLinks;

/** বিলের পরিশোধ-লিংকের দরজা — চাবি লিংকের এলোমেলো ৪০ অক্ষর, খাতায় কেবল তার ছাপ; মেয়াদ পেরোলে বা বাতিলে খোলে না */
final class InvoicePayLinkDoor implements OpensByToken
{
    public function module(): string
    {
        return 'sales';
    }

    public function tokenParameter(): string
    {
        return 'token';
    }

    public function shape(): string
    {
        return '/^[A-Za-z0-9]{40}$/';
    }

    public function reason(): string
    {
        return 'Sales bill pay link - shows only that bill number and what it owes, starts a try at the company gateway';
    }

    public function open(string $token): ?TokenDoorKey
    {
        $links = app(InvoicePayLinks::class);
        $link = $links->forToken($token);

        return $link === null || ! $link->isOpen() ? null : new TokenDoorKey($link->company_id, $links->invoiceOf($link)->branch_id, $link);
    }
}
