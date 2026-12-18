<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\DeskMember;
use App\Modules\Crm\Models\DeskSetting;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Crm\Models\TicketEscalation;
use Carbon\CarbonImmutable;

/**
 * দেরির টিকিট উপরে জানানো (CRM ধাপ C3; NEXUS CrmSlaWatch-এর সিঁড়ি)।
 *
 * ⭐ তিন ধাপ, প্রতি টিকিটে প্রতিটা একবারই, প্রতিটা এক সারি:
 *  - warning — প্রথম উত্তরের সময়ের warn_percent ভাগ পেরিয়েছে, উত্তর নেই: যিনি ধরেছেন তাঁকে সতর্ক।
 *  - first_answer_late — প্রথম উত্তরের সময় পেরিয়েছে, উত্তর নেই: তাঁর দলনেতা, না থাকলে তত্ত্বাবধায়ক।
 *  - resolution_late — সমাধানের সময় পেরিয়েছে, এখনো খোলা: তত্ত্বাবধায়ক আর দলনেতা।
 * ⓘ সময় অনেক আগে পেরোলেও ধাপটা একবারই নেওয়া হয়। জানানোর কেউ না থাকলেও সারি থাকে (told_user_ids খালি),
 * যাতে সারিতে দেখা যায় টিকিটটা উপরে গিয়েছিল। warn_percent ০ = সতর্ক কখনো না।
 * ⓘ জানানো (বার্তা/নোটিশ) জুড়বে ইনবক্সের ধাপে (C4); এখানে সারিটাই খাতা।
 */
final class SlaWatch
{
    /** @return int কয়টা নতুন ধাপ নেওয়া হল */
    public function watch(int $companyId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $settings = DeskSetting::query()->where('company_id', $companyId)->first();
        $warnPercent = $settings !== null ? (int) $settings->warn_percent : 75;
        $supervisor = $settings?->supervisor_user_id !== null ? (int) $settings->supervisor_user_id : null;
        $taken = 0;

        $open = Ticket::acrossDealers()->where('company_id', $companyId)
            ->whereIn('status', ['open', 'in_progress'])->orderBy('id')->limit(1000)->get();

        foreach ($open as $ticket) {
            $done = TicketEscalation::query()->where('ticket_id', $ticket->id)->pluck('level')->all();
            $holder = $ticket->assignee_user_id !== null ? (int) $ticket->assignee_user_id : null;
            $lead = $holder !== null
                ? DeskMember::query()->where('company_id', $companyId)->where('user_id', $holder)->value('lead_user_id')
                : null;
            $lead = $lead !== null ? (int) $lead : null;
            $created = CarbonImmutable::parse($ticket->created_at);
            $firstDue = CarbonImmutable::parse($ticket->first_response_due);
            $resolveDue = CarbonImmutable::parse($ticket->resolve_due);
            $unanswered = $ticket->first_responded_at === null;

            $steps = [];
            if ($unanswered && $warnPercent > 0) {
                $window = max(60, $firstDue->getTimestamp() - $created->getTimestamp());
                $warnAt = $created->addSeconds(intdiv($window * $warnPercent, 100));
                $steps[] = ['warning', $warnAt, [$holder]];
            }
            if ($unanswered) {
                $steps[] = ['first_answer_late', $firstDue, [$lead ?? $supervisor]];
            }
            if ($ticket->resolved_at === null) {
                $steps[] = ['resolution_late', $resolveDue, [$supervisor, $lead]];
            }

            foreach ($steps as [$level, $dueAt, $told]) {
                if (in_array($level, $done, true) || ! $now->greaterThanOrEqualTo($dueAt)) {
                    continue;
                }
                TicketEscalation::query()->create([
                    'company_id' => $companyId,
                    'ticket_id' => $ticket->id,
                    'level' => $level,
                    'holder_user_id' => $holder,
                    'told_user_ids' => array_values(array_unique(array_filter($told, fn ($id) => $id !== null))),
                    'due_at' => $dueAt,
                    'at' => $now,
                ]);
                $taken++;
            }
        }

        return $taken;
    }
}
