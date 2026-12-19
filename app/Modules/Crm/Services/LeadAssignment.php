<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\PeopleOnLeave;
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
 *  - ⭐ পঞ্চম ফাঁক ৩৭ (Salesforce Omni-Channel capacity): আজ ছুটিতে থাকা সদস্য বাদ ([[PeopleOnLeave]] — HR বন্ধ থাকলে কেউ ছুটিতে নেই,
 *    বণ্টন ভাঙে না); হাতে খোলা লিড নিজের সীমায় (max_open) পৌঁছালে তিনিও বাদ — লিড পালার পরের জনের কাছে যায়; সবাই বাদ পড়লে পরের নিয়ম।
 *  - ⛔ শাখার দেয়াল (CO, মালিকের "শাখা আলাদা"): নিয়ম কোম্পানি-জোড়া, কিন্তু যে সদস্যের শাখার নাগালে লিডের শাখা নেই
 *    ([[DataScope::idsFor()]], BRANCH) তিনি বাদ। কেউ না থাকলে লিড আগের হাতে থাকে, আর কারণ [[$why]]-এ।
 */
final class LeadAssignment
{
    /** শেষ ডাকে কোনো নিয়ম বসাতে না পারার কারণ: no_rule | no_member_free | no_member_reaches_branch; বসালে null */
    public ?string $why = null;

    /** ⭐ লিডে মালিক বসায়; ফেরত দেয় কোনো নিয়ম বসাল কিনা। */
    public function place(Lead $lead): bool
    {
        $this->why = 'no_rule';

        return DB::transaction(function () use ($lead) {
            $rules = AssignmentRule::query()->where('is_active', true)->orderBy('sort_order')->orderBy('name')->get();
            foreach ($rules as $candidate) {
                if (! $this->matches($candidate, $lead)) {
                    continue;
                }
                $rule = AssignmentRule::query()->lockForUpdate()->find($candidate->getKey()) ?? $candidate;
                $live = $this->liveMembers($rule);
                $all = $this->reaching($live, $lead->branch_id !== null ? (int) $lead->branch_id : null);
                if ($all === [] && $live !== []) {
                    $this->why = 'no_member_reaches_branch';

                    continue;
                }
                $members = $this->free($rule, $all);
                if ($members === []) {
                    $this->why = $this->why === 'no_rule' ? 'no_member_free' : $this->why;

                    continue;
                }
                $this->why = null;
                $chosen = match ($rule->method) {
                    'round_robin' => self::nextInTurn($members, $this->lastAmong($all, $members, $rule->last_assigned_user_id)),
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
            $at = (int) DB::table('mdm_locations')->where('company_id', (int) $rule->company_id)->where('id', $at)->value('parent_id');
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

    /**
     * ⛔ যাঁর শাখার নাগালে লিডের শাখা আছে, কেবল তাঁরা (সীমা নেই = সব শাখা); লিডের শাখা না থাকলে সবাই
     *
     * @param  list<int>  $members
     * @return list<int>
     */
    private function reaching(array $members, ?int $branchId): array
    {
        if ($branchId === null) {
            return $members;
        }
        $scope = app(\App\Core\Services\DataScope::class);

        return array_values(array_filter($members, function (int $id) use ($scope, $branchId): bool {
            $reach = $scope->idsFor($id, \App\Models\UserDataScope::BRANCH);

            return $reach === null || in_array($branchId, $reach, true);
        }));
    }

    /**
     * ছুটিতে নেই আর সীমায় পৌঁছাননি এমন সদস্য, পালার ক্রমে
     *
     * @param  list<int>  $members
     * @return list<int>
     */
    private function free(AssignmentRule $rule, array $members): array
    {
        if ($members === []) {
            return [];
        }
        $away = array_flip(app(PeopleOnLeave::class)->onLeave($members, now()->toDateString()));
        $limits = AssignmentMember::query()->where('rule_id', $rule->getKey())->whereNotNull('max_open')
            ->pluck('max_open', 'user_id')->map(fn ($n) => (int) $n)->all();
        $open = $limits === [] ? [] : $this->openCounts(array_map('intval', array_keys($limits)));

        return array_values(array_filter($members, fn (int $id): bool => ! isset($away[$id])
            && (! isset($limits[$id]) || ($open[$id] ?? 0) < $limits[$id])));
    }

    /**
     * পালা ঠিক রাখা: শেষবার যিনি পেয়েছিলেন তিনি এখন বাদ পড়লে, পুরো পালায় তাঁর আগের দিকের সবচেয়ে কাছের যিনি আছেন তাঁকেই "শেষ" ধরা —
     * তাতে পরের জনই পান, পালা লাফায় না।
     *
     * @param  list<int>  $all
     * @param  list<int>  $free
     */
    private function lastAmong(array $all, array $free, ?int $last): ?int
    {
        if ($last === null || in_array($last, $free, true)) {
            return $last;
        }
        $at = array_search($last, $all, true);
        if ($at === false) {
            return null;
        }
        for ($i = 1; $i < count($all); $i++) {
            $before = $all[($at - $i + count($all)) % count($all)];
            if (in_array($before, $free, true)) {
                return $before;
            }
        }

        return null;
    }

    /**
     * @param  list<int>  $members
     * @return array<int, int>
     */
    private function openCounts(array $members): array
    {
        return Lead::query()->whereIn('owner_user_id', $members)
            ->whereIn('status', [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED])
            ->groupBy('owner_user_id')->reorder()
            ->pluck(DB::raw('COUNT(*)'), 'owner_user_id')->map(fn ($n) => (int) $n)->all();
    }

    /** @param list<int> $members */
    private function leastLoaded(array $members): int
    {
        $open = $this->openCounts($members);
        $best = $members[0];
        foreach ($members as $m) {
            if (($open[$m] ?? 0) < ($open[$best] ?? 0)) {
                $best = $m;
            }
        }

        return $best;
    }
}
