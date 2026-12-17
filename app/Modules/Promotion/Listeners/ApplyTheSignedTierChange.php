<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Promotion\Models\TierChange;
use App\Modules\Promotion\Services\MemberTiers;

/**
 * ⭐ স্তর হাতে বদলের শেষ সই পড়লে নতুন স্তর বসে; "না" হলে অনুরোধ "বাতিল" লেখা থাকে ([[MemberTiers::applySigned()]])।
 */
final class ApplyTheSignedTierChange
{
    public function __construct(private readonly MemberTiers $tiers) {}

    public function handle(ApprovalDecided $event): void
    {
        $p = $event->payload;

        if (($p['module'] ?? null) !== MemberTiers::MODULE
            || ($p['action'] ?? null) !== MemberTiers::ACTION
            || ($p['approvable_type'] ?? null) !== TierChange::class
            || ! in_array($p['status'] ?? null, [Approval::APPROVED, Approval::REJECTED], true)) {
            return;
        }

        CompanyContext::forCompany($event->companyId, function () use ($p): void {
            $approval = Approval::query()->find((int) ($p['approval_id'] ?? 0));

            if ($approval !== null) {
                $this->tiers->applySigned($approval);
            }
        });
    }
}
