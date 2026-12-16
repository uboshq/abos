<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\ForecastCall;
use App\Modules\Crm\Models\ForecastCategory;
use App\Modules\Crm\Models\ForecastFinal;
use App\Modules\Crm\Models\ForecastSnapshotLine;
use App\Modules\Crm\Models\OpportunitySplit;
use App\Modules\Sales\Models\Opportunity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * CRM C6 — বিক্রির পূর্বাভাস (NEXUS CrmForecast থেকে, nexus-kit/crm):
 *
 * - শ্রেণি: কোম্পানি ধাপে ধাপে লিখে দেয়; না লিখলে — জেতা ধাপ "won", হারা "omitted", সম্ভাবনা ≥৯০% "commit",
 *   ≥৫০% "best_case", বাকি "pipeline"।
 * - কার কত: সুযোগের ভাগ (C2-এর split) থাকলে ভাগমতো, না থাকলে পুরোটা বিক্রয়কর্মীর।
 * - মাস: খোলা সুযোগ তার আশা-করা বন্ধের তারিখে, জেতা সুযোগ যেদিন বন্ধ হলো সেই মাসে।
 * - অনুমান (call): কর্মী নিজেরটা দেন; ম্যানেজার অন্যেরটা বদলালে কারণ লাগে। সব থাকে, সবশেষেরটা গোনা।
 * - রোজকার ছবি দিনে একবারই; মাসশেষের তালাও একবারই —
 *   চূড়ান্ত = ম্যানেজারের বদল ?? কর্মীর নিজের অনুমান ?? (জেতা + commit)।
 */
final class Forecasts
{
    public const CATEGORIES = ['pipeline', 'best_case', 'commit', 'omitted'];

    public function setCategory(int $companyId, int $stageId, string $category): void
    {
        $this->mustBe(in_array($category, self::CATEGORIES, true), "Unknown forecast category: {$category}");
        ForecastCategory::query()->updateOrCreate(['company_id' => $companyId, 'stage_id' => $stageId], ['category' => $category]);
    }

    /**
     * ⭐ এক মাসের পূর্বাভাস, জন প্রতি।
     *
     * @return array<int, array{won:float, commit:float, best_case:float, pipeline:float, weighted:float}>
     */
    public function month(int $companyId, CarbonImmutable $month): array
    {
        $out = [];
        foreach ($this->lines($companyId, $month->startOfMonth()) as $line) {
            $row = $out[$line['user_id']] ??= ['won' => 0.0, 'commit' => 0.0, 'best_case' => 0.0, 'pipeline' => 0.0, 'weighted' => 0.0];
            if ($line['category'] !== 'omitted') {
                $row[$line['category']] += $line['amount'];
                $row['weighted'] += $line['category'] === 'won' ? $line['amount'] : $line['weighted'];
            }
            $out[$line['user_id']] = array_map(fn (float $v) => round($v, 2), $row);
        }
        ksort($out);

        return $out;
    }

    public function call(int $companyId, CarbonImmutable $month, int $subjectUserId, float $amount, int $byUserId, ?string $reason = null, string $category = 'commit', ?CarbonImmutable $now = null): ForecastCall
    {
        $this->mustBe(in_array($category, ['commit', 'best_case'], true), 'A call is a commit or a best case.');
        $this->mustBe($amount >= 0, 'A forecast is not below zero.');
        $this->mustBe($subjectUserId === $byUserId || trim((string) $reason) !== '', 'Changing someone else\'s forecast needs a reason.');
        $month = $month->startOfMonth();
        $this->mustBe(! ForecastFinal::query()->where('company_id', $companyId)->whereDate('month', $month->toDateString())->exists(), 'This month is already locked.');

        return ForecastCall::query()->create([
            'company_id' => $companyId,
            'month' => $month->toDateString(),
            'subject_user_id' => $subjectUserId,
            'category' => $category,
            'amount' => round($amount, 2),
            'reason' => trim((string) $reason) !== '' ? trim((string) $reason) : null,
            'made_by_user_id' => $byUserId,
            'made_at' => $now ?? CarbonImmutable::now(),
        ]);
    }

    /** রোজকার ছবি — এ মাস আর পরের মাস; একই দিনে আবার ডাকলে নতুন কিছু লেখে না */
    public function snapshot(int $companyId, CarbonImmutable $today): int
    {
        $taken = $today->toDateString();
        if (ForecastSnapshotLine::query()->where('company_id', $companyId)->whereDate('taken_on', $taken)->exists()) {
            return 0;
        }
        $n = 0;
        DB::transaction(function () use ($companyId, $today, $taken, &$n) {
            foreach ([$today->startOfMonth(), $today->startOfMonth()->addMonth()] as $month) {
                foreach ($this->lines($companyId, $month) as $line) {
                    ForecastSnapshotLine::query()->create([
                        'company_id' => $companyId, 'taken_on' => $taken, 'opportunity_id' => $line['opportunity_id'],
                        'user_id' => $line['user_id'], 'close_month' => $month->toDateString(), 'category' => $line['category'],
                        'amount' => $line['amount'], 'weighted' => $line['weighted'],
                    ]);
                    $n++;
                }
            }
        });

        return $n;
    }

    /** মাসশেষে তালা — একবারই; ফেরত: কতজনের চূড়ান্ত লেখা হলো */
    public function lock(int $companyId, CarbonImmutable $month, ?CarbonImmutable $now = null): int
    {
        $month = $month->startOfMonth();
        if (ForecastFinal::query()->where('company_id', $companyId)->whereDate('month', $month->toDateString())->exists()) {
            return 0;
        }
        $figures = $this->month($companyId, $month);
        $calls = ForecastCall::query()->where('company_id', $companyId)->whereDate('month', $month->toDateString())
            ->where('category', 'commit')->orderBy('made_at')->orderBy('id')->get();
        $users = array_unique([...array_keys($figures), ...$calls->pluck('subject_user_id')->map(fn ($v) => (int) $v)->all()]);
        sort($users);

        DB::transaction(function () use ($companyId, $month, $figures, $calls, $users, $now) {
            foreach ($users as $userId) {
                $f = $figures[$userId] ?? ['won' => 0.0, 'commit' => 0.0];
                $mine = $calls->where('subject_user_id', $userId);
                $own = $mine->filter(fn ($c) => (int) $c->made_by_user_id === $userId)->last();
                $adjusted = $mine->filter(fn ($c) => (int) $c->made_by_user_id !== $userId)->last();
                $pipelineCommit = round($f['won'] + $f['commit'], 2);

                ForecastFinal::query()->create([
                    'company_id' => $companyId, 'month' => $month->toDateString(), 'user_id' => $userId,
                    'won' => $f['won'], 'pipeline_commit' => $pipelineCommit,
                    'own_call' => $own?->amount, 'adjusted' => $adjusted?->amount,
                    'final_amount' => $adjusted?->amount ?? $own?->amount ?? $pipelineCommit,
                    'locked_at' => $now ?? CarbonImmutable::now(),
                ]);
            }
        });

        return count($users);
    }

    /**
     * @return list<array{opportunity_id:int, user_id:int, category:string, amount:float, weighted:float}>
     */
    private function lines(int $companyId, CarbonImmutable $month): array
    {
        $from = $month->toDateString();
        $to = $month->endOfMonth()->toDateString();
        $categories = ForecastCategory::query()->where('company_id', $companyId)->pluck('category', 'stage_id');

        $opportunities = Opportunity::query()->withoutGlobalScopes()->with(['stage' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('company_id', $companyId)
            ->where(function ($q) use ($from, $to) {
                $q->where(fn ($o) => $o->whereNull('closed_at')->whereBetween('expected_close_date', [$from, $to]))
                    ->orWhere(fn ($w) => $w->whereNotNull('closed_at')->whereBetween('closed_at', [$from.' 00:00:00', $to.' 23:59:59']));
            })->orderBy('id')->get();

        $splits = OpportunitySplit::query()->whereIn('opportunity_id', $opportunities->pluck('id'))->get()->groupBy('opportunity_id');
        $lines = [];
        foreach ($opportunities as $opportunity) {
            $stage = $opportunity->stage;
            $category = match (true) {
                (bool) $stage?->is_won => 'won',
                (bool) $stage?->is_lost => 'omitted',
                $opportunity->closed_at !== null => 'omitted',
                isset($categories[$opportunity->stage_id]) => (string) $categories[$opportunity->stage_id],
                (int) $opportunity->probability >= 90 => 'commit',
                (int) $opportunity->probability >= 50 => 'best_case',
                default => 'pipeline',
            };
            $value = (float) $opportunity->estimated_value;
            $shares = isset($splits[$opportunity->id]) && $splits[$opportunity->id]->isNotEmpty()
                ? $splits[$opportunity->id]->mapWithKeys(fn ($s) => [(int) $s->user_id => (float) $s->share_pct])->all()
                : ($opportunity->salesperson_user_id !== null ? [(int) $opportunity->salesperson_user_id => 100.0] : []);

            foreach ($shares as $userId => $pct) {
                $amount = round($value * $pct / 100, 2);
                $lines[] = [
                    'opportunity_id' => (int) $opportunity->id,
                    'user_id' => $userId,
                    'category' => $category,
                    'amount' => $amount,
                    'weighted' => round($amount * (int) $opportunity->probability / 100, 2),
                ];
            }
        }

        return $lines;
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
