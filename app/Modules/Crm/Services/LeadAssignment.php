<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Models\User;
use App\Modules\Crm\Models\AssignmentMember;
use App\Modules\Crm\Models\AssignmentRule;
use App\Modules\Sales\Models\Lead;
use Illuminate\Support\Facades\DB;

/**
 * নতুন লিড কার হাতে যাবে (CRM ধাপ C2; NEXUS CrmLeadAssignment)।
 *
 * ⭐ নিয়ম:
 *  - চালু নিয়মগুলো ক্রমে (sort_order, তারপর নাম) দেখা হয়; **প্রথম যেটা মেলে** সেটাই বাছে।
 *  - মেলা মানে: নিয়মে উৎস থাকলে লিডের উৎস একই; নিয়মে এলাকা থাকলে লিডের এলাকা সেই এলাকা বা তার নিচের কোনো এলাকা।
 *  - সদস্যদের মধ্যে যাঁরা আর ঢুকতে পারেন না (বন্ধ), তাঁরা বাদ; কেউ না থাকলে পরের নিয়ম।
 *  - one_person → প্রথমজন · round_robin → শেষবার যিনি পেয়েছিলেন তাঁর পরের জন · least_loaded → যাঁর হাতে খোলা
 *    লিড (নতুন, যোগাযোগ হয়েছে, যোগ্য) সবচেয়ে কম; সমান হলে পালায় যিনি আগে।
 *  - কোনো নিয়ম না মিললে লিড যেমন ছিল তেমনই থাকে (লেখকের হাতে)।
 */
final class LeadAssignment
{
    /** ⭐ লিডে মালিক বসায়; ফেরত দেয় কোনো নিয়ম বসাল কিনা। */
    public function place(Lead $lead): bool
    {
        return DB::transaction(function () use ($lead) {
            $rules = AssignmentRule::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
            foreach ($rules as $candidate) {
                if (! $this->matches($candidate, $lead)) {
                    continue;
                }
                $rule = AssignmentRule::query()->lockForUpdate()->find($candidate->getKey()) ?? $candidate;
                $members = $this->liveMembers($rule);
                if ($members === []) {
                    continue;
                }
                $chosen = match ($rule->method) {
                    'round_robin' => self::nextInTurn($members, $rule->last_assigned_user_id),
                    'least_loaded' => $this->leastLoaded($members),
                    default => $members[0],
                };
                $rule->forceFill(['last_assigned_user_id' => $chosen])->save();
                $lead->forceFill(['owner_user_id' => $chosen, 'assigned_by_rule_id' => $rule->getKey()])->save();

                return true;
            }

            return false;
        });
    }

    /** @param list<int> $members */
    public static function nextInTurn(array $members, ?int $last): int
    {
        $at = $last === null ? -1 : (int) array_search($last, $members, true);
        if ($last !== null && ! in_array($last, $members, true)) {
            $at = -1;
        }

        return $members[($at + 1) % count($members)];
    }

    private function matches(AssignmentRule $rule, Lead $lead): bool
    {
        if (filled($rule->source) && $rule->source !== $lead->source) {
            return false;
        }
        if ($rule->location_id === null) {
            return true;
        }
        if ($lead->location_id === null) {
            return false;
        }

        /* ⓘ লিডের এলাকা থেকে ওপরের দিকে হাঁটা — নিয়মের এলাকা পথে পড়লে মেলে (গভীরতা ১২-তে থামে, চক্র এড়াতে) */
        $at = (int) $lead->location_id;
        for ($i = 0; $i < 12 && $at !== 0; $i++) {
            if ($at === (int) $rule->location_id) {
                return true;
            }
            $at = (int) DB::table('mdm_locations')->where('id', $at)->value('parent_id');
        }

        return false;
    }

    /** @return list<int> */
    private function liveMembers(AssignmentRule $rule): array
    {
        $ordered = AssignmentMember::query()->where('rule_id', $rule->getKey())->orderBy('sort_order')->orderBy('id')
            ->pluck('user_id')->map(fn ($id) => (int) $id)->all();
        if ($ordered === []) {
            return [];
        }
        $live = User::query()->whereIn('id', $ordered)->where('is_active', true)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return array_values(array_filter($ordered, fn (int $id) => in_array($id, $live, true)));
    }

    /** @param list<int> $members */
    private function leastLoaded(array $members): int
    {
        $open = Lead::query()->whereIn('owner_user_id', $members)
            ->whereIn('status', [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED])
            ->groupBy('owner_user_id')->reorder()
            ->pluck(DB::raw('COUNT(*)'), 'owner_user_id')->all();
        $best = $members[0];
        foreach ($members as $m) {
            if (($open[$m] ?? 0) < ($open[$best] ?? 0)) {
                $best = $m;
            }
        }

        return $best;
    }
}
