<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\ActivityGoal;
use App\Modules\Crm\Models\TrackedEmail;
use App\Modules\Sales\Models\Opportunity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৩ — কাজের লক্ষ্য আর লিডারবোর্ড।
 *
 * - গোনা হয় যা আসলে হয়েছে: শেষ করা কল/মিটিং/ভিজিট (done_at সেই মাসে), রেকর্ড থেকে পাঠানো মেইল, সেই মাসে খোলা আর জেতা সুযোগ।
 * - লক্ষ্য: মানুষের নিজের, না থাকলে সবার; পেরোনো মাসের লক্ষ্য বদলায় না (খাতা পরে বদলালে লিডারবোর্ড মিথ্যা হয়)।
 * - সারির মোট %: যে কাজগুলোর লক্ষ্য আছে, প্রতিটির % (১০০-তে আটকে) গড় — একটা কাজে অনেক বেশি করে বাকিগুলো ঢাকা যায় না।
 */
final class ActivityGoals
{
    public const METRICS = ['calls', 'meetings', 'visits', 'emails', 'deals_created', 'deals_won'];

    /**
     * @param  list<int>  $userIds
     * @return array<int, array<string, int>> user => metric => সংখ্যা
     */
    public function actuals(int $companyId, CarbonImmutable $month, array $userIds): array
    {
        $from = $month->startOfMonth();
        $to = $month->endOfMonth();
        $out = array_fill_keys($userIds, array_fill_keys(self::METRICS, 0));
        if ($userIds === []) {
            return $out;
        }
        $put = function (iterable $rows, string $metric) use (&$out) {
            foreach ($rows as $row) {
                if (isset($out[(int) $row->u])) {
                    $out[(int) $row->u][$metric] = (int) $row->n;
                }
            }
        };

        $done = Activity::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('status', 'done')
            ->whereBetween('done_at', [$from, $to])->whereIn('owner_user_id', $userIds)
            ->selectRaw('owner_user_id as u, kind, COUNT(*) as n')->groupBy('owner_user_id', 'kind')->get();
        foreach (['call' => 'calls', 'meeting' => 'meetings', 'visit' => 'visits'] as $kind => $metric) {
            $put($done->where('kind', $kind), $metric);
        }
        $put(TrackedEmail::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereBetween('sent_at', [$from, $to])
            ->whereIn('user_id', $userIds)->selectRaw('user_id as u, COUNT(*) as n')->groupBy('user_id')->get(), 'emails');
        $put(Opportunity::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereBetween('created_at', [$from, $to])
            ->whereIn('salesperson_user_id', $userIds)->selectRaw('salesperson_user_id as u, COUNT(*) as n')->groupBy('salesperson_user_id')->get(), 'deals_created');
        $put(Opportunity::query()->withoutGlobalScopes()->where('sal_opportunities.company_id', $companyId)
            ->join('sal_opportunity_stages as st', 'st.id', '=', 'sal_opportunities.stage_id')->where('st.is_won', true)
            ->whereBetween('sal_opportunities.closed_at', [$from, $to])->whereIn('sal_opportunities.salesperson_user_id', $userIds)
            ->selectRaw('sal_opportunities.salesperson_user_id as u, COUNT(*) as n')->groupBy('sal_opportunities.salesperson_user_id')->get(), 'deals_won');

        return $out;
    }

    /**
     * কার কোন কাজের লক্ষ্য — নিজের, না থাকলে সবার।
     *
     * @param  list<int>  $userIds
     * @return array<int, array<string, ?int>>
     */
    public function targets(int $companyId, CarbonImmutable $month, array $userIds): array
    {
        $rows = ActivityGoal::query()->withoutGlobalScopes()->where('company_id', $companyId)->whereDate('month', $month->startOfMonth()->toDateString())
            ->where(fn ($q) => $q->whereNull('user_id')->orWhereIn('user_id', $userIds))->get();
        $everyone = $rows->whereNull('user_id')->pluck('target', 'metric');
        $out = [];
        foreach ($userIds as $id) {
            $own = $rows->where('user_id', $id)->pluck('target', 'metric');
            foreach (self::METRICS as $metric) {
                $out[$id][$metric] = isset($own[$metric]) ? (int) $own[$metric] : (isset($everyone[$metric]) ? (int) $everyone[$metric] : null);
            }
        }

        return $out;
    }

    /**
     * লিডারবোর্ড — মোট % বেশি আগে, সমান হলে নাম।
     *
     * @param  array<int, string>  $people  id => নাম
     * @return list<array{user_id: int, name: string, actual: array<string, int>, target: array<string, ?int>, percent: ?int, rank: int}>
     */
    public function board(int $companyId, CarbonImmutable $month, array $people): array
    {
        $ids = array_map('intval', array_keys($people));
        $actual = $this->actuals($companyId, $month, $ids);
        $target = $this->targets($companyId, $month, $ids);
        $rows = [];
        foreach ($ids as $id) {
            $parts = [];
            foreach (self::METRICS as $metric) {
                $t = $target[$id][$metric];
                if ($t !== null && $t > 0) {
                    $parts[] = min(100, intdiv($actual[$id][$metric] * 100, $t));
                }
            }
            $rows[] = ['user_id' => $id, 'name' => $people[$id], 'actual' => $actual[$id], 'target' => $target[$id],
                'percent' => $parts === [] ? null : intdiv(array_sum($parts), count($parts)), 'rank' => 0];
        }
        usort($rows, fn ($a, $b) => [($b['percent'] ?? -1), array_sum($b['actual']), $a['name']] <=> [($a['percent'] ?? -1), array_sum($a['actual']), $b['name']]);
        foreach ($rows as $i => &$row) {
            $row['rank'] = $i + 1;
        }

        return $rows;
    }

    public function set(User $actor, int $companyId, CarbonImmutable $month, ?int $userId, string $metric, int $target, ?CarbonImmutable $today = null): ActivityGoal
    {
        $today ??= CarbonImmutable::now();
        $this->mustBe(in_array($metric, self::METRICS, true), 'Unknown goal.');
        $this->mustBe($target >= 0 && $target <= 100000, 'A goal is between 0 and 100000.');
        $this->mustBe($month->startOfMonth()->greaterThanOrEqualTo($today->startOfMonth()), 'A past month’s goal stays as it was.');

        /*
         * ⛔ "সবার" লক্ষ্যে user_id NULL — MySQL-এর unique NULL আটকায় না, একসাথে দুজন বসালে দুই সারি হত (abos-64-এর রিভিউ)।
         *   ⇒ কোম্পানির সারিতে তালা দিয়ে খোঁজা, তারপর লেখা: লক্ষ্য বসানো এক কোম্পানিতে এক এক করে।
         */
        return DB::transaction(function () use ($actor, $companyId, $month, $userId, $metric, $target): ActivityGoal {
            \App\Models\Company::query()->withoutGlobalScopes()->whereKey($companyId)->lockForUpdate()->first();

            return ActivityGoal::query()->withoutGlobalScopes()->updateOrCreate(
                ['company_id' => $companyId, 'user_id' => $userId, 'month' => $month->startOfMonth()->toDateString(), 'metric' => $metric],
                ['target' => $target, 'set_by' => $actor->id],
            );
        });
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
