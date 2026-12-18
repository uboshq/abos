<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\PipelineBulk;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Opportunity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ লিড আর সুযোগ একসাথে বদলানো — বিক্রয়ের নিজের নিয়মে ([[PipelineBulk]], CRM চতুর্থ ফাঁক ২৪)।
 *
 * ⓘ লিড: মালিক (কেবল `sales.lead.manage`), অবস্থা (হারানোয় কারণ লাগে, "গ্রাহক হয়েছে" বসানো যায় না), উৎস — একটা একটা,
 *   [[LeadService::update()]] দিয়েই, তাই বণ্টন, শাখা আর অবস্থার নিয়ম একই। কোম্পানির রেকর্ড-নিয়ম খাটে না — এটা হাতবদলের যন্ত্র,
 *   এলাকা বা হাতবদলের মতো (CO, ২১ ডিসেম্বর ২০২৬)।
 * ⓘ সুযোগ: কেবল বিক্রয়কর্মী বদল — ধাপ বদলে ধাপের দরজা আর ঘর লাগে, তা একটা একটা। লেখার অধিকার সারি ধরে ([[OpportunityService::mayEdit()]])।
 * ⛔ প্রতিটা সারি নিজের লেনদেনে, তালা দিয়ে আবার পড়ে; একটা না পারলে বাকিগুলো থামে না — না-পারাগুলো কারণসহ ফেরত।
 */
final class SalesPipelineBulk implements PipelineBulk
{
    public function __construct(
        private readonly LeadService $leads,
        private readonly OpportunityService $deals,
    ) {}

    public function choices(): array
    {
        return [
            'statuses' => collect(Lead::SETTABLE)->mapWithKeys(fn ($s) => [$s => __('sales::crm.lead_status.'.$s)])->all(),
            'sources' => collect(Lead::SOURCES)->mapWithKeys(fn ($s) => [$s => __('sales::crm.source.'.$s)])->all(),
            'stages' => \App\Modules\MasterData\Models\OpportunityStage::query()->active()->where('is_won', false)->where('is_lost', false)
                ->orderBy('sort_order')->orderBy('id')->get(['id', 'name_en', 'name_bn'])
                ->mapWithKeys(fn ($s) => [(int) $s->id => (string) ($s->name_bn ?: $s->name_en)])->all(),
        ];
    }

    public function findLeads(User $user, array $filter): array
    {
        return $this->leads->visibleTo($user)
            ->when(filled($filter['owner_id'] ?? null), fn ($q) => $q->where('sal_leads.owner_user_id', (int) $filter['owner_id']))
            ->when(filled($filter['status'] ?? null), fn ($q) => $q->where('sal_leads.status', (string) $filter['status']))
            ->when(filled($filter['source'] ?? null), fn ($q) => $q->where('sal_leads.source', (string) $filter['source']))
            ->when(filled($filter['q'] ?? null), fn ($q) => $q->where(fn ($w) => $w->where('sal_leads.name', 'like', '%'.$filter['q'].'%')
                ->orWhere('sal_leads.document_no', 'like', '%'.$filter['q'].'%')))
            ->with('owner:id,name')->orderByDesc('sal_leads.id')->limit(self::MOST)
            ->get(['sal_leads.id', 'sal_leads.document_no', 'sal_leads.name', 'sal_leads.owner_user_id', 'sal_leads.status', 'sal_leads.source'])
            ->map(fn (Lead $l) => ['id' => (int) $l->id, 'document_no' => (string) $l->document_no, 'name' => (string) $l->name,
                'owner' => $l->owner?->name, 'status' => (string) $l->status, 'source' => $l->source])
            ->values()->all();
    }

    public function findDeals(User $user, array $filter): array
    {
        return $this->deals->visibleTo($user)
            ->whereHas('stage', fn ($q) => $q->where('is_won', false)->where('is_lost', false))
            ->when(filled($filter['owner_id'] ?? null), fn ($q) => $q->where('sal_opportunities.salesperson_user_id', (int) $filter['owner_id']))
            ->when(filled($filter['stage_id'] ?? null), fn ($q) => $q->where('sal_opportunities.stage_id', (int) $filter['stage_id']))
            ->when(filled($filter['q'] ?? null), fn ($q) => $q->where(fn ($w) => $w->where('sal_opportunities.title', 'like', '%'.$filter['q'].'%')
                ->orWhere('sal_opportunities.document_no', 'like', '%'.$filter['q'].'%')))
            ->with(['salesperson:id,name', 'stage'])->orderByDesc('sal_opportunities.id')->limit(self::MOST)
            ->get(['sal_opportunities.id', 'sal_opportunities.document_no', 'sal_opportunities.title', 'sal_opportunities.salesperson_user_id',
                'sal_opportunities.stage_id', 'sal_opportunities.estimated_value'])
            ->map(fn (Opportunity $o) => ['id' => (int) $o->id, 'document_no' => (string) $o->document_no, 'name' => (string) $o->title,
                'owner' => $o->salesperson?->name, 'stage' => $o->stage?->name_bn ?: $o->stage?->name_en,
                'value' => (string) ($o->getRawOriginal('estimated_value') ?? '0')])
            ->values()->all();
    }

    public function changeLeads(User $user, array $ids, array $change): array
    {
        if (filled($change['owner_user_id'] ?? null) && ! $user->can('sales.lead.manage')) {
            throw ValidationException::withMessages(['owner_user_id' => __('sales::crm.bulk_owner_needs_manage')]);
        }
        $done = 0;
        $skipped = [];
        foreach (array_slice(array_values(array_unique(array_map('intval', $ids))), 0, self::MOST) as $id) {
            try {
                DB::transaction(function () use ($user, $id, $change, &$done): void {
                    $lead = $this->leads->visibleTo($user)->whereKey($id)->lockForUpdate()->firstOrFail();
                    $data = ['status' => $change['status'] ?? $lead->status];
                    if (filled($change['owner_user_id'] ?? null)) {
                        $data['owner_user_id'] = (int) $change['owner_user_id'];
                    }
                    if (($data['status'] === Lead::LOST)) {
                        $data['lost_reason'] = $change['lost_reason'] ?? $lead->lost_reason;
                    }
                    if (filled($change['source'] ?? null)) {
                        $data['source'] = (string) $change['source'];
                    }
                    $this->leads->update($lead, $data, $user);
                    $done++;
                });
            } catch (ValidationException $e) {
                $skipped[$this->leadNo($id)] = (string) collect($e->errors())->flatten()->first();
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
                $skipped[$this->leadNo($id)] = __('sales::crm.bulk_not_seen');
            }
        }

        return ['done' => $done, 'skipped' => $skipped];
    }

    public function changeDeals(User $user, array $ids, array $change): array
    {
        /* ⛔ রিভিউ (abos-64): একার ফর্মের মতোই — বিক্রয়কর্মী বদলাতে sales.opportunity.manage ([[OpportunityService::salespersonFor()]]) */
        if (! $user->can('sales.opportunity.manage')) {
            throw ValidationException::withMessages(['owner_user_id' => __('sales::crm.bulk_deal_owner_needs_manage')]);
        }
        $to = (int) $change['salesperson_user_id'];
        $member = User::query()->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))->whereKey($to)->where('is_active', true)->exists();
        if (! $member) {
            throw ValidationException::withMessages(['salesperson_user_id' => __('sales::crm.owner_not_member')]);
        }
        $done = 0;
        $skipped = [];
        foreach (array_slice(array_values(array_unique(array_map('intval', $ids))), 0, self::MOST) as $id) {
            DB::transaction(function () use ($user, $id, $to, &$done, &$skipped): void {
                $deal = $this->deals->visibleTo($user)->whereKey($id)->lockForUpdate()->first();
                if ($deal === null) {
                    $skipped['#'.$id] = __('sales::crm.bulk_not_seen');

                    return;
                }
                if (! $this->deals->mayEdit($deal, $user)) {
                    $skipped[(string) $deal->document_no] = __('sales::crm.bulk_may_not_edit');

                    return;
                }
                if ($deal->sales_quotation_id !== null) {
                    $skipped[(string) $deal->document_no] = __('sales::crm.locked_by_quotation');

                    return;
                }
                /* ⛔ রিভিউ: হাতে পাঠানো id-তে জেতা/হারানো সুযোগ — কমিশন আর লক্ষ্যের হিসাব নড়ত; তালার পরে আবার দেখা */
                $stage = $deal->stage()->withTrashed()->first();
                if ($stage === null || $stage->is_won || $stage->is_lost) {
                    $skipped[(string) $deal->document_no] = __('sales::crm.bulk_deal_closed');

                    return;
                }
                $deal->update(['salesperson_user_id' => $to]);
                $done++;
            });
        }

        return ['done' => $done, 'skipped' => $skipped];
    }

    private function leadNo(int $id): string
    {
        $no = Lead::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereKey($id)->value('document_no');

        return $no !== null ? (string) $no : '#'.$id;
    }
}
