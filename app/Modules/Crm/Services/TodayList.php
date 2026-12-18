<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Support\ViewedBranch;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\CustomerHealthRow;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\Opportunity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Route;

/**
 * ⭐ CRM পঞ্চম ফাঁক ৩১ — আজকের কাজ: একজন কর্মীর এক তালিকা (Salesforce "Today", HubSpot task queue, Zoho "My Day")।
 *
 * - দেরি হওয়া আর আজকের খোলা কাজ (সাক্ষাৎ, ফোন, ভিজিট, করণীয়) — [[Activities]]-এর একই খাতা, দেরি বেশি যেটার সেটা আগে।
 * - থেমে থাকা ডিল — [[DealAlerts::stuck()]]-এর একই নিয়ম (ধাপের সীমা পেরোনো, পরের কাজ নেই), কেবল এই কর্মীর ডিল।
 * - চুপ হয়ে যাওয়া গ্রাহক — [[CustomerHealth]]-এর ঝুঁকির দল (at_risk), কেবল এই কর্মীর গ্রাহক (গত ৩৬৫ দিনে তাঁর কাজ বা ডিল যাঁর সাথে),
 *   আর যাঁর জন্য তাঁর হাতে কোনো খোলা কাজ নেই।
 * ⛔ AI নয় — প্রতিটা সারির পাশে লেখা কেন সে তালিকায় (কোড আর সংখ্যা, পর্দায় বাংলায়)।
 * ⛔ দেখার দেয়াল দর্শকের: কাজ, ডিল আর গ্রাহক সবই দর্শকের নিজের পাহারা মেনে (শাখা, ডিলার, সুযোগের দেখার নিয়ম)। ম্যানেজার
 *   দলের কারো দিন দেখলেও কেবল যা তিনি নিজে দেখতে পান।
 * ⛔ হেডারে বাছা শাখাও মানে ([[ViewedBranch::narrow()]]) — কাজ, ডিল, গ্রাহক আর স্বাস্থ্যের সারি সবই দেখার শাখায় (abos-64-এর পর্যালোচনা,
 *   ১৮ ডিসেম্বর ২০২৬: নইলে সব শাখার নাগালের ম্যানেজার অন্য শাখার কাজ আর গ্রাহকের নাম দেখতেন)।
 * ⓘ কোনো কপি রাখা হয় না, কিছু লেখা হয় না — প্রতিবার খাতা থেকেই পড়া।
 */
final class TodayList
{
    /** প্রতিটা উৎস থেকে সর্বোচ্চ কয়টা সারি — তালিকা এক পাতায় ভারী না হয় */
    public const MOST_EACH = 200;

    /** "আমার গ্রাহক" কত দিনের কাজ বা ডিল ধরে */
    public const MY_CUSTOMER_DAYS = 365;

    /** ঝুঁকির দলে নতুন ঢোকা ধরা হয় এত দিনের ভেতরে */
    public const NEWLY_DAYS = 7;

    public function __construct(private readonly DealAlerts $deals) {}

    /**
     * @return array{rows: list<array{kind: string, title: string, sub: string, url: ?string, why: list<array{code: string, n?: int|string}>, rank: int}>,
     *               counts: array{late: int, today: int, deals: int, customers: int}}
     */
    public function for(User $viewer, int $who, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $rows = [];
        $counts = ['late' => 0, 'today' => 0, 'deals' => 0, 'customers' => 0];

        /* ── কাজ ─────────────────────────────────────────────────────────── */
        $tasks = ViewedBranch::narrow(Activity::query(), 'crm_activities.branch_id', $viewer)->where('owner_user_id', $who)->where('status', 'open')
            ->where('due_at', '<=', $now->endOfDay())->orderBy('due_at')->orderBy('id')->limit(self::MOST_EACH)->get();
        foreach ($tasks as $task) {
            $due = CarbonImmutable::parse($task->due_at);
            $late = $due->lessThan($now->startOfDay()) ? (int) $due->startOfDay()->diffInDays($now->startOfDay()) : 0;
            $counts[$late > 0 ? 'late' : 'today']++;
            $rows[] = [
                'kind' => 'task',
                'title' => (string) $task->subject,
                'sub' => __('crm::activity.kind.'.$task->kind).' · '.$due->format('d M, H:i'),
                'url' => route('crm.activity.index', ['who' => $who]),
                'why' => [$late > 0 ? ['code' => 'late', 'n' => $late] : ['code' => 'today', 'n' => $due->format('H:i')]],
                'rank' => $late > 0 ? 1000 + $late : 500,
            ];
        }

        /* ── থেমে থাকা ডিল ───────────────────────────────────────────────── */
        $stuck = $this->deals->stuck($this->deals($viewer)->where('salesperson_user_id', $who), $now)
            ->take(self::MOST_EACH);
        foreach ($stuck as $row) {
            $deal = $row['deal'];
            $why = [];
            if ($row['stale']) {
                $why[] = ['code' => 'stale', 'n' => $row['days']];
            }
            if ($row['no_next_step']) {
                $why[] = ['code' => 'no_next_step'];
            }
            $counts['deals']++;
            $rows[] = [
                'kind' => 'deal',
                'title' => trim($deal->document_no.' · '.$deal->title, ' ·'),
                'sub' => $deal->stage ? (string) ($deal->stage->name_bn ?: $deal->stage->name_en) : '',
                'url' => Route::has('sales.opportunity.show') ? route('sales.opportunity.show', $deal->id) : null,
                'why' => $why,
                'rank' => 300 + min(199, (int) $row['days']),
            ];
        }

        /* ── চুপ হয়ে যাওয়া গ্রাহক ──────────────────────────────────────── */
        $since = $now->subDays(self::MY_CUSTOMER_DAYS);
        $mine = ViewedBranch::narrow(Activity::query(), 'crm_activities.branch_id', $viewer)->where('owner_user_id', $who)->where('created_at', '>=', $since)->whereNotNull('customer_id')
            ->distinct()->pluck('customer_id')
            ->merge($this->deals($viewer)->where('salesperson_user_id', $who)->where('created_at', '>=', $since)
                ->whereNotNull('customer_id')->distinct()->pluck('customer_id'))
            ->map(fn ($id) => (int) $id)->unique()->values();
        if ($mine->isNotEmpty()) {
            $busy = Activity::query()->where('owner_user_id', $who)->where('status', 'open')->whereIn('customer_id', $mine)
                ->distinct()->pluck('customer_id')->map(fn ($id) => (int) $id)->flip();
            /* ⓘ দর্শকের দেয়াল — Customer-এর নিজের পাহারা (শাখা, ডিলার) দিয়ে ছেঁকে তবেই স্বাস্থ্যের সারি */
            $seen = ViewedBranch::narrow(Customer::query(), 'customers.branch_id', $viewer)->whereIn('id', $mine->reject(fn (int $id) => $busy->has($id))->all())
                ->get()->keyBy('id');
            $health = CustomerHealthRow::query()->whereIn('customer_id', $seen->keys()->all())->where('band', 'at_risk')
                ->orderBy('score')->orderBy('customer_id')->limit(self::MOST_EACH)->get();
            foreach ($health as $h) {
                $customer = $seen[(int) $h->customer_id] ?? null;
                if ($customer === null) {
                    continue;
                }
                $newly = $h->band_changed_at !== null && $h->band_changed_at->greaterThanOrEqualTo($now->subDays(self::NEWLY_DAYS));
                $why = [['code' => $newly ? 'newly_at_risk' : 'at_risk', 'n' => (int) $h->score]];
                $top = collect((array) $h->reasons)->sortBy('points')->first();
                if (is_array($top) && isset($top['code'])) {
                    $why[] = ['code' => 'health:'.$top['code']];
                }
                $counts['customers']++;
                $rows[] = [
                    'kind' => 'customer',
                    'title' => $customer->nameWithPoint(),
                    'sub' => (string) ($customer->code ?? ''),
                    'url' => Route::has('customer.show') ? route('customer.show', $customer->id) : null,
                    'why' => $why,
                    'rank' => ($newly ? 250 : 100) + max(0, 100 - (int) $h->score),
                ];
            }
        }

        usort($rows, fn (array $a, array $b): int => $b['rank'] <=> $a['rank']);

        return ['rows' => $rows, 'counts' => $counts];
    }

    /**
     * @return \Illuminate\Database\Eloquent\Builder<Opportunity> দর্শকের দেখার নিয়ম আর দেখার শাখায়
     *
     * ⓘ সুযোগের নিজের শাখা-ঘর নেই — শাখা তার গ্রাহকের; দর্শক নির্দিষ্ট শাখা দেখলে কেবল সেই শাখার গ্রাহকের ডিল (লিডের ডিল বাদ)।
     */
    private function deals(User $viewer): \Illuminate\Database\Eloquent\Builder
    {
        $query = Opportunity::query()->visibleTo($viewer);
        if (app(\App\Core\Services\DataScope::class)->viewBranchIds($viewer) === null) {
            return $query;
        }

        return $query->whereIn('sal_opportunities.customer_id',
            ViewedBranch::narrow(Customer::query()->withoutGlobalScopes()->select('customers.id'), 'customers.branch_id', $viewer));
    }
}
