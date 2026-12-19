<?php

declare(strict_types=1);

namespace App\Modules\Pos\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Pos\Models\GiftCard;
use App\Modules\Pos\Services\GiftCardService;

/**
 * ⭐ বিনামূল্যের গিফট কার্ডের শেষ সই — "হ্যাঁ"-তে কার্ড চালু আর খাতায়, "না"-তে বাতিল ([[GiftCardService::applySignedFree()]])।
 */
final class ApplyTheSignedFreeGiftCard
{
    public function __construct(private readonly GiftCardService $cards) {}

    public function handle(ApprovalDecided $event): void
    {
        $p = $event->payload;

        if (($p['module'] ?? null) !== GiftCardService::MODULE
            || ($p['action'] ?? null) !== GiftCardService::FREE_ACTION
            || ($p['approvable_type'] ?? null) !== GiftCard::class
            || ! in_array($p['status'] ?? null, [Approval::APPROVED, Approval::REJECTED], true)) {
            return;
        }

        CompanyContext::forCompany($event->companyId, function () use ($p): void {
            $approval = Approval::query()->find((int) ($p['approval_id'] ?? 0));

            if ($approval !== null) {
                $this->cards->applySignedFree($approval);
            }
        });
    }
}
