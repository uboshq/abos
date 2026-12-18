<?php

declare(strict_types=1);

namespace App\Modules\Crm\Support;

use Carbon\CarbonImmutable;

/**
 * টাইমলাইনের একটা ঘটনা — বিল, আদায়, ফেরত, পয়েন্ট, বার্তা, স্তরের বদল বা সম্মতি।
 *
 * ⓘ `kind` লেখার চাবি (`crm::timeline.kind.<kind>`), `amount` টাকা বা পয়েন্ট (চিহ্নসহ), `status` উৎসের নিজের অবস্থা।
 */
final readonly class TimelineEntry
{
    public function __construct(
        public string $kind,
        public CarbonImmutable $at,
        public ?string $documentNo,
        public ?string $amount,
        public ?string $status,
        public string $sourceType,
        public int $sourceId,
        public ?string $note = null,
    ) {}
}
