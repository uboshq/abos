<?php

declare(strict_types=1);

namespace App\Modules\Crm\Listeners;

use App\Core\Events\ApprovalDecided;
use App\Core\Support\Actor;
use App\Core\Support\CompanyContext;
use App\Models\Approval;
use App\Modules\Crm\Models\SocialPost;
use App\Modules\Crm\Services\SocialPosts;

/**
 * ⭐ পেজের পোস্টের শেষ সই — অনুমোদিত (ঘড়ি সময়মতো পোস্ট করে); "না" — খসড়ায় ফেরে ([[SocialPosts::applySigned()]])।
 */
final class PostTheSignedSocialPost
{
    public function __construct(private readonly SocialPosts $posts) {}

    public function handle(ApprovalDecided $event): void
    {
        $p = $event->payload;

        if (($p['module'] ?? null) !== SocialPosts::MODULE
            || ($p['action'] ?? null) !== SocialPosts::ACTION
            || ($p['approvable_type'] ?? null) !== SocialPost::class
            || ! in_array($p['status'] ?? null, [Approval::APPROVED, Approval::REJECTED], true)) {
            return;
        }

        CompanyContext::forCompany($event->companyId, function () use ($p): void {
            $approval = Approval::query()->find((int) ($p['approval_id'] ?? 0));

            if ($approval !== null) {
                $this->posts->applySigned($approval, Actor::userId());
            }
        });
    }
}
