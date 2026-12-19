<?php

declare(strict_types=1);

namespace App\Core\Services;

use App\Core\Contracts\OrderLinePricedElsewhere;

/** ⓘ কমার্স না থাকলে — কোনো আদেশ-সারির দর অন্য কোথাও ঠিক হয়নি, বিলের দাম-নিয়ম আগের মতোই ([[OrderLinePricedElsewhere]]) */
final class NoOrderLinePricedElsewhere implements OrderLinePricedElsewhere
{
    public function agreedRate(int $salesOrderLineId): ?string
    {
        return null;
    }
}
