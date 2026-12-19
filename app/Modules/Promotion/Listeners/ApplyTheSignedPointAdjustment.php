<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Promotion\Models\PointAdjustment;
use App\Modules\Promotion\Services\PointAdjustments;

/**
 * ⭐ হাতে পয়েন্ট বদলের শেষ অনুমোদন পড়লে খাতায় বসে; প্রত্যাখ্যাত হলে অনুরোধ "প্রত্যাখ্যাত" লেখা থাকে ([[PointAdjustments::applySigned()]])।
 */
final class ApplyTheSignedPointAdjustment
{
    public function __construct(private readonly PointAdjustments $adjustments) {}

    public function handle(ApprovalDecided $event): void
    {
        $p = $event->payload;

        if (($p['module'] ?? null) !== PointAdjustments::MODULE
            || ($p['action'] ?? null) !== PointAdjustments::ACTION
            || ($p['approvable_type'] ?? null) !== PointAdjustment::class
            || ! in_array($p['status'] ?? null, [Approval::APPROVED, Approval::REJECTED], true)) {
            return;
        }

        CompanyContext::forCompany($event->companyId, function () use ($p): void {
            $approval = Approval::query()->find((int) ($p['approval_id'] ?? 0));

            if ($approval !== null) {
                $this->adjustments->applySigned($approval);
            }
        });
    }
}
