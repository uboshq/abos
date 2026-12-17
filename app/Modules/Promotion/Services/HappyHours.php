<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Services;

use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionCondition;
use App\Modules\Promotion\Support\ConditionKind;
use App\Modules\Promotion\Support\PromotionStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ হ্যাপি আওয়ার — অফারের রোজকার সময়ের জানালা আর বার (Retail মেনু, ১৮ ডিসেম্বর ২০২৬)।
 *
 * ⓘ ঘর আগেই ছিল (`from_time`, `to_time`, `weekdays`), ইঞ্জিন পড়ত না — এখন পড়ে ([[Promotion::hoursFit()]])।
 * ⓘ একটা অফারে একটা জানালা: আবার বসালে আগেরটা বদলায়।
 * ⛔ কেবল খসড়ায় — অনুমোদনকারী যে সময়ে সই দিয়েছেন সেটাই চলে; পরে বদলাতে নতুন খসড়া আর নতুন সই।
 */
final class HappyHours
{
    /** @param  list<int>  $days  ISO বার (১ = সোম … ৭ = রবি); ফাঁকা = রোজ */
    public function set(Promotion $offer, string $from, string $to, array $days): PromotionCondition
    {
        if ($from === $to) {
            throw ValidationException::withMessages(['to_time' => __('promotion::hours.same_time')]);
        }
        $days = array_values(array_unique(array_filter($days, fn (int $d) => $d >= 1 && $d <= 7)));
        sort($days);

        return DB::transaction(function () use ($offer, $from, $to, $days): PromotionCondition {
            $this->assertDraft($offer);
            PromotionCondition::query()->where('promotion_id', $offer->id)->where('kind', ConditionKind::TIME->value)->delete();

            return PromotionCondition::query()->create([
                'promotion_id' => $offer->id, 'kind' => ConditionKind::TIME, 'from_time' => $from.':00', 'to_time' => $to.':00',
                'weekdays' => $days === [] || count($days) === 7 ? null : implode('', $days), 'step_order' => 0,
            ]);
        });
    }

    public function clear(Promotion $offer): void
    {
        DB::transaction(function () use ($offer): void {
            $this->assertDraft($offer);
            PromotionCondition::query()->where('promotion_id', $offer->id)->where('kind', ConditionKind::TIME->value)->delete();
        });
    }

    public function windowOf(Promotion $offer): ?PromotionCondition
    {
        return PromotionCondition::query()->where('promotion_id', $offer->id)->where('kind', ConditionKind::TIME->value)->first();
    }

    private function assertDraft(Promotion $offer): void
    {
        $status = Promotion::query()->whereKey($offer->getKey())->lockForUpdate()->firstOrFail()->status;
        if ($status !== PromotionStatus::DRAFT) {
            throw ValidationException::withMessages(['status' => __('promotion::validation.rules_frozen', ['status' => $status->label()])]);
        }
    }
}
