<?php

declare(strict_types=1);

namespace App\Modules\Crm\Listeners;

use App\Modules\Crm\Services\LeadAssignment;
use App\Modules\Crm\Services\LeadScoring;
use App\Modules\Sales\Events\LeadWritten;
use App\Modules\Sales\Models\Lead;

/**
 * ⭐ লিড লেখা হলে: স্কোর আবার গোনা; নতুন লিডে কারো নাম না থাকলে বণ্টনের নিয়মে মালিক বাছা (CRM ধাপ C2)।
 */
final class ScoreAndPlaceTheLead
{
    public function __construct(private LeadScoring $scoring, private LeadAssignment $assignment) {}

    public function handle(LeadWritten $event): void
    {
        $lead = Lead::query()->find($event->payload['lead_id'] ?? null);
        if ($lead === null) {
            return;
        }
        if (($event->payload['created'] ?? false) && ! ($event->payload['owner_named'] ?? true)) {
            $this->assignment->place($lead);
        }
        $this->scoring->rescore($lead);
    }
}
