<?php

declare(strict_types=1);

namespace App\Modules\Sales\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Sales\Models\PriceChange;
use App\Modules\Sales\Services\PriceChanges;

/**
 * ⭐ দাম বদলের কাগজে শেষ সই পড়লে নতুন দাম বসে, "না" হলে কাগজ "না" — কোনো দাম বদলায় না ([[PriceChanges::applySigned()]])।
 */
final class ApplyTheSignedPriceChange
{
    public function __construct(private readonly PriceChanges $changes) {}

    public function handle(ApprovalDecided $event): void
    {
        $p = $event->payload;

        if (($p['module'] ?? null) !== PriceChanges::MODULE
            || ($p['action'] ?? null) !== PriceChanges::ACTION
            || ($p['approvable_type'] ?? null) !== PriceChange::class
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
