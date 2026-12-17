<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\OpportunityCompetitor;
use App\Modules\Crm\Models\OpportunitySplit;
use App\Modules\Sales\Models\Opportunity;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * সুযোগের দলের ভাগ আর প্রতিযোগী (CRM ধাপ C2; NEXUS crm_opportunity_splits / _competitors)।
 *
 * ⭐ ভাগ: প্রত্যেকের ভাগ ০-র বেশি, একজন একবারই, আর সব মিলে ঠিক ১০০% — নইলে কিছুই লেখা হয় না।
 *    ভাগ লেখা মানে আগের সব ভাগ বদলে নতুন তালিকা (একসাথে, এক লেনদেনে)।
 */
final class OpportunitySplits
{
    /** @param array<int, string|float|int> $shares user_id => শতাংশ */
    public function set(Opportunity $opportunity, array $shares): void
    {
        $total = '0';
        foreach ($shares as $user => $pct) {
            if (bccomp((string) $pct, '0', 2) <= 0) {
                throw new InvalidArgumentException('Every share is more than zero.');
            }
            $total = bcadd($total, (string) $pct, 2);
        }
        if ($shares !== [] && bccomp($total, '100', 2) !== 0) {
            throw new InvalidArgumentException("The shares add up to {$total}%, not 100%.");
        }

        DB::transaction(function () use ($opportunity, $shares) {
            OpportunitySplit::query()->where('opportunity_id', $opportunity->getKey())->get()->each->delete();
            foreach ($shares as $user => $pct) {
                OpportunitySplit::query()->create([
                    'opportunity_id' => $opportunity->getKey(), 'user_id' => (int) $user, 'share_pct' => (string) $pct,
                ]);
            }
        });
    }

    /** @return array<int, string> user_id => শতাংশ */
    public function of(Opportunity $opportunity): array
    {
        return OpportunitySplit::query()->where('opportunity_id', $opportunity->getKey())->orderBy('user_id')
            ->pluck('share_pct', 'user_id')->map(fn ($v) => (string) $v)->all();
    }

    public function addCompetitor(Opportunity $opportunity, string $name, ?string $theirPrice = null, ?string $note = null): OpportunityCompetitor
    {
        if (blank($name)) {
            throw new InvalidArgumentException('A competitor has a name.');
        }

        return OpportunityCompetitor::query()->updateOrCreate(
            ['opportunity_id' => $opportunity->getKey(), 'competitor' => trim($name)],
            ['their_price' => $theirPrice, 'note' => $note],
        );
    }
}
