<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\SalesIntel\Services\EntryService;
use App\Modules\SalesIntel\Services\TargetPlans;

/**
 * অনুমোদন ইঞ্জিনের শেষ সিদ্ধান্ত লক্ষ্যের সংস্করণে বসানো — এন্ট্রির শ্রোতার একই ধাঁচ ([[MoveTheEntryOnItsDecision]])।
 *
 * ⓘ কেবল sales_intel · target_plan; অনুমোদিত, প্রত্যাখ্যাত বা সংশোধনে ফেরত — মাঝের ধাপ নয়।
 */
final class MoveTheTargetPlanOnItsDecision
{
    public function handle(ApprovalDecided $event): void
    {
        if (($event->payload['module'] ?? null) !== EntryService::MODULE
            || ($event->payload['action'] ?? null) !== TargetPlans::ACTION
            || ! in_array($event->payload['status'] ?? null, [Approval::APPROVED, Approval::REJECTED, Approval::RETURNED], true)) {
            return;
        }

        $approval = Approval::query()->withoutGlobalScopes()->find((int) ($event->payload['approval_id'] ?? 0));

        if ($approval === null) {
            return;
        }

        CompanyContext::forCompany((int) $approval->company_id, fn () => app(TargetPlans::class)->decided($approval));
    }
}
