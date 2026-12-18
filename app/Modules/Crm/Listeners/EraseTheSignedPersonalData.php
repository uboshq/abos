<?php

declare(strict_types=1);

namespace App\Modules\Crm\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\Actor;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Crm\Models\DataRequest;
use App\Modules\Crm\Services\PersonalData;

/**
 * ⭐ তথ্য মোছার শেষ সই — মোছা; "না" — অনুরোধ ফেরানো ([[PersonalData::applySigned()]])।
 */
final class EraseTheSignedPersonalData
{
    public function __construct(private readonly PersonalData $data) {}

    public function handle(ApprovalDecided $event): void
    {
        $p = $event->payload;

        if (($p['module'] ?? null) !== PersonalData::MODULE
            || ($p['action'] ?? null) !== PersonalData::ACTION
            || ($p['approvable_type'] ?? null) !== DataRequest::class
            || ! in_array($p['status'] ?? null, [Approval::APPROVED, Approval::REJECTED], true)) {
            return;
        }

        CompanyContext::forCompany($event->companyId, function () use ($p): void {
            $approval = Approval::query()->find((int) ($p['approval_id'] ?? 0));

            if ($approval !== null) {
                $this->data->applySigned($approval, Actor::userId());
            }
        });
    }
}
