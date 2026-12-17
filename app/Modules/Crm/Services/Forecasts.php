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

    /** ধাপের শ্রেণি মুছে দেওয়া — আবার সম্ভাবনা ধরে নিজে থেকে */
    public function clearCategory(int $companyId, int $stageId): void
    {
        ForecastCategory::query()->where('company_id', $companyId)->where('stage_id', $stageId)->delete();
    }

    public function isLocked(int $companyId, CarbonImmutable $month): bool
    {
        return ForecastFinal::query()->where('company_id', $companyId)->whereDate('month', $month->startOfMonth()->toDateString())->exists();
    }

    /**
     * ⭐ এক মাসের পূর্বাভাস, জন প্রতি।
     *
     * @return array<int, array{won:float, commit:float, best_case:float, pipeline:float, weighted:float}>
     */
    public function month(int $companyId, CarbonImmutable $month): array
    {
        /* ⓘ পয়সায় যোগ (পূর্ণসংখ্যা) — টাকায় ফেরে কেবল শেষে; float-এ যোগ করলে পয়সা হারাত */
        $paisa = [];
        foreach ($this->lines($companyId, $month->startOfMonth()) as $line) {
            $row = $paisa[$line['user_id']] ??= ['won' => 0, 'commit' => 0, 'best_case' => 0, 'pipeline' => 0, 'weighted' => 0];
            if ($line['category'] !== 'omitted') {
                $row[$line['category']] += $line['amount'];
                $row['weighted'] += $line['category'] === 'won' ? $line['amount'] : $line['weighted'];
            }
            $paisa[$line['user_id']] = $row;
        }
        ksort($paisa);

        return array_map(fn (array $row) => array_map(fn (int $p) => $p / 100.0, $row), $paisa);
    }

    public function call(int $companyId, CarbonImmutable $month, int $subjectUserId, int|string $amount, int $byUserId, ?string $reason = null, string $category = 'commit', ?CarbonImmutable $now = null): ForecastCall
    {
        $this->mustBe(in_array($category, ['commit', 'best_case'], true), 'A call is a commit or a best case.');
        $amount = \App\Core\Support\Money::of($amount);
        $this->mustBe(bccomp($amount, '0', 4) >= 0, 'A forecast is not below zero.');
        $this->mustBe($subjectUserId === $byUserId || trim((string) $reason) !== '', 'Changing someone else\'s forecast needs a reason.');
        $month = $month->startOfMonth();
        $this->mustBe(! ForecastFinal::query()->where('company_id', $companyId)->whereDate('month', $month->toDateString())->exists(), 'This month is already locked.');

        return ForecastCall::query()->create([
            'company_id' => $companyId,
            'month' => $month->toDateString(),
            'subject_user_id' => $subjectUserId,
            'category' => $category,
            'amount' => \App\Core\Support\Money::round($amount, 2),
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
                        'amount' => self::taka($line['amount']), 'weighted' => self::taka($line['weighted']),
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
                $f = $figures[$userId] ?? ['won' => 0, 'commit' => 0];
                $mine = $calls->where('subject_user_id', $userId);
                $own = $mine->filter(fn ($c) => (int) $c->made_by_user_id === $userId)->last();
                $adjusted = $mine->filter(fn ($c) => (int) $c->made_by_user_id !== $userId)->last();
                $pipelineCommit = self::taka((int) round($f['won'] * 100) + (int) round($f['commit'] * 100));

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
     * ⓘ amount আর weighted পয়সায় (পূর্ণসংখ্যা)। ভাগ মেঝে ধরে, বাকি পয়সা প্রথম ভাগগুলোয় এক এক করে — ভাগের যোগফল সবসময়
     *   (মূল্য × মোট ভাগ%)-এর সমান, এক পয়সাও বেশি-কম নয় (আগে float-এ round করায় ভাগের যোগ মূল্য ছাড়াত বা কম হত)।
     *
     * @return list<array{opportunity_id:int, user_id:int, category:string, amount:int, weighted:int}>
     */
    private function lines(int $companyId, CarbonImmutable $month): array
    {
        [$opportunities, $categories, $splits] = $this->dealsOf($companyId, $month);
        $lines = [];
        foreach ($opportunities as $opportunity) {
            $category = $this->categoryOf($opportunity, $categories);
            $value = (int) bcadd(bcmul((string) ($opportunity->estimated_value ?? '0'), '100', 4), '0.5', 0);
            $parts = \App\Modules\Crm\Support\PaisaSplit::of($value, $this->sharesOf($opportunity, $splits));

            foreach ($parts as $userId => $amount) {
                $lines[] = [
                    'opportunity_id' => (int) $opportunity->id,
                    'user_id' => $userId,
                    'category' => $category,
                    'amount' => $amount,
                    'weighted' => intdiv($amount * (int) $opportunity->probability + 50, 100),
                ];
            }
        }

        return $lines;
    }

    /**
     * ⭐ CRM দ্বিতীয় ফাঁক ৮ — পণ্য ধরে পূর্বাভাস (SF Opportunity Products-এর রিপোর্ট): মাসের একই সুযোগ, একই শ্রেণি,
     * তবে টাকা সুযোগের পণ্য-সারি ধরে (sal_opportunity_lines)। সারি না থাকলে পুরো আনুমানিক মূল্য "পণ্য নেই" ঘরে (product_id 0)।
     * $userId দিলে কেবল তাঁর ভাগ (split বা বিক্রয়কর্মী) — month()-এর সঙ্গে মেলে।
     *
     * ⓘ পয়সায় (পূর্ণসংখ্যা) যোগ, টাকায় ফেরে শেষে; হারা সুযোগ গোনে না।
     *
     * @return array<int, array{qty: float, won: float, commit: float, best_case: float, pipeline: float, weighted: float, deals: int}>
     */
    public function byProduct(int $companyId, CarbonImmutable $month, ?int $userId = null): array
    {
        [$opportunities, $categories, $splits] = $this->dealsOf($companyId, $month->startOfMonth());
        $opportunities->load('lines');
        $rows = [];
        $deals = [];
        foreach ($opportunities as $opportunity) {
            $category = $this->categoryOf($opportunity, $categories);
            if ($category === 'omitted') {
                continue;
            }
            /* ⓘ সবার ছবিতে পুরো সুযোগ (বিক্রয়কর্মী না থাকলেও); একজনের ছবিতে কেবল তাঁর ভাগ */
            $bps = $userId === null ? 10000 : ($this->sharesOf($opportunity, $splits)[$userId] ?? 0);
            if ($bps <= 0) {
                continue;
            }
            $items = $opportunity->lines->isNotEmpty()
                ? $opportunity->lines->map(fn ($l) => [(int) $l->product_id, (string) $l->qty, (string) $l->value])->all()
                : [[0, '0', (string) ($opportunity->estimated_value ?? '0')]];

            foreach ($items as [$productId, $qty, $value]) {
                $amount = intdiv((int) bcadd(bcmul($value, '100', 4), '0.5', 0) * $bps + 5000, 10000);
                $row = $rows[$productId] ??= ['qty' => 0, 'won' => 0, 'commit' => 0, 'best_case' => 0, 'pipeline' => 0, 'weighted' => 0];
                $row[$category] += $amount;
                $row['weighted'] += $category === 'won' ? $amount : intdiv($amount * (int) $opportunity->probability + 50, 100);
                /* ⓘ পরিমাণ ৪ দশমিকে, ভাগমতো */
                $row['qty'] += intdiv((int) bcmul($qty, '10000', 0) * $bps, 10000);
                $rows[$productId] = $row;
                $deals[$productId][(int) $opportunity->id] = true;
            }
        }

        $out = [];
        foreach ($rows as $productId => $row) {
            $money = array_map(fn (int $p) => $p / 100.0, array_diff_key($row, ['qty' => 0]));
            $out[$productId] = ['qty' => $row['qty'] / 10000.0, ...$money, 'deals' => count($deals[$productId])];
        }
        uasort($out, fn (array $a, array $b) => ($b['won'] + $b['weighted']) <=> ($a['won'] + $a['weighted']));

        return $out;
    }

    /** মাসের সুযোগ: খোলাগুলো আশা-করা বন্ধের তারিখে, বন্ধগুলো যেদিন বন্ধ হল */
    private function dealsOf(int $companyId, CarbonImmutable $month): array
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

        return [$opportunities, $categories, $splits];
    }

    private function categoryOf(Opportunity $opportunity, \Illuminate\Support\Collection $categories): string
    {
        $stage = $opportunity->stage;

        return match (true) {
            (bool) $stage?->is_won => 'won',
            (bool) $stage?->is_lost => 'omitted',
            $opportunity->closed_at !== null => 'omitted',
            isset($categories[$opportunity->stage_id]) => (string) $categories[$opportunity->stage_id],
            (int) $opportunity->probability >= 90 => 'commit',
            (int) $opportunity->probability >= 50 => 'best_case',
            default => 'pipeline',
        };
    }

    /**
     * ভাগ বেসিস-পয়েন্টে (১০০% = ১০০০০): split থাকলে সেটা, না থাকলে পুরোটা বিক্রয়কর্মীর
     *
     * @return array<int, int>
     */
    private function sharesOf(Opportunity $opportunity, \Illuminate\Support\Collection $splits): array
    {
        return isset($splits[$opportunity->id]) && $splits[$opportunity->id]->isNotEmpty()
            ? $splits[$opportunity->id]->mapWithKeys(fn ($s) => [(int) $s->user_id => (int) bcmul((string) $s->share_pct, '100', 0)])->all()
            : ($opportunity->salesperson_user_id !== null ? [(int) $opportunity->salesperson_user_id => 10000] : []);
    }

    /** পয়সা → টাকার লেখা, দুই ঘর */
    private static function taka(int $paisa): string
    {
        return bcdiv((string) $paisa, '100', 2);
    }

    private function mustBe(bool $ok, string $message): void
    {
        if (! $ok) {
            throw new InvalidArgumentException($message);
        }
    }
}
