<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services;

use App\Core\Support\Money;
use App\Models\User;
use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\IncentivePayout;
use App\Modules\SalesIntel\Models\IncentiveRule;
use App\Modules\SalesIntel\Models\TargetLine;
use App\Modules\SalesIntel\Models\TeamMember;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * ইনসেনটিভের হিসাব চালানো — একটা নিয়ম, একটা সময় (নমুনা v3 পর্দা ১১, মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ── কোথা থেকে পড়ে ───────────────────────────────────────────────────
 *   ভিত্তি "লিফটিং"   = অনুমোদিত প্রাইমারি এন্ট্রি, ডিস্ট্রিবিউটর ধরে
 *   ভিত্তি "সেকেন্ডারি" = অনুমোদিত সেকেন্ডারি এন্ট্রি, SR ধরে; AM পান তাঁর অধীনের SR-দের মিলিয়ে; ডিস্ট্রিবিউটর তাঁর এন্ট্রি মিলিয়ে
 *   পরিমাণ = Σ (পরিমাণ − ফেরত), নিয়মের পণ্যের (পণ্য খালি = সব); কেবল পণ্য ধরে লেখা এন্ট্রিতে পরিমাণ থাকে
 *   লক্ষ্যের % = Σ নিট টাকা ÷ Σ লক্ষ্য (বছরের চালু অনুমোদিত সংস্করণের, সময়ের মাসগুলোর)
 * ⛔ কেবল অনুমোদিত এন্ট্রি (`status = approved`) — অপেক্ষার বা ফেরত এন্ট্রি টাকা বানায় না।
 * ⛔ সূত্র একটাই ([[IncentiveCalculator]]); এখানে কেবল সংখ্যা জড়ো করা।
 * ⓘ প্রতিটা ফল নিয়মের সেদিনের ছবিসহ জমা ([[IncentiveRule::snapshot()]]); আবার চালালে একই সারি বদলায়, নতুন জমে না।
 * ⓘ ভিত্তি "লিফটিং" হলে SR/AM-এর পাওনা নেই (লিফটিং ডিস্ট্রিবিউটরের) — তাঁরা বাদ, কারণসহ ([[skipped]])।
 */
final class IncentiveRun
{
    /** @var list<string> কে কেন বাদ গেলেন — পর্দায় দেখানো */
    public array $skipped = [];

    public function __construct(private readonly TargetPlans $plans) {}

    /** @return list<IncentivePayout> */
    public function calculate(IncentiveRule $rule, Carbon $from, Carbon $to, User $by): array
    {
        $this->skipped = [];
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->startOfDay();
        $kind = $rule->base === 'lifting' ? 'primary' : 'secondary';

        $entries = Entry::query()->where('kind', $kind)->where('status', 'approved')
            ->whereBetween('entry_date', [$from->toDateString(), $to->toDateString()])
            ->with(['lines' => fn ($q) => $q->when($rule->product_id, fn ($l) => $l->where('product_id', $rule->product_id))])
            ->get();

        // ⓘ মানুষ ধরে জড়ো: [ধরন:id] → [qty, amount]
        $sums = [];
        $add = function (string $type, ?int $id, Entry $e) use (&$sums): void {
            if ($id === null) {
                return;
            }
            $key = $type.':'.$id;
            $sums[$key] ??= ['type' => $type, 'id' => $id, 'qty' => '0', 'amount' => '0'];
            foreach ($e->lines as $line) {
                $sums[$key]['qty'] = bcadd($sums[$key]['qty'], bcsub((string) $line->qty, (string) ($line->qty_returned ?? '0'), Money::SCALE), Money::SCALE);
            }
            $sums[$key]['amount'] = bcadd($sums[$key]['amount'], (string) $e->net_amount, Money::SCALE);
        };

        $payees = array_values((array) $rule->payees);
        $bosses = TeamMember::query()->pluck('reports_to_id', 'id');
        $ranks = TeamMember::query()->pluck('position', 'id');

        foreach ($entries as $e) {
            if (in_array('distributor', $payees, true)) {
                $add('distributor', (int) $e->distributor_id, $e);
            }
            if ($kind === 'secondary') {
                $sr = $e->sr_member_id === null ? null : (int) $e->sr_member_id;
                if (in_array('sr', $payees, true)) {
                    $add('sr', $sr, $e);
                }
                if (in_array('am', $payees, true) && $sr !== null) {
                    $boss = $bosses[$sr] ?? null;
                    $add('am', $boss !== null && ($ranks[$boss] ?? null) === 'am' ? (int) $boss : null, $e);
                }
            }
        }

        if ($kind === 'primary' && array_intersect($payees, ['sr', 'am']) !== []) {
            $this->skipped[] = __('sales_intel::incentive.lifting_no_sr');
        }

        return DB::transaction(function () use ($rule, $from, $to, $by, $sums): array {
            $out = [];
            foreach ($sums as $s) {
                $result = $rule->type === 'target_steps'
                    ? $this->bySteps($rule, $s, $from, $to)
                    : IncentiveCalculator::perGroup($s['qty'], (string) $rule->group_size, (string) $rule->rate, $rule->cap);

                if ($result === null) {
                    continue;
                }

                $out[] = IncentivePayout::query()->updateOrCreate(
                    ['rule_id' => $rule->id, 'period_from' => $from->toDateString(), 'period_to' => $to->toDateString(), 'payee_type' => $s['type'], 'payee_id' => $s['id']],
                    [
                        'rule_snapshot' => $rule->snapshot(),
                        'base_qty' => $s['qty'], 'base_amount' => $s['amount'],
                        'achieved_percent' => $result['percent'] ?? null,
                        'groups' => isset($result['groups']) ? (int) $result['groups'] : null,
                        'earned' => $result['earned'], 'paid' => $result['paid'], 'capped' => $result['capped'],
                        'calculated_at' => now(), 'calculated_by' => $by->id,
                    ],
                );
            }

            return $out;
        });
    }

    /**
     * লক্ষ্যের % ধাপে — সময়ের মাসগুলোর লক্ষ্য মিলিয়ে; লক্ষ্য না থাকলে বাদ (কারণসহ)।
     *
     * @param  array{type: string, id: int, qty: string, amount: string}  $s
     * @return array{percent: string, earned: string, paid: string, capped: bool}|null
     */
    private function bySteps(IncentiveRule $rule, array $s, Carbon $from, Carbon $to): ?array
    {
        $target = '0';
        for ($m = $from->copy()->startOfMonth(); $m->lte($to); $m->addMonth()) {
            $plan = $this->plans->approved($m->year);
            if ($plan === null) {
                continue;
            }
            $q = TargetLine::query()->where('plan_id', $plan->id)->where('month', $m->month);
            $q = match ($s['type']) {
                'distributor' => $q->where('kind', 'lifting')->where('distributor_id', $s['id']),
                'sr' => $q->where('kind', 'secondary')->where('sr_member_id', $s['id']),
                // ⓘ AM-এর লক্ষ্য = তাঁর অধীনের SR-দের লক্ষ্যের যোগ
                default => $q->where('kind', 'secondary')->whereIn('sr_member_id', TeamMember::query()->where('reports_to_id', $s['id'])->select('id')),
            };
            $target = bcadd($target, (string) $q->sum('amount'), Money::SCALE);
        }

        $percent = TargetPace::achievement($s['amount'], $target);
        if ($percent === null) {
            $this->skipped[] = __('sales_intel::incentive.no_target', ['who' => $s['type'].' #'.$s['id']]);

            return null;
        }

        $r = IncentiveCalculator::byTargetSteps($percent, (array) $rule->steps, $rule->cap);

        return ['percent' => $percent, 'earned' => $r['earned'], 'paid' => $r['paid'], 'capped' => $r['capped']];
    }
}
