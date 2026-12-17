<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Core\Services\NotificationService;
use App\Core\Support\CompanyContext;
use App\Models\User;
use App\Modules\Crm\Models\Activity;
use App\Modules\Crm\Models\DealAlert;
use App\Modules\Crm\Models\StageLimit;
use App\Modules\Crm\Models\StageMove;
use App\Modules\Sales\Models\Opportunity;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ CRM দ্বিতীয় ফাঁক ২ (২০ ডিসেম্বর ২০২৬) — পড়ে থাকা ডিলের সতর্কতা (HubSpot deal rotting, SF Kanban alert)।
 *
 * - ধাপে ঢোকার দিন = সুযোগের শেষ ধাপ বদল ([[StageGates]]-এর খাতা), খাতার আগের সুযোগে লেখার দিন।
 * - পড়ে থাকা: ধাপের সীমা (stale_days > 0) পেরোলে। পরের কাজ নেই: ধাপ চাইলে আর সুযোগের কোনো খোলা কাজ (Activity) না থাকলে।
 * - জানানো: বিক্রয়কর্মী (না থাকলে যিনি লিখেছিলেন) — ঘণ্টায়; একই ডিল একই কারণে সাত দিনে একবারই, ধাপ বদলালে আবার শুরু।
 * - তালিকা: দেখার দেয়াল মেনে — যিনি যে সুযোগ দেখেন কেবল সেগুলো।
 */
final class DealAlerts
{
    /** একই কারণে আবার জানানোর আগে কত দিন। */
    public const REMIND_EVERY_DAYS = 7;

    /** এক কোম্পানিতে এক দিনে সর্বোচ্চ কয়টা খোলা ডিল দেখা হয় — ভারী রাত আটকাতে। */
    private const MAX_DEALS = 5000;

    public function __construct(private readonly NotificationService $notifications) {}

    /** @return Collection<int, StageLimit> ধাপ => সীমা */
    public function limits(): Collection
    {
        return StageLimit::query()->where('company_id', CompanyContext::id())->get()->keyBy('stage_id');
    }

    public function setLimit(int $stageId, int $staleDays, bool $needsNextStep): void
    {
        $companyId = (int) CompanyContext::id();
        $staleDays = max(0, min(999, $staleDays));

        if ($staleDays === 0 && ! $needsNextStep) {
            StageLimit::query()->where('company_id', $companyId)->where('stage_id', $stageId)->get()->each->delete();

            return;
        }

        StageLimit::query()->updateOrCreate(
            ['company_id' => $companyId, 'stage_id' => $stageId],
            ['stale_days' => $staleDays, 'needs_next_step' => $needsNextStep],
        );
    }

    /**
     * খোলা ডিলগুলোর এখনকার অবস্থা — যেগুলো আটকে আছে কেবল সেগুলো।
     *
     * @param  Builder<Opportunity>  $deals
     * @return Collection<int, array{deal: Opportunity, days: int, stale: bool, no_next_step: bool}>
     */
    public function stuck(Builder $deals, ?CarbonImmutable $now = null): Collection
    {
        $now ??= CarbonImmutable::now();
        $limits = $this->limits();

        if ($limits->isEmpty()) {
            return collect();
        }

        $open = (clone $deals)->whereNull('closed_at')->whereIn('stage_id', $limits->keys())
            ->with(['stage', 'salesperson'])->orderBy('id')->limit(self::MAX_DEALS)->get();

        if ($open->isEmpty()) {
            return collect();
        }

        $ids = $open->pluck('id');
        $entered = StageMove::query()->where('company_id', CompanyContext::id())->whereIn('opportunity_id', $ids)
            ->groupBy('opportunity_id')->selectRaw('opportunity_id, MAX(moved_at) as at')->pluck('at', 'opportunity_id');
        $withNext = Activity::query()->where('company_id', CompanyContext::id())->whereIn('opportunity_id', $ids)
            ->where('status', 'open')->distinct()->pluck('opportunity_id')->flip();

        return $open->map(function (Opportunity $deal) use ($limits, $entered, $withNext, $now) {
            $limit = $limits[$deal->stage_id];
            $since = CarbonImmutable::parse($entered[$deal->id] ?? $deal->created_at);
            $days = max(0, (int) $since->startOfDay()->diffInDays($now->startOfDay()));

            return [
                'deal' => $deal,
                'days' => $days,
                'stale' => $limit->stale_days > 0 && $days >= $limit->stale_days,
                'no_next_step' => $limit->needs_next_step && ! $withNext->has($deal->id),
            ];
        })->filter(fn ($row) => $row['stale'] || $row['no_next_step'])->values();
    }

    /** এক সুযোগের অবস্থা — আটকে না থাকলে null (সুযোগের পাতার প্যানেল)। */
    public function stateOf(Opportunity $deal): ?array
    {
        return $this->stuck(Opportunity::query()->whereKey($deal->id))->first();
    }

    /** @return int কয়টা খবর গেল — রোজ রাতের ঘড়ি ডাকে */
    public function alert(int $companyId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $told = 0;

        foreach ($this->stuck(Opportunity::query()->where('company_id', $companyId), $now) as $row) {
            $deal = $row['deal'];

            foreach ([DealAlert::STALE, DealAlert::NO_NEXT_STEP] as $reason) {
                if (! $row[$reason]) {
                    continue;
                }

                // ⓘ একই ধাপে একই কারণে সাত দিনে একবার — ধাপ বদলালে নতুন করে
                $recent = DealAlert::query()->where('company_id', $companyId)->where('opportunity_id', $deal->id)
                    ->where('reason', $reason)->where('stage_id', $deal->stage_id)
                    ->whereDate('alerted_on', '>', $now->subDays(self::REMIND_EVERY_DAYS)->toDateString())->exists();

                if ($recent) {
                    continue;
                }

                $userId = (int) ($deal->salesperson_user_id ?? $deal->created_by ?? 0);

                DB::transaction(function () use ($companyId, $deal, $reason, $row, $userId, $now) {
                    DealAlert::create([
                        'company_id' => $companyId,
                        'opportunity_id' => $deal->id,
                        'stage_id' => $deal->stage_id,
                        'reason' => $reason,
                        'days' => $row['days'],
                        'told_user_id' => $userId ?: null,
                        'alerted_on' => $now->toDateString(),
                    ]);

                    if ($userId > 0) {
                        $stage = $deal->stage ? ($deal->stage->name_bn ?: $deal->stage->name_en) : '';
                        $this->notifications->send(
                            $userId,
                            'crm.deal_stale',
                            __('crm::alert.notice_title.'.$reason, ['deal' => $deal->document_no.' · '.$deal->title]),
                            __('crm::alert.notice_body', ['stage' => $stage, 'days' => $row['days']]),
                            route('sales.opportunity.show', $deal->id),
                            evenToSelf: true,
                            key: 'crm.deal_stale:'.$deal->id.':'.$reason.':'.$now->toDateString(),
                            about: $deal,
                        );
                    }
                });

                $told++;
            }
        }

        return $told;
    }

    /** @return Builder<Opportunity> যিনি দেখছেন তাঁর দেখার দেয়ালের ভিতরের সুযোগ */
    public function visibleTo(User $user): Builder
    {
        return Opportunity::query()->visibleTo($user);
    }
}
