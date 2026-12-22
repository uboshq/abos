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
 *   ⓘ মাঝরাত পেরোনো পালা দিনে দিনে ভাগ হয় (রাত ১০টা–ভোর ২টা = ২ + ২ ঘণ্টা; abos-64) — দিন, সপ্তাহ আর CSV একই। পালা লেখা হয় ঘড়ি থামলে, তাই চলতিটা আসে না।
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
        $names = Technician::acrossBranches()->with('user')->get()->keyBy('id');
        $name = fn ($id): string => (string) ($names->get((int) $id)?->name() ?? '—');

        $sessions = $this->sessions($from, $to);
        $rows = $sessions->groupBy('technician_id')->map(function (Collection $g, $id) use ($days, $name): array {
            $perDay = array_fill_keys($days, 0);
            $jobs = [];
            foreach ($g as $s) {
                foreach (self::byDay($s) as $day => $m) {
                    if (isset($perDay[$day])) {
                        $perDay[$day] += $m;
                        $jobs[(int) $s->job_card_id] = true;
                    }
                }
            }

            return ['technician' => $name($id), 'days' => $perDay, 'total' => array_sum($perDay), 'jobs' => count($jobs)];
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
                foreach (self::byDay($s) as $day => $m) {
                    $key = Carbon::parse($day)->startOfWeek(Carbon::SATURDAY)->toDateString();
                    if (isset($per[$key])) {
                        $per[$key] += $m;
                    }
                }
            }

            return ['technician' => $name($id), 'weeks' => $per];
        })->sortBy('technician')->values();

        return ['from' => $from, 'days' => $days, 'rows' => $rows, 'totals' => $totals, 'weeks' => $weeks, 'weekly' => $weekly];
    }

    /**
     * ⭐ ফাঁক ১১৭ — মাসের বেতন-পাতা: প্রতি টেকনিশিয়ানের ঘড়ির ঘণ্টা (সহকারী হিসেবেও; মাসের ভেতরের অংশটুকু), হাতে দেওয়া কাজ,
     *   ফেরত আসা কাজ, আদায় হওয়া মজুরি আর প্রণোদনা ([[ServiceReports::technicians()]]-এর একই নিয়ম)। ⓘ রিপোর্ট — বেতনে বা খাতায় কিছু লেখে না।
     *
     * @return array{from: Carbon, to: Carbon, rows: Collection<int, array{technician: string, minutes: int, done: int, comebacks: int, labour: string, incentive: string}>}
     */
    public function month(Carbon $any): array
    {
        $from = $any->copy()->startOfMonth()->startOfDay();
        $to = $any->copy()->endOfMonth()->endOfDay();
        $minutes = [];
        foreach ($this->sessions($from, $to) as $s) {
            foreach (self::byDay($s) as $day => $m) {
                if ($day >= $from->toDateString() && $day <= $to->toDateString()) {
                    $minutes[(int) $s->technician_id] = ($minutes[(int) $s->technician_id] ?? 0) + $m;
                }
            }
        }
        $work = app(ServiceReports::class)->technicians($from, $to)->keyBy('technician_id');
        $names = Technician::query()->with('user')->get()->keyBy('id');
        $rows = collect(array_unique([...array_keys($minutes), ...$work->keys()->map(fn ($k) => (int) $k)->all()]))
            ->map(fn (int $id): array => [
                'technician' => (string) ($names->get($id)?->name() ?? '—'),
                'minutes' => $minutes[$id] ?? 0,
                'done' => (int) ($work->get($id)['done'] ?? 0),
                'comebacks' => (int) ($work->get($id)['comebacks'] ?? 0),
                'labour' => (string) ($work->get($id)['labour'] ?? '0'),
                'incentive' => (string) ($work->get($id)['incentive'] ?? '0'),
            ])->sortBy('technician')->values();

        return ['from' => $from, 'to' => $to, 'rows' => $rows];
    }

    /**
     * এক পালার মিনিট দিনে দিনে — ঘড়ির সময়ের অনুপাতে, শেষ দিনে বাকিটা (মোট মিনিট মেলে)।
     *
     * @return array<string, int> তারিখ => মিনিট
     */
    public static function byDay(WorkSession $s): array
    {
        $start = $s->started_at->copy();
        $end = $s->ended_at?->copy() ?? $start->copy();
        $total = (int) $s->minutes;
        $span = max(1, $end->getTimestamp() - $start->getTimestamp());
        if ($start->isSameDay($end) || $end <= $start) {
            return [$start->toDateString() => $total];
        }
        $out = [];
        $left = $total;
        for ($cur = $start->copy(); $cur->toDateString() < $end->toDateString(); $cur = $cur->copy()->addDay()->startOfDay()) {
            $piece = (int) round($total * ($cur->copy()->addDay()->startOfDay()->getTimestamp() - $cur->getTimestamp()) / $span);
            $piece = min($piece, $left);
            $out[$cur->toDateString()] = $piece;
            $left -= $piece;
        }
        $out[$end->toDateString()] = $left;

        return $out;
    }

    /** @return Collection<int, WorkSession> */
    private function sessions(Carbon $from, Carbon $to): Collection
    {
        $jobs = ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id')->select('svc_job_cards.id');

        return WorkSession::query()->whereNotNull('ended_at')->whereNotNull('technician_id')
            // ⓘ সীমার আগে শুরু হয়ে ভেতরে শেষ হওয়া পালাও (তার ভেতরের অংশটুকু গোনা হয়)
            ->where('started_at', '<=', $to)->where('ended_at', '>=', $from)->whereIn('job_card_id', $jobs)
            ->get(['technician_id', 'job_card_id', 'started_at', 'ended_at', 'minutes']);
    }
}
