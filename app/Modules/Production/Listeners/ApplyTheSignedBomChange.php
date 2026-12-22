<?php

declare(strict_types=1);

namespace App\Modules\Production\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Production\Models\BomChange;
use App\Modules\Production\Services\BomChanges;

/**
 * ⭐ BOM বদলের প্রস্তাবে (ECO) শেষ সই পড়লে নতুন সংস্করণ চালু, "না"-তে ফেরানো ([[BomChanges::applySigned()]])।
 */
final class ApplyTheSignedBomChange
{
    public function __construct(private readonly BomChanges $changes) {}

    public function handle(ApprovalDecided $event): void
    {
        $p = $event->payload;

        if (($p['module'] ?? null) !== BomChanges::MODULE
            || ($p['action'] ?? null) !== BomChanges::ACTION
            || ($p['approvable_type'] ?? null) !== BomChange::class
            || ! in_array($p['status'] ?? null, [Approval::APPROVED, Approval::REJECTED], true)) {
            return;
        }

        CompanyContext::forCompany($event->companyId, function () use ($p): void {
            $approval = Approval::query()->find((int) ($p['approval_id'] ?? 0));

            if ($approval !== null) {
                $this->changes->applySigned($approval);
            }
        });
    }
}
