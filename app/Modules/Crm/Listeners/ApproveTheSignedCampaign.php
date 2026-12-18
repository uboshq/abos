<?php

declare(strict_types=1);

namespace App\Modules\Crm\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\Actor;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Crm\Models\Campaign;
use App\Modules\Crm\Services\Campaigns;

/**
 * ⭐ প্রচারণার শেষ সই — অনুমোদিত; "না" — খসড়ায় ফেরে ([[Campaigns::applySigned()]])।
 * ⓘ সইটা যিনি দিলেন তিনিই "অনুমোদন করেছেন" — ঘটনা ছোড়া হয় সই পাকা হওয়ার পরে, একই অনুরোধে।
 */
final class ApproveTheSignedCampaign
{
    public function __construct(private readonly Campaigns $campaigns) {}

    public function handle(ApprovalDecided $event): void
    {
        $p = $event->payload;

        if (($p['module'] ?? null) !== Campaigns::MODULE
            || ($p['action'] ?? null) !== Campaigns::ACTION
            || ($p['approvable_type'] ?? null) !== Campaign::class
            || ! in_array($p['status'] ?? null, [Approval::APPROVED, Approval::REJECTED], true)) {
            return;
        }

        CompanyContext::forCompany($event->companyId, function () use ($p): void {
            $approval = Approval::query()->find((int) ($p['approval_id'] ?? 0));

            if ($approval !== null) {
                $this->campaigns->applySigned($approval, Actor::userId());
            }
        });
    }
}
