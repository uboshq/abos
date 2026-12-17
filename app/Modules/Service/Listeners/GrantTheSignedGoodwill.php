<?php

declare(strict_types=1);

namespace App\Modules\Service\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\Actor;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Service\Models\GoodwillRequest;
use App\Modules\Service\Services\Goodwill;

/**
 * ⭐ সার্ভিসের ফাঁক ১৪৩ — গুডউইলের শেষ সই: "হ্যাঁ" হলে কাজ বিনা টাকার, "না" হলে আগের মতো ([[Goodwill::applySigned()]])।
 */
final class GrantTheSignedGoodwill
{
    public function __construct(private readonly Goodwill $goodwill) {}

    public function handle(ApprovalDecided $event): void
    {
        $p = $event->payload;

        if (($p['module'] ?? null) !== Goodwill::MODULE
            || ($p['action'] ?? null) !== Goodwill::ACTION
            || ($p['approvable_type'] ?? null) !== GoodwillRequest::class
            || ! in_array($p['status'] ?? null, [Approval::APPROVED, Approval::REJECTED], true)) {
            return;
        }

        CompanyContext::forCompany($event->companyId, function () use ($p): void {
            $approval = Approval::query()->find((int) ($p['approval_id'] ?? 0));

            if ($approval !== null) {
                $this->goodwill->applySigned($approval, Actor::userId());
            }
        });
    }
}
