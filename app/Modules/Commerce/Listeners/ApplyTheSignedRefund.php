<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Commerce\Models\OnlineRefund;
use App\Modules\Commerce\Services\OnlinePayments;

/**
 * ⭐ ফেরতে শেষ সই পড়লে টাকা ফেরে (গেটওয়েকে বলা বা পোর্টালের নম্বর), "না"-তে কিছুই না ([[OnlinePayments::applySigned()]], 17 Dec 2026)।
 */
final class ApplyTheSignedRefund
{
    public function __construct(private readonly OnlinePayments $payments) {}

    public function handle(ApprovalDecided $event): void
    {
        $p = $event->payload;

        if (($p['module'] ?? null) !== OnlinePayments::MODULE
            || ($p['action'] ?? null) !== OnlinePayments::REFUND
            || ($p['approvable_type'] ?? null) !== OnlineRefund::class
            || ! in_array($p['status'] ?? null, [Approval::APPROVED, Approval::REJECTED], true)) {
            return;
        }

        CompanyContext::forCompany($event->companyId, function () use ($p): void {
            $approval = Approval::query()->find((int) ($p['approval_id'] ?? 0));

            if ($approval !== null) {
                $this->payments->applySigned($approval);
            }
        });
    }
}
