<?php

declare(strict_types=1);

namespace App\Modules\Crm\Services;

use App\Modules\Crm\Models\ScoreRule;
use App\Modules\Sales\Models\Lead;

/**
 * লিডের স্কোর (CRM ধাপ C2; NEXUS CrmLeadService::scoreParts)।
 *
 * ⭐ স্কোর = লিড যে যে চালু নিয়ম পূরণ করে, তাদের পয়েন্টের যোগ। নিয়ম কোম্পানির নিজের ([[ScoreRule]]); এখানে শুধু
 * জানা আছে কোন কোড কী মানে। অচেনা কোড কিছুই মেলায় না (শূন্য), তাই ভুল কোড স্কোর ফোলায় না।
 */
final class LeadScoring
{
    /** @return list<array{code: string, points: int}> */
    public function parts(Lead $lead): array
    {
        $parts = [];
        foreach (ScoreRule::query()->where('is_active', true)->orderBy('code')->get() as $rule) {
            if (self::meets($lead, (string) $rule->code)) {
                $parts[] = ['code' => (string) $rule->code, 'points' => (int) $rule->points];
            }
        }

        return $parts;
    }

    public function score(Lead $lead): int
    {
        return array_sum(array_column($this->parts($lead), 'points'));
    }

    /** ⓘ স্কোর গুনে লিডে লেখে, কোনো অডিট-শোর ছাড়া যদি না বদলায়। ফেরত দেয় নতুন স্কোর। */
    public function rescore(Lead $lead): int
    {
        $score = $this->score($lead);
        if ((int) $lead->score !== $score) {
            $lead->forceFill(['score' => $score])->save();
        }

        return $score;
    }

    public static function meets(Lead $lead, string $code): bool
    {
        if (str_starts_with($code, 'SOURCE_')) {
            return strtolower(substr($code, 7)) === strtolower((string) $lead->source);
        }

        $within = $lead->buying_within_days;

        return match ($code) {
            'HAS_MOBILE' => filled($lead->phone),
            'HAS_EMAIL' => filled($lead->email),
            'HAS_ORGANISATION' => filled($lead->name),
            'HAS_BUDGET' => (bool) $lead->has_budget,
            'DECISION_MAKER' => (bool) $lead->is_decision_maker,
            'HAS_NEED' => (bool) $lead->has_need,
            'BUYING_30_DAYS' => $within !== null && (int) $within <= 30,
            'BUYING_90_DAYS' => $within !== null && (int) $within <= 90,
            'HAS_VALUE' => $lead->expected_value !== null && bccomp((string) $lead->expected_value, '0', 4) > 0,
            default => false,
        };
    }
}
