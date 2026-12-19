<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\CustomerSalesFilters;
use App\Core\Services\DataScope;
use App\Core\Support\CompanyContext;
use App\Core\Support\ViewedBranch;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\CustomerHealthRow;
use App\Modules\Crm\Models\Ticket;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Lead;
use App\Modules\Sales\Models\Opportunity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩৫ — মালিকের সকালের এক পাতা (NEXUS §২.৯): কাল কত লিড, ডিল, টিকিট আর ফেরত এল, আর কী সমস্যা হলো।
 *
 * ⓘ অ্যাপের ভেতরেই, বাংলায় — ⛔ নিজে থেকে কোনো বার্তা (SMS, মেইল, নোটিশ) যায় না; পাতা খুললে তবেই।
 * ⓘ "সমস্যা" সাদা নিয়মে, প্রতিটার কারণ লেখা, শূন্য হলে সারিই নেই: সময় পেরোনো টিকিট, দেরি হওয়া কাজ, থেমে থাকা ডিল,
 *   কাল ঝুঁকিতে নামা গ্রাহক, মালিকহীন নতুন লিড। বাইরের AI নেই।
 * ⛔ শাখার দেয়াল প্রতিটা প্রশ্নে ([[ViewedBranch::narrow()]]); ডিলের শাখা নেই, তাই গ্রাহকের শাখা ধরে (আজকের কাজের মতো)।
 *   ফেরত Core contract দিয়ে ([[CustomerSalesFilters::billsBetween()]]) — Sales বন্ধ হলে "বিক্রয় বন্ধ", মিথ্যা শূন্য নয়।
 */
final class MorningPage
{
    public function __construct(
        private readonly CustomerSalesFilters $sales,
        private readonly DealAlerts $alerts,
        private readonly DataScope $scope,
    ) {}

    /**
     * @return array{day: string, leads: array<string, int>, deals: array<string, int|string>, tickets: array<string, int>,
     *   sales: array{count: int, net: string, returned: string}|null, problems: list<array{code: string, n: int}>}
     */
    public function for(User $viewer, CarbonImmutable $day): array
    {
        $from = $day->startOfDay();
        $to = $day->endOfDay();
        $now = CarbonImmutable::now();
        $company = (int) CompanyContext::id();

        $leads = ViewedBranch::narrow(Lead::query()->where('sal_leads.company_id', $company), 'sal_leads.branch_id', $viewer);
        $tickets = ViewedBranch::narrow(Ticket::query()->where('crm_tickets.company_id', $company), 'crm_tickets.branch_id', $viewer);
        $deals = $this->deals($viewer, $company);

        $closed = (clone $deals)->whereBetween('sal_opportunities.closed_at', [$from, $to])
            ->join('sal_opportunity_stages as st', 'st.id', '=', 'sal_opportunities.stage_id');
        $won = (clone $closed)->where('st.is_won', true);

        $bills = $this->sales->billsBetween($day->toDateString(), $day->toDateString());

        $problems = [
            ['code' => 'tickets_late', 'n' => (clone $tickets)->whereIn('crm_tickets.status', ['open', 'in_progress'])
                ->whereNotNull('crm_tickets.resolve_due')->where('crm_tickets.resolve_due', '<', $now)->count()],
            ['code' => 'tasks_late', 'n' => ViewedBranch::narrow(Activity::query()->where('crm_activities.company_id', $company), 'crm_activities.branch_id', $viewer)
                ->where('crm_activities.status', 'open')->where('crm_activities.due_at', '<', $now->startOfDay())->count()],
            ['code' => 'deals_stuck', 'n' => $this->alerts->stuck(clone $deals, $now)->count()],
            ['code' => 'customers_at_risk', 'n' => ViewedBranch::narrow(CustomerHealthRow::query()->where('company_id', $company), 'branch_id', $viewer)
                ->where('band', 'at_risk')->whereBetween('band_changed_at', [$from, $to])->count()],
            ['code' => 'leads_unowned', 'n' => (clone $leads)->whereBetween('sal_leads.created_at', [$from, $to])->whereNull('sal_leads.owner_user_id')->count()],
        ];

        return [
            'day' => $day->toDateString(),
            'leads' => [
                'new' => (clone $leads)->whereBetween('sal_leads.created_at', [$from, $to])->count(),
            ],
            'deals' => [
                'new' => (clone $deals)->whereBetween('sal_opportunities.created_at', [$from, $to])->count(),
                'won' => (clone $won)->count(),
                'won_value' => bcadd((string) ((clone $won)->sum('sal_opportunities.estimated_value') ?: '0'), '0', 4),
                'lost' => (clone $closed)->where('st.is_lost', true)->count(),
            ],
            'tickets' => [
                'new' => (clone $tickets)->whereBetween('crm_tickets.created_at', [$from, $to])->count(),
                'resolved' => (clone $tickets)->whereBetween('crm_tickets.resolved_at', [$from, $to])->count(),
                'escalated' => (clone $tickets)->whereBetween('crm_tickets.escalated_at', [$from, $to])->count(),
            ],
            'sales' => $bills === null ? null : ['count' => $bills['count'], 'net' => $bills['net'], 'returned' => $bills['returned'] ?? '0'],
            'problems' => array_values(array_filter($problems, fn (array $p): bool => $p['n'] > 0)),
        ];
    }

    /** ডিলের শাখা নেই — দেখার শাখা বাছা থাকলে গ্রাহকের শাখা ধরে (আজকের কাজের [[TodayList]]-এর একই নিয়ম) */
    private function deals(User $viewer, int $company): Builder
    {
        $query = Opportunity::query()->visibleTo($viewer)->where('sal_opportunities.company_id', $company)->select('sal_opportunities.*');
        if ($this->scope->viewBranchIds($viewer) === null) {
            return $query;
        }

        return $query->whereIn('sal_opportunities.customer_id',
            ViewedBranch::narrow(Customer::query()->withoutGlobalScopes()->select('customers.id'), 'customers.branch_id', $viewer));
    }
}
