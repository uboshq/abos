<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Services;

use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionApplication;
use App\Modules\Promotion\Models\PromotionCondition;
use App\Modules\Promotion\Models\PromotionStamp;
use App\Modules\Promotion\Support\ConditionKind;
use App\Modules\Promotion\Support\PromotionStatus;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ ক্রেতা-দরজা — জন্মদিন, রেফারেল, স্ট্যাম্প কার্ড (Retail-এর লয়্যালটি, ১৮ ডিসেম্বর ২০২৬)।
 *
 * ⓘ নতুন ইঞ্জিন নয়: প্রতিটা একটা সাধারণ অফার (ছাড়/উপহার/ক্রেডিট), সাথে একটা দরজা-শর্ত ([[Promotion::gatesFit()]])।
 *   অফার আগের পথেই সই হয় (খসড়া → জমা → অনুমোদন → চালু); দরজা বসে কেবল খসড়ায়, তাই সইটা দরজাসহ।
 * ⓘ স্ট্যাম্প: বিল পাকা হলে মেলা অফারে একটা স্ট্যাম্প; উপহারের বিলে আগের `n − 1`টা খরচ। বিল উল্টালে স্ট্যাম্প বাতিল।
 * ⓘ রেফারেল: নতুন ক্রেতা প্রথম বিলে অফার পান; `value_from` > ০ হলে যিনি নিয়ে এলেন তিনি সেই অঙ্কের স্টোর ক্রেডিট পান
 *   ([[CounterOffers::earnOn()]] → [[GiftCardService::cashback()]])।
 */
final class CustomerGates
{
    public function __construct(private readonly PromotionEngine $engine) {}

    public function set(Promotion $offer, ConditionKind $kind, int $value): PromotionCondition
    {
        if (! in_array($kind, [ConditionKind::BIRTHDAY, ConditionKind::REFERRAL, ConditionKind::STAMPS], true)) {
            throw new \InvalidArgumentException('Not a customer gate: '.$kind->value);
        }
        if ($kind === ConditionKind::STAMPS && $value < 2) {
            throw ValidationException::withMessages(['gate_value' => __('promotion::gates.stamps_min')]);
        }

        return DB::transaction(function () use ($offer, $kind, $value): PromotionCondition {
            $this->assertDraft($offer);
            PromotionCondition::query()->where('promotion_id', $offer->id)->where('kind', $kind->value)->delete();

            return PromotionCondition::query()->create([
                'promotion_id' => $offer->id, 'kind' => $kind, 'value_from' => (string) max(0, $value), 'step_order' => 0,
            ]);
        });
    }

    public function clear(Promotion $offer, ConditionKind $kind): void
    {
        DB::transaction(function () use ($offer, $kind): void {
            $this->assertDraft($offer);
            PromotionCondition::query()->where('promotion_id', $offer->id)->where('kind', $kind->value)->delete();
        });
    }

    /**
     * ⭐ বিল পাকা হলে স্ট্যাম্প — প্রতিটা চালু স্ট্যাম্প-অফারে, কোনো সারি তার "কার জন্য, কোন পণ্যে" মিললে একটা।
     * ⓘ এই বিলে অফারটা উপহার দিয়ে থাকলে নতুন স্ট্যাম্প নয় — আগের `n − 1`টা খরচ।
     *
     * @param  list<array<string, mixed>>  $lines
     */
    public function earnStamps(array $lines, int $customerId, string $sourceType, int $sourceId, ?Carbon $at = null): void
    {
        $at ??= Carbon::now();
        $offers = Promotion::query()->liveOn($at)
            ->whereHas('conditions', fn ($q) => $q->where('kind', ConditionKind::STAMPS->value))
            ->with(['scopes', 'conditions'])->get();

        foreach ($offers as $offer) {
            $every = (int) $offer->conditions->firstWhere('kind', ConditionKind::STAMPS)?->value_from;
            $rewarded = PromotionApplication::query()->where('promotion_id', $offer->id)
                ->where('source_type', $sourceType)->where('source_id', $sourceId)->whereNull('reversed_at')->exists();

            if ($rewarded) {
                PromotionStamp::query()->where('promotion_id', $offer->id)->where('customer_id', $customerId)
                    ->whereNull('used_at')->whereNull('voided_at')->orderBy('id')->limit(max(1, $every - 1))
                    ->get()->each(fn (PromotionStamp $s) => $s->forceFill(['used_at' => $at])->save());

                continue;
            }

            $fits = collect($lines)->contains(fn (array $line) => $this->engine->fitsScope($offer, $line));
            if ($fits) {
                PromotionStamp::query()->firstOrCreate(
                    ['promotion_id' => $offer->id, 'source_type' => $sourceType, 'source_id' => $sourceId],
                    ['customer_id' => $customerId],
                );
            }
        }
    }

    /** ⓘ বিল উল্টালে (বাতিল/পুরো ফেরত) তার স্ট্যাম্প বাতিল, আর তার উপহারে খরচ হওয়া স্ট্যাম্প আবার খোলা নয় — সাধারণ নিয়ম: উপহার ফেরত গেলে স্ট্যাম্পও যায় */
    public function voidStamps(string $sourceType, int $sourceId): void
    {
        PromotionStamp::query()->where('source_type', $sourceType)->where('source_id', $sourceId)
            ->whereNull('voided_at')->update(['voided_at' => Carbon::now()]);
    }

    /**
     * ⭐ রেফারেলের পুরস্কার — এই বিলে খাটা রেফারেল-অফারগুলোর "যিনি নিয়ে এলেন" অঙ্ক।
     *
     * @return list<array{promotion_id: int, amount: string}>
     */
    public function referralRewards(string $sourceType, int $sourceId): array
    {
        $ids = PromotionApplication::query()->where('source_type', $sourceType)->where('source_id', $sourceId)
            ->whereNull('reversed_at')->distinct()->pluck('promotion_id');

        return PromotionCondition::query()->whereIn('promotion_id', $ids)->where('kind', ConditionKind::REFERRAL->value)
            ->where('value_from', '>', 0)->get()
            ->map(fn (PromotionCondition $c) => ['promotion_id' => (int) $c->promotion_id, 'amount' => (string) $c->value_from])
            ->values()->all();
    }

    private function assertDraft(Promotion $offer): void
    {
        $status = Promotion::query()->whereKey($offer->getKey())->lockForUpdate()->firstOrFail()->status;
        if ($status !== PromotionStatus::DRAFT) {
            throw ValidationException::withMessages(['status' => __('promotion::validation.rules_frozen', ['status' => $status->label()])]);
        }
    }
}
