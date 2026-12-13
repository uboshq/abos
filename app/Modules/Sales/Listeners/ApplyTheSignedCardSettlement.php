<?php

declare(strict_types=1);

namespace App\Modules\Sales\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Sales\Models\CardSettlement;
use App\Modules\Sales\Services\CardSettlements;

/**
 * ⭐ settlement কাগজে শেষ সই পড়লে টাকা clearing থেকে ব্যাংকে বসে; "না" হলে খাতায় কিছু নয়, রসিদ আবার মুক্ত
 *   ([[CardSettlements::applySigned()]], মালিকের বিকল্প খ, 13 Dec 2026)।
 */
final class ApplyTheSignedCardSettlement
{
    public function __construct(private readonly CardSettlements $settlements) {}

    public function handle(ApprovalDecided $event): void
    {
        $p = $event->payload;

        if (($p['module'] ?? null) !== CardSettlements::MODULE
            || ($p['action'] ?? null) !== CardSettlements::ACTION
            || ($p['approvable_type'] ?? null) !== CardSettlement::class
            || ! in_array($p['status'] ?? null, [Approval::APPROVED, Approval::REJECTED], true)) {
            return;
        }

        CompanyContext::forCompany($event->companyId, function () use ($p): void {
            $approval = Approval::query()->find((int) ($p['approval_id'] ?? 0));

            if ($approval !== null) {
                $this->settlements->applySigned($approval);
            }
        });
    }
}
