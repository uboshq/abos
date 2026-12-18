<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\LeadChanceRow;
use App\Modules\Crm\Models\LeadModel;
use App\Modules\Sales\Models\Lead;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ লিড কেনার কতটা কাছাকাছি — কোম্পানির নিজের জেতা (converted) আর হারা (lost) লিড থেকে শেখা
 *   (CRM ফাঁক-তালিকা: predictive lead scoring; Salesforce Einstein / HubSpot predictive score-এর মতো, ১৮ ডিসেম্বর ২০২৬)।
 *
 * ⓘ পদ্ধতি সরল আর ব্যাখ্যা করা যায়: naive Bayes — প্রতিটা চিহ্নের (উৎস, ইমেইল আছে কি না, বাজেট, সিদ্ধান্তদাতা, দরকার,
 *   কত দিনে কিনবে, আশার অঙ্ক) জেতা-হারার অনুপাতের লগ, +১ মসৃণ; শুরুর ভার = জেতা/হারার অনুপাত। কোনো বাইরের AI নেই,
 *   কোনো তথ্য বাইরে যায় না।
 * ⓘ হাতে-বসানো নিয়মের স্কোর ([[LeadScoring]]) যেমন ছিল তেমনই থাকে — এটা তার পাশে আলাদা একটা সংখ্যা (০–১০০%)।
 * ⛔ ইতিহাস কম হলে (জেতা বা হারা ৫টার কম, গত ৩৬৫ দিনে) কোনো সংখ্যা নয় — আন্দাজকে "শেখা" বলা মিথ্যা হত।
 */
final class LeadChance
{
    public const MIN_EACH = 5;

    public const DAYS = 365;

    /** @return array<string, string> চিহ্ন => মান */
    public static function features(Lead $lead): array
    {
        $tri = fn ($v) => $v === null ? 'unknown' : ((bool) $v ? 'yes' : 'no');
        $days = $lead->buying_within_days;
        /* ⓘ টাকা bcmath-এ — কেবল কোন থাকে পড়ে সেটা দেখা */
        $value = $lead->expected_value !== null ? \App\Core\Support\Money::of($lead->expected_value) : null;

        return [
            'source' => (string) ($lead->source ?: 'other'),
            'email' => filled($lead->email) ? 'yes' : 'no',
            'phone' => filled($lead->phone) ? 'yes' : 'no',
            'budget' => $tri($lead->has_budget),
            'decision' => $tri($lead->is_decision_maker),
            'need' => $tri($lead->has_need),
            'within' => $days === null ? 'unknown' : ($days <= 30 ? '0-30' : ($days <= 90 ? '31-90' : '90+')),
            'value' => $value === null || bccomp($value, '0', 4) <= 0 ? 'none' : (bccomp($value, '50000', 4) < 0 ? 'small' : (bccomp($value, '500000', 4) < 0 ? 'mid' : 'large')),
        ];
    }

    /** ⭐ রাতের ঘড়ি: শেখা, তারপর খোলা লিডের সম্ভাবনা। ফেরত: কয়টা লিডে সংখ্যা বসল */
    public function run(int $companyId, ?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $model = $this->train($companyId, $now);

        return $this->scoreOpen($companyId, $model, $now);
    }

    /** @return array{won: int, lost: int, weights: ?array<string, mixed>} */
    public function train(int $companyId, CarbonImmutable $now): array
    {
        $since = $now->subDays(self::DAYS);
        $closed = Lead::query()->withoutGlobalScopes()->where('company_id', $companyId)
            ->whereIn('status', [Lead::CONVERTED, Lead::LOST])
            ->get(['id', 'status', 'source', 'email', 'phone', 'has_budget', 'is_decision_maker', 'has_need', 'buying_within_days', 'expected_value', 'converted_at', 'updated_at']);

        /* ⛔ বন্ধ হওয়ার দিন ধরে বাছা, updated_at নয় (abos-64): জেতা = converted_at; হারা = অডিটে "lost" হওয়ার শেষ দিন,
           অডিট না থাকলে updated_at */
        $lostOn = $this->lostDates($companyId, $closed->where('status', Lead::LOST)->pluck('id')->all());
        $closed = $closed->filter(function (Lead $lead) use ($since, $lostOn) {
            $on = $lead->status === Lead::CONVERTED ? ($lead->converted_at ?? $lead->updated_at) : ($lostOn[$lead->id] ?? $lead->updated_at);

            return $on !== null && CarbonImmutable::parse((string) $on)->greaterThanOrEqualTo($since);
        })->values();

        $won = $closed->where('status', Lead::CONVERTED)->count();
        $lost = $closed->count() - $won;
        $weights = null;

        if ($won >= self::MIN_EACH && $lost >= self::MIN_EACH) {
            $counts = [];
            foreach ($closed as $lead) {
                $side = $lead->status === Lead::CONVERTED ? 'w' : 'l';
                foreach (self::features($lead) as $f => $v) {
                    /* ⛔ "জানা নেই"-তে ভার নয় — জেতা লিডে ঘর পরে ভরা হয়, তাই ফাঁকা ঘর নিজেই "হারা"-র চিহ্ন হয়ে যেত (abos-64) */
                    if ($v === 'unknown') {
                        continue;
                    }
                    $counts[$f][$v][$side] = ($counts[$f][$v][$side] ?? 0) + 1;
                }
            }

            $weights = ['prior' => log($won / $lost), 'features' => []];
            foreach ($counts as $f => $values) {
                $k = max(2, count($values));
                foreach ($values as $v => $c) {
                    $weights['features'][$f][$v] = round(log((($c['w'] ?? 0) + 1) / ($won + $k)) - log((($c['l'] ?? 0) + 1) / ($lost + $k)), 4);
                }
            }
        }

        /* ⓘ upsert — মডেলের ঘটনা ছাড়া, তাই প্রতি রাতের নতুন অঙ্ক অডিটে ভিড় করে না */
        LeadModel::query()->withoutGlobalScopes()->upsert([[
            'company_id' => $companyId, 'won' => $won, 'lost' => $lost,
            'weights' => $weights === null ? null : json_encode($weights),
            'trained_at' => $now, 'created_at' => $now, 'updated_at' => $now,
        ]], ['company_id'], ['won', 'lost', 'weights', 'trained_at', 'updated_at']);

        return ['won' => $won, 'lost' => $lost, 'weights' => $weights];
    }

    /**
     * একটা লিডের সম্ভাবনা আর কেন — ওজন না থাকলে null।
     *
     * @param  array<string, mixed>|null  $weights
     * @return array{chance: int, reasons: list<array{feature: string, value: string, pull: float}>}|null
     */
    public static function chance(Lead $lead, ?array $weights): ?array
    {
        if ($weights === null || ! isset($weights['prior'])) {
            return null;
        }

        $logit = self::weight($weights['prior']);
        $pulls = [];
        foreach (self::features($lead) as $f => $v) {
            if ($v === 'unknown') {
                continue;
            }
            $w = self::weight($weights['features'][$f][$v] ?? 0);
            $logit += $w;
            if (abs($w) >= 0.05) {
                $pulls[] = ['feature' => $f, 'value' => $v, 'pull' => round($w, 2)];
            }
        }
        usort($pulls, fn ($a, $b) => abs($b['pull']) <=> abs($a['pull']));
        $chance = (int) round(100 / (1 + exp(-$logit)));

        return ['chance' => max(0, min(100, $chance)), 'reasons' => array_slice($pulls, 0, 3)];
    }

    /** ⓘ শেখা ওজন (log-odds) — JSON থেকে int বা float আসে, টাকা নয়; অন্য কিছু হলে শূন্য */
    private static function weight(mixed $v): int|float
    {
        return is_int($v) || is_float($v) ? $v : 0;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string> লিড => অডিটে status "lost" হওয়ার শেষ সময়
     */
    private function lostDates(int $companyId, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('audit_field_changes as f')->join('audit_trails as t', 't.id', '=', 'f.audit_trail_id')
            ->where('t.company_id', $companyId)->where('t.auditable_type', (new Lead)->getMorphClass())
            ->whereIn('t.auditable_id', $ids)->where('f.field', 'status')->where('f.new_value', Lead::LOST)
            ->groupBy('t.auditable_id')->selectRaw('t.auditable_id as id, MAX(t.created_at) as at')
            ->pluck('at', 'id')->map(fn ($v) => (string) $v)->all();
    }

    /** @param array{won: int, lost: int, weights: ?array<string, mixed>} $model */
    private function scoreOpen(int $companyId, array $model, CarbonImmutable $now): int
    {
        if ($model['weights'] === null) {
            /* ⓘ ইতিহাস কম — পুরনো সংখ্যা রাখা মিথ্যা হত */
            LeadChanceRow::query()->withoutGlobalScopes()->where('company_id', $companyId)->delete();

            return 0;
        }

        $n = 0;
        Lead::query()->withoutGlobalScopes()->where('company_id', $companyId)
            ->whereIn('status', [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED])
            ->orderBy('id')->chunkById(500, function ($leads) use ($companyId, $model, $now, &$n): void {
                $rows = [];
                foreach ($leads as $lead) {
                    $c = self::chance($lead, $model['weights']);
                    $rows[] = ['company_id' => $companyId, 'lead_id' => $lead->id, 'chance' => $c['chance'],
                        'reasons' => json_encode($c['reasons']), 'scored_at' => $now, 'created_at' => $now, 'updated_at' => $now];
                }
                LeadChanceRow::query()->withoutGlobalScopes()->upsert($rows, ['lead_id'], ['chance', 'reasons', 'scored_at', 'updated_at']);
                $n += count($rows);
            });

        /* ⓘ বন্ধ হয়ে যাওয়া লিডের পুরনো সংখ্যা সরে যায় */
        LeadChanceRow::query()->withoutGlobalScopes()->where('company_id', $companyId)
            ->whereNotIn('lead_id', Lead::query()->withoutGlobalScopes()->where('company_id', $companyId)
                ->whereIn('status', [Lead::NEW, Lead::CONTACTED, Lead::QUALIFIED])->select('id'))->delete();

        return $n;
    }
}
