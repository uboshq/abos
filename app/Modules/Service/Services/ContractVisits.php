<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Modules\Service\Models\Contract;
use App\Modules\Service\Models\ContractVisit;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * ⭐ সার্ভিসের ফাঁক ৮৫ (১৯ ডিসেম্বর ২০২৬) — চুক্তির নিয়মিত রক্ষণাবেক্ষণ নিজে খোলা (Zoho FSM / SAP FSM-এর preventive maintenance)।
 *
 * S6 চালুর দিনেই সূচি বানায় (মেয়াদ জুড়ে `visits_per_year` ভাগে, [[ContractService::activate()]]) আর হাতে "হলো/বাদ" রাখে।
 * এখানে যা নতুন, দিনে একবার, প্রতিটা কোম্পানিতে ([[ServiceContractVisits]]):
 * - ভিজিটের দিন `service.pm.lead_days` দিনের মধ্যে এলে চুক্তির শাখায় একটা কাজ খোলে, ভিজিটে বাঁধে, কাজে চুক্তি বাঁধে।
 *   ⛔ একই ভিজিটে দুটো কাজ নয়: সারি আটকে আবার দেখা, আর বাঁধা কাজ থাকলে কিছুই নয়।
 * - চুক্তি চালু না থাকলে (বাতিল) বা মেয়াদ পেরোলে বাকি ভিজিট "বাদ", কারণসহ; নতুন কাজ নয়।
 * - বাঁধা কাজ গ্রাহককে দেওয়া হলে ভিজিট "হলো", দেওয়ার দিনে।
 * ⓘ সুইচ `service.pm.auto_job` (চালু); বন্ধ থাকলে আগের মতো শুধু সূচি আর হাতের বোতাম।
 */
final class ContractVisits
{
    public function __construct(private readonly SettingsService $settings, private readonly JobCardService $jobs) {}

    /** @return array{opened: int, skipped: int, done: int, failed: int} চলতি কোম্পানিতে */
    public function run(?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();
        $out = ['opened' => 0, 'skipped' => 0, 'done' => 0, 'failed' => 0];

        if (! (bool) $this->settings->get('service.enabled', false)) {
            return $out;
        }

        $out['done'] = $this->closeDelivered();
        $out['skipped'] = $this->skipEnded($today);

        if (! (bool) $this->settings->get('service.pm.auto_job', true)) {
            return $out;
        }

        $lead = max(0, min(60, (int) $this->settings->get('service.pm.lead_days', 3)));
        $ids = ContractVisit::query()->where('state', ContractVisit::DUE)->whereNull('job_card_id')
            ->whereDate('due_on', '<=', $today->copy()->addDays($lead))
            ->whereHas('contract', fn ($q) => $q->withoutGlobalScope('user-branch')->where('status', Contract::ACTIVE)->whereDate('ends_on', '>=', $today))
            ->orderBy('due_on')->orderBy('id')->limit(500)->pluck('id');

        foreach ($ids as $id) {
            try {
                if ($this->open((int) $id, $today)) {
                    $out['opened']++;
                }
            } catch (Throwable $e) {
                // ⓘ একটা চুক্তির ভুল (যেমন যন্ত্রের ঘর) বাকিগুলো আটকায় না; কাল আবার চেষ্টা
                report($e);
                $out['failed']++;
            }
        }

        return $out;
    }

    /** একটা ভিজিটের কাজ — সারি আটকে; আগেই বাঁধা বা চুক্তি থেমে থাকলে কিছুই নয় */
    public function open(int $visitId, Carbon $today): bool
    {
        return DB::transaction(function () use ($visitId, $today): bool {
            /** @var ContractVisit|null $visit */
            $visit = ContractVisit::query()->lockForUpdate()->find($visitId);
            if ($visit === null || $visit->state !== ContractVisit::DUE || $visit->job_card_id !== null) {
                return false;
            }
            $contract = Contract::query()->withoutGlobalScope('user-branch')->with(['customer', 'items'])->find($visit->contract_id);
            if ($contract === null || $contract->status !== Contract::ACTIVE || $contract->ends_on->lt($today)) {
                return false;
            }
            // ⛔ আগের চেষ্টায় কাজ খুলে বাঁধার আগে কিছু ফিরলেও একই ভিজিটে দ্বিতীয় কাজ নয়
            $already = JobCard::query()->where('source', JobCard::FROM_CONTRACT_VISIT)->where('source_ref', (string) $visit->id)->value('id');

            $jobId = $already ?? CompanyContext::inBranch($contract->branch_id === null ? null : (int) $contract->branch_id, function () use ($contract, $visit): int {
                $item = $contract->items->first();
                $type = in_array($item?->device_type, JobCard::DEVICE_TYPES, true) ? (string) $item->device_type : 'other';
                $devices = $contract->items->map(fn ($i) => trim(implode(' ', array_filter([$i->brand, $i->model, $i->code ? '('.$i->code.')' : null, $i->location]))))->filter()->implode('; ');

                return (int) $this->jobs->receive([
                    'customer_name' => (string) ($contract->customer?->name() ?? $contract->title),
                    'customer_phone' => (string) ($contract->customer?->phone ?? ''),
                    'device_type' => $type,
                    'brand' => $item?->brand,
                    'model' => $item?->model,
                    'serial_no' => $item?->code,
                    'promised_on' => $visit->due_on->toDateString(),
                    'problem' => __('service::field.pm_problem', ['no' => $contract->document_no, 'date' => $visit->due_on->format('d/m/Y'), 'devices' => $devices !== '' ? $devices : '—']),
                    'source' => JobCard::FROM_CONTRACT_VISIT,
                    'source_ref' => (string) $visit->id,
                ])->id;
            });

            JobCard::query()->whereKey($jobId)->whereNull('contract_id')->update(['contract_id' => $contract->id]);
            $visit->forceFill(['job_card_id' => $jobId])->save();

            return $already === null;
        });
    }

    /** বাঁধা কাজ দেওয়া হয়ে গেলে ভিজিট "হলো" */
    private function closeDelivered(): int
    {
        $done = 0;
        ContractVisit::query()->with('job')->where('state', ContractVisit::DUE)->whereNotNull('job_card_id')
            ->whereHas('job', fn ($q) => $q->where('status', JobCard::DELIVERED))
            ->orderBy('id')->chunkById(200, function ($visits) use (&$done): void {
                foreach ($visits as $visit) {
                    $on = $visit->job?->delivered_at ?? Carbon::today();
                    $visit->forceFill(['state' => ContractVisit::DONE, 'done_on' => Carbon::parse($on)->toDateString(), 'note' => $visit->note ?? __('service::field.pm_done_note', ['no' => $visit->job?->document_no])])->save();
                    $done++;
                }
            });

        return $done;
    }

    /** চুক্তি বাতিল বা মেয়াদ শেষ — বাকি ভিজিট বাদ (বাতিলে S6 আগেই করে; এখানে মেয়াদ আর পুরনো সারি) */
    private function skipEnded(Carbon $today): int
    {
        $ended = fn ($q) => $q->withoutGlobalScope('user-branch')
            ->where(fn ($w) => $w->where('status', '!=', Contract::ACTIVE)->orWhereDate('ends_on', '<', $today));

        $skipped = 0;
        ContractVisit::query()->with(['contract' => fn ($q) => $q->withoutGlobalScope('user-branch')])
            ->where('state', ContractVisit::DUE)->whereNull('job_card_id')->whereHas('contract', $ended)
            ->orderBy('id')->chunkById(200, function ($visits) use (&$skipped): void {
                foreach ($visits as $visit) {
                    $why = $visit->contract?->status === Contract::ACTIVE ? 'pm_skip_expired' : 'pm_skip_cancelled';
                    $visit->forceFill(['state' => ContractVisit::SKIPPED, 'note' => __('service::field.'.$why), 'done_on' => Carbon::today()->toDateString()])->save();
                    $skipped++;
                }
            });

        return $skipped;
    }
}
