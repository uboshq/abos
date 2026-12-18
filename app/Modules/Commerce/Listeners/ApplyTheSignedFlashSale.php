<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Commerce\Models\FlashSale;
use App\Modules\Commerce\Services\FlashSales;

/**
 * ⭐ D5চ — ফ্ল্যাশ সেলে শেষ সই পড়লে চালু (সময় এলে তাকে দাম বসে), "না"-তে ফেরানো ([[FlashSales::applySigned()]], 24 Dec 2026)।
 */
final class ApplyTheSignedFlashSale
{
    public function __construct(private readonly FlashSales $sales) {}

    public function handle(ApprovalDecided $event): void
    {
        $p = $event->payload;

        if (($p['module'] ?? null) !== FlashSales::MODULE
            || ($p['action'] ?? null) !== FlashSales::ACTION
            || ($p['approvable_type'] ?? null) !== FlashSale::class
            || ! in_array($p['status'] ?? null, [Approval::APPROVED, Approval::REJECTED], true)) {
            return;
        }

        CompanyContext::forCompany($event->companyId, function () use ($p): void {
            $approval = Approval::query()->find((int) ($p['approval_id'] ?? 0));

            if ($approval !== null) {
                $this->sales->applySigned($approval);
            }
        });
    }
}
