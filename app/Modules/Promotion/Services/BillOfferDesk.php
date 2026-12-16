<?php

declare(strict_types=1);

namespace App\Modules\Promotion\Services;

use App\Modules\Promotion\Models\Promotion;
use App\Modules\Promotion\Models\PromotionApplication;
use App\Modules\Promotion\Support\BenefitKind;
use App\Modules\Promotion\Support\BudgetWindow;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বান্ডল/কম্বো বিলে বসানো — [[PromotionDesk]]-এর বিল-স্তরের জোড়া (Retail, ১৮ ডিসেম্বর ২০২৬)।
 *
 * ⓘ খাটে কি না বলে [[BillPromotionEngine]]; এখানে কেবল বসানো: প্রতিটা সারিতে তার ভাগ একটা করে
 *   [[PromotionApplication]] — ফেরত/বাতিলের পুরোনো পথ ([[PromotionReversal]]) সারি ধরেই কাজ করে, নতুন কিছু লাগে না।
 * ⛔ কাউন্টারে কেবল টাকার ছাড় (শতাংশ/অঙ্ক) — উপহারের বান্ডলে মজুদ নড়ে, সেটা কাউন্টারের কাজ নয়।
 * ⛔ সই ছাড়া কিছু খোলে না: ইঞ্জিন কেবল ACTIVE অফার দেখে, আর ACTIVE হয় অনুমোদনের পরেই ([[PromotionLifecycle]])।
 */
final class BillOfferDesk
{
    public const BILLABLE = [BenefitKind::PERCENT, BenefitKind::AMOUNT];

    public function __construct(private readonly BillPromotionEngine $engine, private readonly BudgetGuard $budget) {}

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{id: int, code: string, name: string, worth: string, billable: bool, spread: array<int|string, string>}>
     */
    public function suggest(array $lines, ?Carbon $at = null): array
    {
        return $this->engine->offersForBill($lines, $at)
            ->where('source', 'bill')
            ->map(fn (array $row) => [
                'id' => (int) $row['promotion']->id,
                'code' => (string) $row['promotion']->code,
                'name' => $row['promotion']->name(),
                'worth' => (string) $row['worth'],
                'billable' => in_array($row['benefit']->kind, self::BILLABLE, true),
                'spread' => array_map('strval', $row['spread']),
            ])->values()->all();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @param  array<int|string, int>  $sourceLineIds
     * @return array<int|string, string>
     */
    public function apply(Promotion $offer, array $lines, string $sourceType, int $sourceId, array $sourceLineIds, ?Carbon $at = null): array
    {
        $row = $this->engine->offersForBill($lines, $at)
            ->first(fn (array $r) => $r['source'] === 'bill' && (int) $r['promotion']->id === (int) $offer->id);

        if ($row === null) {
            throw ValidationException::withMessages(['promotion' => __('promotion::validation.not_eligible', ['code' => $offer->code])]);
        }
        $benefit = $row['benefit'];
        if (! in_array($benefit->kind, self::BILLABLE, true)) {
            throw ValidationException::withMessages(['promotion' => __('promotion::validation.not_a_bill_discount', ['code' => $offer->code])]);
        }
        $byKey = collect($lines)->keyBy(fn (array $l, int $i) => $l['line_id'] ?? $i);

        return DB::transaction(function () use ($offer, $row, $benefit, $byKey, $sourceType, $sourceId, $sourceLineIds, $at): array {
            $locked = Promotion::query()->whereKey($offer->id)->lockForUpdate()->first();
            if ($locked === null || ! $locked->isLiveOn($at ?? Carbon::now())) {
                throw ValidationException::withMessages(['promotion' => __('promotion::validation.not_eligible', ['code' => $offer->code])]);
            }

            // ⛔ একই বিলে একই বান্ডল দুইবার নয় — যেকোনো সারিতে আগে বসে থাকলেই থামা
            $already = PromotionApplication::query()->where('promotion_id', $offer->id)
                ->where('source_type', $sourceType)->where('source_id', $sourceId)->whereNull('reversed_at')->exists();
            if ($already) {
                throw ValidationException::withMessages(['promotion' => __('promotion::validation.already_applied', ['code' => $offer->code])]);
            }

            $first = $byKey->first();
            $customerId = is_array($first) && isset($first['customer_id']) ? (int) $first['customer_id'] : null;
            $this->budget->assertRoomFor($offer, $benefit->kind, (string) $row['worth'], '0',
                BudgetWindow::forNewLine($sourceType, $sourceId, $customerId, $at));

            $seated = [];
            foreach ($row['spread'] as $key => $share) {
                if (bccomp((string) $share, '0', 4) <= 0) {
                    continue;
                }
                if (! isset($sourceLineIds[$key])) {
                    throw ValidationException::withMessages(['promotion' => __('promotion::validation.not_eligible', ['code' => $offer->code])]);
                }
                $line = (array) $byKey->get($key, []);
                PromotionApplication::query()->create([
                    'promotion_id' => $offer->id,
                    'branch_id' => isset($line['branch_id']) ? (int) $line['branch_id'] : null,
                    'source_type' => $sourceType,
                    'source_id' => $sourceId,
                    'source_line_id' => $sourceLineIds[$key],
                    'customer_id' => $line['customer_id'] ?? null,
                    'product_id' => $line['product_id'] ?? null,
                    'promotion_benefit_id' => $benefit->id,
                    'benefit_kind' => $benefit->kind,
                    'benefit_amount' => (string) $benefit->amount,
                    'worth' => (string) $share,
                    'applied_by' => auth()->id(),
                ]);
                $seated[$key] = (string) $share;
            }

            return $seated;
        });
    }
}
