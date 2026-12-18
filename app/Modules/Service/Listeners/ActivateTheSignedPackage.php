<?php

declare(strict_types=1);

namespace App\Modules\Service\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\Actor;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Service\Models\PackageSale;
use App\Modules\Service\Services\PackageDesk;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৯ — ছাড়সহ প্যাকেজের শেষ সই: "হ্যাঁ" হলে টাকা নেওয়া আর চালু, "না" হলে বাতিল ([[PackageDesk::applySigned()]])।
 */
final class ActivateTheSignedPackage
{
    public function __construct(private readonly PackageDesk $desk) {}

    public function handle(ApprovalDecided $event): void
    {
        $p = $event->payload;

        if (($p['module'] ?? null) !== PackageDesk::MODULE
            || ($p['action'] ?? null) !== PackageDesk::ACTION
            || ($p['approvable_type'] ?? null) !== PackageSale::class
            || ! in_array($p['status'] ?? null, [Approval::APPROVED, Approval::REJECTED], true)) {
            return;
        }

        CompanyContext::forCompany($event->companyId, function () use ($p): void {
            $approval = Approval::query()->find((int) ($p['approval_id'] ?? 0));

            if ($approval !== null) {
                $this->desk->applySigned($approval, Actor::userId());
            }
        });
    }
}
