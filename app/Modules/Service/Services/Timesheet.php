<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Support\ViewedBranch;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\Technician;
use App\Modules\Service\Models\WorkSession;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৬ — টেকনিশিয়ানের টাইমশিট, ঘড়ির শেষ হওয়া পালা ([[WorkSession]]) থেকে: সপ্তাহের প্রতিদিন কত মিনিট,
 *   কয়টা কাজ, আর গত ৮ সপ্তাহের মোট। হেডারের শাখা মানে (কাজের শাখা ধরে)।
 *   ⓘ পালা যেদিন শুরু সেদিনের — মাঝরাত পেরোলে ভাগ হয় না (দোকানে প্রায় হয় না)। পালা লেখা হয় ঘড়ি থামলে, তাই চলতিটা আসে না।
 */
final class Timesheet
{
    /**
     * @return array{from: Carbon, days: list<string>, rows: Collection<int, array{technician: string, days: array<string, int>, total: int, jobs: int}>, totals: array<string, int>, weeks: list<string>, weekly: Collection<int, array{technician: string, weeks: array<string, int>}>}
     */
    public function week(Carbon $any): array
    {
        $from = $any->copy()->startOfWeek(Carbon::SATURDAY)->startOfDay(); // ⓘ বাংলাদেশে সপ্তাহ শনিবারে শুরু
        $to = $from->copy()->addDays(6)->endOfDay();
        $days = [];
        for ($d = $from->copy(); $d <= $to; $d->addDay()) {
            $days[] = $d->toDateString();
        }
        $names = Technician::query()->with('user')->get()->keyBy('id');
        $name = fn ($id): string => (string) ($names->get((int) $id)?->name() ?? '—');

        $sessions = $this->sessions($from, $to);
        $rows = $sessions->groupBy('technician_id')->map(function (Collection $g, $id) use ($days, $name): array {
            $perDay = array_fill_keys($days, 0);
            foreach ($g as $s) {
                $perDay[$s->started_at->toDateString()] = ($perDay[$s->started_at->toDateString()] ?? 0) + (int) $s->minutes;
            }

            return ['technician' => $name($id), 'days' => $perDay, 'total' => array_sum($perDay), 'jobs' => $g->pluck('job_card_id')->unique()->count()];
        })->sortBy('technician')->values();
        $totals = array_fill_keys($days, 0);
        foreach ($rows as $r) {
            foreach ($r['days'] as $d => $m) {
                $totals[$d] += $m;
            }
        }

        $weeks = [];
        for ($i = 7; $i >= 0; $i--) {
            $weeks[] = $from->copy()->subWeeks($i)->toDateString();
        }
        $older = $this->sessions(Carbon::parse($weeks[0])->startOfDay(), $to);
        $weekly = $older->groupBy('technician_id')->map(function (Collection $g, $id) use ($weeks, $name): array {
            $per = array_fill_keys($weeks, 0);
            foreach ($g as $s) {
                $key = $s->started_at->copy()->startOfWeek(Carbon::SATURDAY)->toDateString();
                if (isset($per[$key])) {
                    $per[$key] += (int) $s->minutes;
                }
            }

            return ['technician' => $name($id), 'weeks' => $per];
        })->sortBy('technician')->values();

        return ['from' => $from, 'days' => $days, 'rows' => $rows, 'totals' => $totals, 'weeks' => $weeks, 'weekly' => $weekly];
    }

    /** @return Collection<int, WorkSession> */
    private function sessions(Carbon $from, Carbon $to): Collection
    {
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->select('svc_job_cards.id');

        return WorkSession::query()->whereNotNull('ended_at')->whereNotNull('technician_id')
            ->whereBetween('started_at', [$from, $to])->whereIn('job_card_id', $jobs)
            ->get(['technician_id', 'job_card_id', 'started_at', 'minutes']);
    }
}
