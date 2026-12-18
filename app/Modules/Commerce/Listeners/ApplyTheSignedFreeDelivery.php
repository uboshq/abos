<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Commerce\Models\FreeDeliveryRule;
use App\Modules\Commerce\Services\FreeDelivery;

/**
 * ⭐ ফ্রি ডেলিভারির নিয়মে শেষ সই পড়লে চালু (আগেরটা শেষ), "না"-তে ফেরানো ([[FreeDelivery::applySigned()]])।
 */
final class ApplyTheSignedFreeDelivery
{
    public function __construct(private readonly FreeDelivery $rules) {}

    public function handle(ApprovalDecided $event): void
    {
        $p = $event->payload;

        if (($p['module'] ?? null) !== FreeDelivery::MODULE
            || ($p['action'] ?? null) !== FreeDelivery::ACTION
            || ($p['approvable_type'] ?? null) !== FreeDeliveryRule::class
            || ! in_array($p['status'] ?? null, [Approval::APPROVED, Approval::REJECTED], true)) {
            return;
        }

        CompanyContext::forCompany($event->companyId, function () use ($p): void {
            $approval = Approval::query()->find((int) ($p['approval_id'] ?? 0));

            if ($approval !== null) {
                $this->rules->applySigned($approval);
            }
        });
    }
}
