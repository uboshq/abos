<?php

declare(strict_types=1);

namespace App\Modules\Service\Events;

use App\Core\Events\DomainEvent;
use App\Modules\Service\Models\JobCard;

/**
 * ⭐ সার্ভিসের ফাঁক ১৮৯ (sv26b) — কাজের ধাপ বদল, মডিউলের শ্রোতাদের জন্য (module.php-র 'listeners' কেবল DomainEvent মানে)।
 *   ⓘ [[JobCardStatusChanged]] থাকে আগের মতো (CRM শোনে, after-commit); এটা তার পাশে, লেনদেন পাকা হওয়ার পরে ছোড়া হয়
 *   ([[JobCard::booted()]]) — ফিরে যাওয়া লেনদেনের খবর যায় না।
 */
final class JobStageMoved extends DomainEvent
{
    public static function from(JobCard $job, ?string $from, string $to): self
    {
        return new self(
            publicId: (string) $job->public_id,
            payload: ['job_id' => (int) $job->id, 'from' => $from, 'to' => $to],
            companyId: (int) $job->company_id,
        );
    }

    public function jobId(): int
    {
        return (int) ($this->payload['job_id'] ?? 0);
    }

    public function to(): string
    {
        return (string) ($this->payload['to'] ?? '');
    }
}
