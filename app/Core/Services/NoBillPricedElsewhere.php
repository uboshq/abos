<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\BillPricedElsewhere;

/** ⓘ কোনো মডিউল দাম ধরে রাখে না — কাউন্টার আগের মতোই ([[BillPricedElsewhere]]). */
final class NoBillPricedElsewhere implements BillPricedElsewhere
{
    public function owner(int $salesInvoiceId): ?string
    {
        return null;
    }

    public function pricedLine(int $productId, string $rate): ?string
    {
        return null;
    }
}
