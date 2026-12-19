<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Contracts\DealStageGate;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\StageMove;
use App\Modules\Crm\Models\StageRule;
use App\Modules\MasterData\Models\OpportunityStage;
use App\Modules\Sales\Models\Opportunity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ১ (২০ ডিসেম্বর ২০২৬) — ডিলের ধাপের শর্ত, ধাপ বদলের খাতা, হার-জিতের হিসাব।
 *
 * - শর্ত: কোম্পানি ঠিক করে কোন ধাপে ঢুকতে কোন ঘর ভরা চাই (SF Path / Zoho Blueprint / HubSpot-এর ধাপের জরুরি ঘর);
 *   বিক্রয়ের [[OpportunityService]] [[DealStageGate]] দিয়ে জিজ্ঞেস করে — বিক্রয় CRM-কে চেনে না।
 * - খাতা: প্রতিটা ধাপ বদল এক সারি; আগের ধাপে কত দিন ছিল তা বদলের সময়েই লেখা হয়।
 * - হার-জিত: সময়ের ভিতরে বন্ধ হওয়া সুযোগ, হারের কারণ (লেখা মিলিয়ে), আর ধাপে গড় দিন — দেখার দেয়াল মেনে।
 */
final class StageGates implements DealStageGate
{
    /** যে ঘরগুলো শর্ত হতে পারে — ঘর => লেবেলের চাবি। */
    public const FIELDS = [
        'customer_id' => 'crm::stage.field.customer_id',
        'salesperson_user_id' => 'crm::stage.field.salesperson_user_id',
        'expected_close_date' => 'crm::stage.field.expected_close_date',
        'competitor' => 'crm::stage.field.competitor',
        'remarks' => 'crm::stage.field.remarks',
    ];

    public function refusals(int $stageId, array $values): array
    {
        $fields = StageRule::query()->where('company_id', CompanyContext::id())
            ->where('stage_id', $stageId)->pluck('field');

        $refusals = [];

        foreach ($fields as $field) {
            if (! isset(self::FIELDS[$field])) {
                continue;
            }

            $value = $values[$field] ?? null;

            if (blank(is_string($value) ? trim($value) : $value)) {
                $refusals[$field] = __('crm::stage.needed', ['field' => __(self::FIELDS[$field])]);
            }
        }

        return $refusals;
    }

    public function moved(int $opportunityId, ?int $fromStageId, int $toStageId, int $userId): void
    {
        $companyId = (int) CompanyContext::id();
        $now = CarbonImmutable::now();
        $days = null;

        if ($fromStageId !== null) {
            // ⓘ আগের ধাপে ঢোকার সময় — খাতার শেষ সারি; খাতার আগের সুযোগ হলে সুযোগ লেখার দিন
            $since = StageMove::query()->where('company_id', $companyId)->where('opportunity_id', $opportunityId)
                ->latest('moved_at')->latest('id')->value('moved_at')
                ?? DB::table('sal_opportunities')->where('company_id', $companyId)->where('id', $opportunityId)->value('created_at');

            $days = $since !== null ? max(0, (int) CarbonImmutable::parse($since)->diffInDays($now)) : null;
        }

        StageMove::create([
            'company_id' => $companyId,
            'opportunity_id' => $opportunityId,
            'from_stage_id' => $fromStageId,
            'to_stage_id' => $toStageId,
            'moved_by' => $userId ?: null,
            'moved_at' => $now,
            'days_in_from' => $days,
        ]);
    }

    /** @return Collection<int, Collection<int, string>> ধাপ => ঘরগুলো */
    public function rules(): Collection
    {
        return StageRule::query()->where('company_id', CompanyContext::id())->get()
            ->groupBy('stage_id')->map(fn ($rows) => $rows->pluck('field'));
    }

    /**
     * এক ধাপের শর্ত পুরোটা বদলায়।
     *
     * @param  list<string>  $fields
     */
    public function setRules(int $stageId, array $fields): void
    {
        $companyId = (int) CompanyContext::id();
        $fields = array_values(array_intersect(array_keys(self::FIELDS), $fields));

        DB::transaction(function () use ($companyId, $stageId, $fields) {
            StageRule::query()->where('company_id', $companyId)->where('stage_id', $stageId)
                ->whereNotIn('field', $fields === [] ? [''] : $fields)->get()->each->delete();

            foreach ($fields as $field) {
                StageRule::query()->firstOrCreate(['company_id' => $companyId, 'stage_id' => $stageId, 'field' => $field]);
            }
        });
    }

    /**
     * হার-জিত — $from থেকে $to (দুই দিনই ধরে) বন্ধ হওয়া সুযোগ, দেখার দেয়ালের ভিতরে।
     *
     * @return array{won: int, won_value: string, lost: int, lost_value: string, rate: ?int,
     *               reasons: list<array{reason: string, count: int, value: string}>,
     *               stages: list<array{stage: string, moves: int, days: string}>}
     */
    public function winLoss(User $user, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $closed = Opportunity::query()->visibleTo($user)
            ->whereNotNull('closed_at')
            ->whereBetween('closed_at', [$from->startOfDay(), $to->endOfDay()])
            ->with('stage')
            ->get(['id', 'stage_id', 'estimated_value', 'lost_reason', 'closed_at']);

        $won = $closed->filter(fn ($o) => (bool) $o->stage?->is_won);
        $lost = $closed->filter(fn ($o) => (bool) $o->stage?->is_lost);
        $sum = fn (Collection $rows) => $rows->reduce(fn (string $t, $o) => bcadd($t, (string) $o->estimated_value, 4), '0');
        $decided = $won->count() + $lost->count();

        $reasons = $lost
            ->groupBy(fn ($o) => mb_strtolower(trim((string) $o->lost_reason)) ?: '-')
            ->map(fn (Collection $rows) => [
                'reason' => trim((string) $rows->first()->lost_reason) ?: '-',
                'count' => $rows->count(),
                'value' => $sum($rows),
            ])
            ->sortByDesc('count')->values()->all();

        // ⓘ ধাপে গড় দিন — সময়ের ভিতরে যে বদলগুলো হল, দেখার দেয়ালের সুযোগেরই
        $visible = Opportunity::query()->visibleTo($user)->select('id');
        $stages = StageMove::query()->where('company_id', CompanyContext::id())
            ->whereNotNull('from_stage_id')->whereNotNull('days_in_from')
            ->whereIn('opportunity_id', $visible)
            ->whereBetween('moved_at', [$from->startOfDay(), $to->endOfDay()])
            ->selectRaw('from_stage_id, COUNT(*) as moves, AVG(days_in_from) as days')
            ->groupBy('from_stage_id')->get();

        $names = OpportunityStage::query()->withTrashed()->whereKey($stages->pluck('from_stage_id'))
            ->orderBy('sort_order')->get()->keyBy('id');

        return [
            'won' => $won->count(),
            'won_value' => $sum($won),
            'lost' => $lost->count(),
            'lost_value' => $sum($lost),
            'rate' => $decided > 0 ? (int) round($won->count() * 100 / $decided) : null,
            'reasons' => $reasons,
            'stages' => $stages
                ->sortBy(fn ($r) => $names[$r->from_stage_id]->sort_order ?? 0)
                ->map(fn ($r) => [
                    'stage' => ($names[$r->from_stage_id] ?? null)?->name_bn ?: (($names[$r->from_stage_id] ?? null)?->name_en ?? '-'),
                    'moves' => (int) $r->moves,
                    'days' => \App\Core\Support\Money::round($r->days, 1),
                ])->values()->all(),
        ];
    }

    /** @return Collection<int, StageMove> এক সুযোগের ধাপের ইতিহাস, নতুনটা আগে */
    public function historyOf(int $opportunityId): Collection
    {
        return StageMove::query()->where('company_id', CompanyContext::id())->where('opportunity_id', $opportunityId)
            ->with(['fromStage', 'toStage'])->latest('moved_at')->latest('id')->get();
    }
}
