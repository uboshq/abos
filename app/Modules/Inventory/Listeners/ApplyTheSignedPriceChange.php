<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Inventory\Models\PriceChange;
use App\Modules\Inventory\Services\PriceChanges;

/**
 * ⭐ একসাথে দাম বদলের শেষ সিদ্ধান্ত — "হ্যাঁ" হলে দাম বসে, "না" হলে কাগজ "না" হয়ে থাকে ([[PriceChanges::applySigned()]], 12 Dec 2026)।
 * ⓘ ইঞ্জিন ঘটনাটা ছোড়ে কেবল শেষ সিদ্ধান্তে — মাঝের ধাপে কিছুই বসে না।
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
