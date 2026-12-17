<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Jobs;

use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Models\Flow;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Services\Flows;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** ⭐ D6 Flow — একটা ঘটনায় একটা flow, কোম্পানির ভেতরে ([[Flows::run()]]); একবারই, তাই আবার চেষ্টা নয় */
class RunFlow implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $companyId,
        public readonly int $flowId,
        public readonly int $orderId,
        public readonly string $event,
    ) {}

    public function handle(Flows $flows): void
    {
        CompanyContext::forCompany($this->companyId, function () use ($flows): void {
            $flow = Flow::query()->where('is_active', true)->find($this->flowId);
            $order = OnlineOrder::query()->find($this->orderId);

            if ($flow !== null && $order !== null) {
                $flows->run($flow, $order, $this->event);
            }
        });
    }
}
