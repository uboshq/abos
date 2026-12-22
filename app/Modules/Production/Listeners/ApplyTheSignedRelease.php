<?php

declare(strict_types=1);

namespace App\Modules\Production\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Production\Models\ProductionOrder;
use App\Modules\Production\Services\ProductionOrders;

/**
 * ⭐ উৎপাদন আদেশ ছাড়ার সইয়ে শেষ সই পড়লে ছাড়া ([[ProductionOrders::applySignedRelease()]]); "না"-তে আদেশ পরিকল্পিতই থাকে।
 */
final class ApplyTheSignedRelease
{
    public function __construct(private readonly ProductionOrders $orders) {}

    public function handle(ApprovalDecided $event): void
    {
        $p = $event->payload;

        if (($p['module'] ?? null) !== 'production'
            || ($p['action'] ?? null) !== ProductionOrders::RELEASE_ACTION
            || ($p['approvable_type'] ?? null) !== ProductionOrder::class
            || ($p['status'] ?? null) !== Approval::APPROVED) {
            return;
        }

        CompanyContext::forCompany($event->companyId, function () use ($p): void {
            $approval = Approval::query()->find((int) ($p['approval_id'] ?? 0));

            if ($approval !== null) {
                $this->orders->applySignedRelease($approval);
            }
        });
    }
}
