<?php

declare(strict_types=1);

namespace App\Modules\Crm\Listeners;

use App\Modules\Crm\Services\Workflows;
use App\Modules\Sales\Events\LeadWritten;
use App\Modules\Sales\Models\Lead;

/**
 * ⭐ নতুন লিড → নিয়মে চলা কাজ ([[Workflows]])। স্কোর আর বণ্টনের ([[ScoreAndPlaceTheLead]]) পরে চলে — module.php-এ পরে লেখা।
 */
final class RunLeadWorkflows
{
    public function __construct(private Workflows $workflows) {}

    public function handle(LeadWritten $event): void
    {
        if (! ($event->payload['created'] ?? false)) {
            return;
        }
        $lead = Lead::query()->withoutGlobalScopes()->find($event->payload['lead_id'] ?? null);
        if ($lead !== null) {
            $this->workflows->fire('lead.created', $lead);
        }
    }
}
