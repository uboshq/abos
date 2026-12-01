<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\SalesIntel\Services\EntryService;

/**
 * ইঞ্জিনের সিদ্ধান্ত এন্ট্রিতে — অনুমোদিত, বাতিল বা সংশোধনে ফেরত (সেলস ইন্টেলিজেন্স ধাপ ৩; [[EntryService::decided()]])।
 */
final class MoveTheEntryOnItsDecision
{
    public function handle(ApprovalDecided $event): void
    {
        if (($event->payload['module'] ?? null) !== EntryService::MODULE
            || ($event->payload['action'] ?? null) !== EntryService::ACTION
            || ! in_array($event->payload['status'] ?? null, [Approval::APPROVED, Approval::REJECTED, Approval::RETURNED], true)) {
            return;
        }

        $approval = Approval::query()->withoutGlobalScopes()->find((int) ($event->payload['approval_id'] ?? 0));

        if ($approval === null) {
            return;
        }

        CompanyContext::forCompany((int) $approval->company_id, fn () => app(EntryService::class)->decided($approval));
    }
}
