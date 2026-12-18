<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Jobs;

use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\SocialChannel;
use App\Modules\Commerce\Services\SocialEvents;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * ⭐ D6গ — একটা অর্ডারের খবর একটা সংযোগে (Meta বা TikTok) — কোম্পানির ভেতরে ([[SocialEvents::send()]])।
 * ⓘ তিনবার চেষ্টা; ওদের দিকে একই event_id দুবার এলে একটাই গোনে।
 */
class SendSocialEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(
        public readonly int $companyId,
        public readonly int $channelId,
        public readonly int $orderId,
    ) {}

    public function handle(SocialEvents $events): void
    {
        CompanyContext::forCompany($this->companyId, function () use ($events): void {
            $channel = SocialChannel::query()->find($this->channelId);
            $order = OnlineOrder::query()->find($this->orderId);

            if ($channel !== null && $order !== null) {
                $events->send($channel, $order);
            }
        });
    }
}
