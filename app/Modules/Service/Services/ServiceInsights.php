<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Support\ViewedBranch;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Models\JobSublet;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ⭐ সার্ভিসের পঞ্চম ফাঁকের তালিকা (১৭১–১৮৫) — "আরও রিপোর্ট" পাতার হিসাব ([[ServiceInsightsController]])।
 * ⓘ সব হিসাব জব কার্ড আর তার সঙ্গের সারি থেকে; হেডারের শাখা মানে (জবের শাখা ধরে); টাকা bcmath-এ, ৪ ঘর।
 */
final class ServiceInsights
{
    /**
     * ⭐ ফাঁক ১৭৩ — বাইরের মেরামতকারী ধরে (ServiceTitan-এর "subcontractor performance"): সময়কালে পাঠানো কাজ, খরচ,
     *   ফেরতের গড় দিন, দেরি (কথার দিনের পরে ফেরত, বা কথার দিন পেরিয়ে এখনো বাইরে), এখনো বাইরে। নাম বড়-ছোট হাতের অক্ষর মানে না।
     *
     * @return Collection<int, array{vendor: string, sent: int, cost: string, avg_days: ?float, late: int, out: int}>
     */
    public function sublets(Carbon $from, Carbon $to): Collection
    {
        $rows = JobSublet::query()->whereIn('job_card_id', $this->jobs()->select('svc_job_cards.id'))
            ->whereBetween('sent_at', [$from, $to])->get(['vendor_name', 'cost', 'expected_on', 'sent_at', 'returned_at']);

        return $rows->groupBy(fn (JobSublet $s) => mb_strtolower(trim((string) $s->vendor_name)))
            ->map(function (Collection $g): array {
                $back = $g->filter(fn (JobSublet $s) => $s->returned_at !== null && $s->sent_at !== null);

                return [
                    'vendor' => trim((string) $g->first()->vendor_name),
                    'sent' => $g->count(),
                    'cost' => (string) $g->reduce(fn (string $sum, JobSublet $s) => bcadd($sum, (string) ($s->cost ?? '0'), 4), '0'),
                    'avg_days' => $back->isEmpty() ? null : round($back->avg(fn (JobSublet $s) => $s->sent_at->diffInHours($s->returned_at) / 24), 1),
                    'late' => $g->filter(fn (JobSublet $s) => $s->expected_on !== null
                        && ($s->returned_at !== null ? $s->returned_at->toDateString() > $s->expected_on->toDateString() : $s->expected_on->toDateString() < Carbon::today()->toDateString()))->count(),
                    'out' => $g->whereNull('returned_at')->count(),
                ];
            })
            ->sortByDesc('sent')->values();
    }

    /** @param Collection<int, array<string, mixed>> $rows */
    public static function sum(Collection $rows, string $key): string
    {
        return (string) $rows->reduce(fn (string $s, array $r) => bcadd($s, (string) $r[$key], 4), '0');
    }

    private function jobs(): Builder
    {
        return ViewedBranch::narrow(JobCard::query(), 'svc_job_cards.branch_id');
    }
}
