<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Modules\Sales\Models\TradeInDeduction;
use App\Modules\Sales\Models\TradeInGuide;
use App\Modules\Sales\Support\BuyBackChecks;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ পুরনো কেনার বাদের ছক আর দর (নমুনা v2 s4, অমিল ৭৭; CO, ১৯ ডিসেম্বর ২০২৬)।
 *
 * ⓘ দর = মডেল × গ্রেডের গাইড − যাচাইয়ের উত্তর ধরে বাদ। প্রতি প্রশ্নে একটাই বাদ — একাধিক নিয়ম মিললে সবচেয়ে বড়টা
 *   (ব্যাটারি ৬০%-এর নিচে হলে "৮০%-এর নিচে" আর "৬০%-এর নিচে" দুটোই মেলে, কাটা হয় একবার, বড়টা)। দর শূন্যের নিচে নয়।
 * ⛔ দর কষে সার্ভার — পর্দা কেবল দেখায় ([[PosController::buyQuote()]]); অনুমোদনের সীমাও এই দর ([[TradeInService::approvalReason()]])।
 */
final class TradeInDeductions
{
    /**
     * @param  array<string, mixed>  $answers  যাচাইয়ের উত্তর ([[BuyBackChecks::QUESTIONS]])
     * @return array{guide: string|null, lines: list<array{label: string, amount: string}>, offer: string|null}
     */
    public function quote(int $modelId, int $gradeId, array $answers): array
    {
        $guide = TradeInGuide::priceFor($modelId, $gradeId);
        $answers = self::answersOf($answers);

        $best = [];
        foreach (TradeInDeduction::query()->where('is_active', true)->orderBy('id')->get() as $rule) {
            if (! $rule->catches($answers)) {
                continue;
            }
            $now = $best[$rule->check_key] ?? null;
            if ($now === null || bccomp((string) $rule->amount, (string) $now->amount, 4) > 0) {
                $best[$rule->check_key] = $rule;
            }
        }

        // ⓘ প্রশ্নের ক্রমে, পর্দার যাচাইয়ের মতো
        $lines = [];
        $total = '0';
        foreach (array_keys(BuyBackChecks::QUESTIONS) as $key) {
            if (! isset($best[$key])) {
                continue;
            }
            $amount = bcadd((string) $best[$key]->amount, '0', 4);
            $lines[] = ['label' => $best[$key]->label(), 'amount' => $amount];
            $total = bcadd($total, $amount, 4);
        }

        $offer = null;
        if ($guide !== null) {
            $offer = bcsub($guide, $total, 4);
            if (bccomp($offer, '0', 4) < 0) {
                $offer = '0.0000';
            }
        }

        return ['guide' => $guide, 'lines' => $lines, 'offer' => $offer];
    }

    /**
     * ⭐ বদলের (s3) যাচাইয়ের উত্তর পুরনো কেনার ভাষায় — একই ছক দুই জায়গায় খাটে (CO, ১৯ ডিসেম্বর ২০২৬)।
     *
     * ⓘ বদলের পর্দায় ছয়টা প্রশ্ন: পর্দা/বডি/ক্যামেরা/চার্জিং "ঠিক · সমস্যা", ব্যাটারি %, বাক্স "সব আছে · শুধু বাক্স · নেই"।
     *   "সমস্যা" কোন মাত্রার তা বলা নেই, তাই হালকাটা ধরা হয়: পর্দা → দাগ, বডি → টোল, ক্যামেরা → সমস্যা, চার্জিং → পোর্টে সমস্যা।
     *   বাক্স: "শুধু বাক্স" → চার্জার নেই; "নেই" → বাক্স নেই আর চার্জার নেই।
     * ⓘ পুরনো কেনার উত্তর যেমন আছে তেমনই ফেরে (তাতে `charging` বা `issue` থাকে না, বাক্স হ্যাঁ/না)।
     *
     * @param  array<string, mixed>  $answers
     * @return array<string, mixed>
     */
    public static function answersOf(array $answers): array
    {
        $box = $answers['box'] ?? null;
        $swap = array_key_exists('charging', $answers) || in_array('issue', $answers, true) || in_array($box, ['full', 'box', 'none'], true);
        if (! $swap) {
            return $answers;
        }

        $out = [];
        foreach (['screen' => 'marks', 'body' => 'dent', 'camera' => 'fault', 'charging' => 'fault'] as $key => $bad) {
            $given = $answers[$key] ?? '';
            $to = $key === 'charging' ? 'ports' : $key;
            if ($given === 'issue') {
                $out[$to] = $bad;
            } elseif ($given === 'ok') {
                $out[$to] = 'ok';
            }
        }
        if (isset($answers['battery']) && $answers['battery'] !== '') {
            $out['battery'] = $answers['battery'];
        }
        if ($box === 'full') {
            $out += ['box' => 'yes', 'charger' => 'full'];
        } elseif ($box === 'box') {
            $out += ['box' => 'yes', 'charger' => 'none'];
        } elseif ($box === 'none') {
            $out += ['box' => 'no', 'charger' => 'none'];
        }

        return $out;
    }

    /**
     * ⓘ নিয়ম বসানো বা বদলানো — চেনা প্রশ্ন, সেই প্রশ্নের "খারাপ" উত্তর (প্রথমটা ঠিক, তাতে বাদ নয়), ব্যাটারিতে ১–১০০%।
     *
     * @param  array<string, mixed>  $data
     */
    public function save(array $data, ?TradeInDeduction $rule = null): TradeInDeduction
    {
        $fail = fn (string $field, string $key) => throw ValidationException::withMessages([$field => __('sales::trade_in.'.$key)]);

        $key = $rule?->check_key ?? (string) ($data['check_key'] ?? '');
        if (! array_key_exists($key, BuyBackChecks::QUESTIONS)) {
            $fail('check_key', 'ded_bad_check');
        }

        $answer = null;
        $below = null;
        if ($key === BuyBackChecks::BATTERY) {
            $below = $rule?->battery_below ?? (int) ($data['battery_below'] ?? 0);
            if ($below < 1 || $below > 100) {
                $fail('battery_below', 'ded_bad_pct');
            }
        } else {
            $answer = $rule?->answer ?? (string) ($data['answer'] ?? '');
            $bad = array_slice(BuyBackChecks::QUESTIONS[$key], 1);
            if (! in_array($answer, $bad, true)) {
                $fail('answer', 'ded_bad_answer');
            }
        }

        $amount = trim((string) ($data['amount'] ?? ''));
        if (! is_numeric($amount) || bccomp($amount, '0', 4) <= 0 || bccomp($amount, '999999999', 4) > 0) {
            $fail('amount', 'ded_bad_amount');
        }

        if ($rule === null) {
            $twin = TradeInDeduction::query()->where('check_key', $key)
                ->where(fn ($q) => $answer === null ? $q->whereNull('answer') : $q->where('answer', $answer))
                ->where(fn ($q) => $below === null ? $q->whereNull('battery_below') : $q->where('battery_below', $below))
                ->exists();
            if ($twin) {
                $fail('check_key', 'ded_twice');
            }
        }

        $rule ??= new TradeInDeduction(['check_key' => $key, 'answer' => $answer, 'battery_below' => $below, 'created_by' => auth()->id()]);
        $rule->fill([
            'amount' => bcadd($amount, '0', 4),
            'is_active' => array_key_exists('is_active', $data) ? filter_var($data['is_active'], FILTER_VALIDATE_BOOLEAN) : true,
        ])->save();

        return $rule;
    }
}
