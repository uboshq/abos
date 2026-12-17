<?php

declare(strict_types=1);

namespace App\Core\Support;

use Carbon\CarbonImmutable;

/** বিক্রির একটা কাগজের সারি — মডেল নয়, শুধু যা দেখাতে লাগে ([[CustomerSalesPapers]]) */
final readonly class SalesPaperRow
{
    public function __construct(
        public string $kind,
        public int $id,
        public ?string $document_no,
        public ?CarbonImmutable $trx_date,
        public string $amount,
        public string $status,
        public string $sourceType,
    ) {}
}
