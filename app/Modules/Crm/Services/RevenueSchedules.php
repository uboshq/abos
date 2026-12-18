<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\DealLines;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\RevenueSchedule;
use App\Modules\Crm\Support\PaisaSplit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৭ — সুযোগের সারির আয়ের কিস্তি (SF Revenue Schedules)।
 *
 * ⓘ একটা সারির টাকা প্রথম মাস থেকে কয় মাসে সমান ভাগে, পয়সায় (বাকি পয়সা প্রথম মাসগুলোয়) — যোগ ঠিক সারির টাকা।
 *   আবার বসালে আগের কিস্তি মুছে নতুন। মাসের ছবি: সামনের ১২ মাস, খোলা আর জেতা আলাদা; হারা সুযোগ বাদ।
 * ⛔ সুযোগ পড়া Core contract দিয়ে ([[DealLines]]) — Sales-এর মডেল ছোঁয়া নয়; দেখা আর লেখার অধিকার বিক্রয়ের নিয়মে।
 * ⛔ লেখা তালার ভিতরে: সারির আগের কিস্তিগুলো lockForUpdate, তারপর মোছা আর লেখা।
 */
final class RevenueSchedules
{
    public const MOST_MONTHS = 60;

    public function __construct(private readonly DealLines $deals) {}

    /** @return array{id: int, document_no: string, title: string, state: string, may_edit: bool, branch_id: ?int, lines: list<array{id: int, product: string, value: string}>} */
    public function deal(User $user, int $dealId): array
    {
        $deal = $this->deals->deal($user, $dealId);
        abort_if($deal === null, 404);

        return $deal;
    }

    /** @return Collection<int, Collection<int, RevenueSchedule>> সারি => মাসগুলো */
    public function ofDeal(int $dealId): Collection
    {
        return RevenueSchedule::query()->where('opportunity_id', $dealId)->orderBy('month')->get()->groupBy('line_id');
    }

    /** একটা সারির কিস্তি বসানো — প্রথম মাস থেকে `$months` মাস */
    public function plan(User $user, int $dealId, int $lineId, CarbonImmutable $start, int $months): int
    {
        $deal = $this->deal($user, $dealId);
        $this->mustBe($deal['may_edit'], __('crm::revenue.not_yours'));
        $this->mustBe($deal['state'] !== 'lost', __('crm::revenue.lost'));
        $this->mustBe($months >= 1 && $months <= self::MOST_MONTHS, __('crm::revenue.months_range', ['most' => self::MOST_MONTHS]));
        $line = collect($deal['lines'])->firstWhere('id', $lineId);
        $this->mustBe($line !== null, __('crm::revenue.not_a_line'));

        $paisa = PaisaSplit::paisa($line['value']);
        $parts = array_fill(0, $months, intdiv($paisa, $months));
        for ($i = 0, $left = $paisa - intdiv($paisa, $months) * $months; $left > 0; $i++, $left--) {
            $parts[$i]++;
        }

        return DB::transaction(function () use ($user, $deal, $lineId, $start, $parts): int {
            RevenueSchedule::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->where('line_id', $lineId)->lockForUpdate()->get();
            RevenueSchedule::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->where('line_id', $lineId)->get()->each->delete();
            foreach ($parts as $i => $p) {
                RevenueSchedule::query()->create([
                    'company_id' => CompanyContext::id(), 'branch_id' => $deal['branch_id'], 'opportunity_id' => $deal['id'], 'line_id' => $lineId,
                    'month' => $start->startOfMonth()->addMonths($i)->toDateString(), 'amount' => bcdiv((string) $p, '100', 2), 'created_by' => $user->id,
                ]);
            }

            return count($parts);
        });
    }

    public function clear(User $user, int $dealId, int $lineId): void
    {
        $deal = $this->deal($user, $dealId);
        $this->mustBe($deal['may_edit'], __('crm::revenue.not_yours'));
        DB::transaction(function () use ($dealId, $lineId): void {
            RevenueSchedule::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->where('opportunity_id', $dealId)
                ->where('line_id', $lineId)->lockForUpdate()->get()->each->delete();
        });
    }

    /**
     * সামনের মাসগুলোর ছবি — মাস => [open, won], আর সুযোগ ধরে সারি; কেবল যে সুযোগ দেখেন, হারা বাদ।
     *
     * @return array{months: array<string, array{open: string, won: string}>, deals: list<array{id: int, document_no: string, title: string, state: string, total: string}>, total: string}
     */
    public function outlook(User $user, CarbonImmutable $from, int $months = 12): array
    {
        $first = $from->startOfMonth();
        $last = $first->addMonths($months - 1);
        $rows = RevenueSchedule::query()->where('company_id', CompanyContext::id())
            ->whereBetween('month', [$first->toDateString(), $last->toDateString()])->get(['opportunity_id', 'month', 'amount']);
        $seen = $this->deals->deals($user, $rows->pluck('opportunity_id')->map(fn ($v) => (int) $v)->unique()->values()->all());

        $grid = [];
        for ($m = $first; $m->lessThanOrEqualTo($last); $m = $m->addMonth()) {
            $grid[$m->format('Y-m')] = ['open' => '0.00', 'won' => '0.00'];
        }
        $perDeal = [];
        $total = '0.00';
        foreach ($rows as $r) {
            $info = $seen[(int) $r->opportunity_id] ?? null;
            if ($info === null || $info['state'] === 'lost') {
                continue;
            }
            $key = $r->month->format('Y-m');
            $grid[$key][$info['state']] = bcadd($grid[$key][$info['state']], (string) $r->amount, 2);
            $perDeal[(int) $r->opportunity_id] = bcadd($perDeal[(int) $r->opportunity_id] ?? '0.00', (string) $r->amount, 2);
            $total = bcadd($total, (string) $r->amount, 2);
        }
        uasort($perDeal, fn (string $a, string $b) => bccomp($b, $a, 2));

        return [
            'months' => $grid,
            'deals' => collect($perDeal)->map(fn (string $sum, int $id) => ['id' => $id, ...$seen[$id], 'total' => $sum])->values()->all(),
            'total' => $total,
        ];
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
