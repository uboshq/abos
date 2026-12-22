<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\DocumentStatus;
use App\Core\Support\Money;
use App\Models\User;
use App\Modules\Accounts\Models\CashCount;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Services\CashCountService;
use App\Modules\Accounts\Services\TillHandoverService;
use App\Modules\Sales\Models\CounterShift;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ কাউন্টারের শিফট — চার ধাপে খোলা, না-দেখে গোনা, X আর Z (POS পরিকল্পনার ধাপ ২, মালিক ৪ ডিসেম্বর ২০২৬; abos-82)।
 *
 * ── খোলা: চার ধাপ ────────────────────────────────────────────────────────
 *  ১. আপনি কে — যিনি লগইন করে আছেন;
 *  ২. কোন কাউন্টার — ক্যাশবাক্স ([[CashTill]]);
 *  ৩. নোট ধরে গোনা, **খাতার অঙ্ক না দেখে** — গোনা জমা হলে তবে পার্থক্য হিসাব হয় (blind count);
 *  ৪. যিনি টাকা হাতে দিলেন তাঁর পিন — ড্রয়ারের এখনকার ধারক, বা তত্ত্বাবধায়ক (`sales.shift.supervise`); খোলার মানুষ নিজে নন।
 *
 * ⓘ ধারক বদলালে হাতবদলের কাগজ বসে ([[TillHandoverService]]) — গোনা অঙ্ক সহ, আর কম-বেশি থাকলে তার গণনার কাগজ সেখানেই।
 *   ধারক একই হলে কম-বেশির জন্য এখানে গণনার কাগজ ([[CashCountService]])। ⛔ কম-বেশি খাতায় যায় কেবল দ্বিতীয় জনের সইয়ে —
 *   ক্যাশিয়ার নিজের ঘাটতি নিজে মুছতে পারেন না।
 *
 * ── বন্ধ: না-দেখে গোনা, তারপর Z ────────────────────────────────────────
 * ⓘ গোনা জমার পরে পার্থক্য; না মিললে গণনার কাগজ (দ্বিতীয় জনের সইয়ে কম-বেশির জাবেদা)। Z-এর সময় বসে — তারপর এই শিফটে আর
 *   কিছু লেখা নয় ([[assertWritable()]])।
 * ⓘ X — চলতি শিফটের সংখ্যা, শিফট বন্ধ না করে; কতবার দেখা হলো তা গোনা থাকে।
 */
final class CounterDesk
{
    public const SUPERVISE = 'sales.shift.supervise';

    /** ⓘ সেফ থেকে নিজে, নিজের পিনে (নমুনার "অন্য পথ") — কোনো ভূমিকায় ডিফল্টে নেই */
    public const OPEN_ALONE = 'sales.shift.open_alone';

    /** ⓘ খোলার গোনায় এর বেশি কম-বেশি হলে টাকা দেবেন কেবল তত্ত্বাবধায়ক (নমুনা: ৳50) */
    public const DIFFERENCE_LIMIT = 'pos.shift.difference_limit';

    /** ⓘ ড্রয়ারে এর বেশি নগদ হলে X বলে "টাকা তুলুন" (নমুনা: ৳50,000) */
    public const DRAWER_LIMIT = 'pos.shift.drawer_limit';

    public function __construct(
        private readonly ShiftService $shifts,
        private readonly CounterPins $pins,
        private readonly CashCountService $counts,
        private readonly TillHandoverService $handovers,
        private readonly SettingsService $settings,
    ) {}

    /**
     * চার ধাপে খোলা।
     *
     * @param  array<int|string, int|string|null>  $notes  নোট → সংখ্যা
     */
    public function open(CashTill $till, array $notes, int $handedBy, string $handedPin, ?string $narration = null): CounterShift
    {
        $me = (int) auth()->id();

        /*
         * ⓘ নমুনার "অন্য পথ: সেফ থেকে নিজে (অনুমতি থাকলে)" — নিজের পিনে, কেবল `sales.shift.open_alone` চাবিতে (কোনো ভূমিকায় ডিফল্টে
         *   নেই)। ⛔ চাবি ছাড়া নিজের হাতে নিজে টাকা দেওয়া নয় — দুজনের সই ছাড়া কাউন্টার খোলে না।
         */
        if ($handedBy === $me && ! auth()->user()?->can(self::OPEN_ALONE)) {
            throw ValidationException::withMessages(['handed_by' => __('sales::shift.giver_is_you')]);
        }

        $giver = User::query()->find($handedBy);
        $mayGive = $giver !== null && ($handedBy === $me || (int) $till->holder_id === $handedBy || $giver->can(self::SUPERVISE));

        if (! $mayGive) {
            throw ValidationException::withMessages(['handed_by' => __('sales::shift.giver_not_allowed', ['name' => $giver->name ?? ''])]);
        }

        /*
         * ⛔ শিফট খোলা যাবে কি না — হাতবদলের **আগেই** দেখা ([[ShiftService::open()]]-এর একই দুই নিয়ম): নইলে হাতবদল পাকা হত, অথচ
         *   শিফট খুলত না, আর ড্রয়ার এমন একজনের নামে চলে যেত যাঁর শিফটই নেই। ⓘ আসল পাহারা তবু ShiftService-এর লেনদেনে।
         */
        if (CounterShift::query()->open()->where('cash_till_id', $till->id)->exists()) {
            throw ValidationException::withMessages(['cash_till_id' => __('sales::validation.till_already_open', ['till' => $till->name()])]);
        }
        if (CounterShift::acrossBranches()->open()->where('user_id', $me)->exists()) { // ⓘ সব শাখায় একটাই ([[ShiftService::open()]])
            throw ValidationException::withMessages(['user_id' => __('sales::validation.you_already_have_a_shift')]);
        }

        // ⛔ লেনদেনের বাইরে — ভুল পিনের গোনা ফেরা লেনদেনের সাথে যেন মুছে না যায় ([[CounterPins::verify()]])
        $this->pins->verify($handedBy, $handedPin, 'handed_pin');

        $counted = CashCount::totalOf($notes);
        $expected = $till->balance();

        /*
         * ⓘ পার্থক্যের সীমা (নমুনা: ৳50) — এর বেশি কম-বেশি হলে টাকা দেবেন কেবল তত্ত্বাবধায়ক, তাঁর পিনে; সীমার ভিতরে ধারক দিলেও চলে।
         *   ⛔ যেভাবেই খুলুক, কম-বেশি খাতায় যায় কেবল দ্বিতীয় জনের সইয়ে (গণনার কাগজ)।
         */
        $limit = $this->limit(self::DIFFERENCE_LIMIT, '50');
        if (bccomp(ltrim(bcsub($counted, $expected, 4), '-'), $limit, 4) > 0 && ! (bool) $giver->can(self::SUPERVISE)) {
            throw ValidationException::withMessages(['notes' => __('sales::shift.difference_over_limit', [
                'difference' => Money::format(bcsub($counted, $expected, 4)), 'limit' => Money::format($limit),
            ])]);
        }
        $countId = null;

        /*
         * ⓘ ধারক বদল — গোনা অঙ্কসহ হাতবদলের কাগজ, শিফটের লেনদেনের **আগে**: কাগজটা সইয়ের অপেক্ষায় থামলে সেটা থেকে যায় আর
         *   অনুমোদনের জন্য খোলা থাকে — লেনদেনের ভেতরে থাকলে ফেরার সাথে মুছে যেত। কম-বেশির গণনার কাগজ সেটাই বসায়।
         */
        if ((int) $till->holder_id !== $me) {
            $handover = $this->handovers->handOver($till, $me, $counted, $narration);

            if ($handover->status !== DocumentStatus::CONFIRMED) {
                throw ValidationException::withMessages(['handed_by' => __('sales::shift.handover_waits', ['no' => $handover->document_no])]);
            }

            $countId = $handover->cash_count_id;
        }

        return DB::transaction(function () use ($till, $notes, $counted, $expected, $countId, $handedBy, $narration): CounterShift {
            $till = CashTill::query()->whereKey($till->id)->lockForUpdate()->firstOrFail();

            if ($countId === null && bccomp($counted, $expected, 4) !== 0) {
                $countId = $this->counts->record([
                    'cash_till_id' => $till->id,
                    'trx_date' => now()->toDateString(),
                    'narration' => __('sales::shift.count_opening', ['till' => $till->name(), 'name' => auth()->user()?->name]),
                ], $notes)->id;
            }

            $shift = $this->shifts->open($till, $counted, $narration);
            $shift->forceFill(['handed_by' => $handedBy, 'opening_expected' => $expected, 'opening_count_id' => $countId])->save();
            $shift->auditAction('shift_opened_with_pin', User::query()->find($handedBy)?->name);

            return $shift->fresh() ?? $shift;
        });
    }

    /**
     * না-দেখে গোনা দিয়ে বন্ধ, আর Z।
     *
     * @param  array<int|string, int|string|null>  $notes
     */
    public function close(CounterShift $shift, array $notes, ?string $narration = null): CounterShift
    {
        $this->assertMine($shift);
        $this->assertWritable($shift);

        $counted = CashCount::totalOf($notes);

        return DB::transaction(function () use ($shift, $notes, $counted, $narration): CounterShift {
            // ⓘ সারিতে তালা দিয়ে আবার দেখা — দুই জানালা থেকে একসাথে বন্ধ চাপলে দ্বিতীয়টা থামে
            $shift = CounterShift::acrossBranches()->whereKey($shift->id)->lockForUpdate()->firstOrFail();
            $this->assertWritable($shift);

            $closed = $this->shifts->close($shift, $counted, $narration);
            $expected = $this->shifts->figures($closed)['expected'];
            $countId = null;

            if (bccomp($counted, $expected, 4) !== 0) {
                $countId = $this->counts->record([
                    'cash_till_id' => $closed->cash_till_id,
                    'trx_date' => now()->toDateString(),
                    'narration' => __('sales::shift.count_closing', ['till' => $closed->till?->name(), 'name' => auth()->user()?->name]),
                ], $notes)->id;
            }

            $closed->forceFill(['closing_expected' => $expected, 'closing_count_id' => $countId, 'z_at' => now()])->save();
            $closed->auditAction('shift_z', $narration);

            return $closed->fresh() ?? $closed;
        });
    }

    /**
     * X — চলতি শিফটের সংখ্যা, শিফট বন্ধ না করে। ⓘ গোনা অঙ্ক নেই (তখনো গোনা হয়নি); কতবার দেখা হলো তা গোনা থাকে।
     *
     * @return array<string, mixed>
     */
    public function x(CounterShift $shift): array
    {
        $this->assertMine($shift);

        if (! $shift->isOpen()) {
            throw ValidationException::withMessages(['shift' => __('sales::shift.x_only_open')]);
        }

        CounterShift::acrossBranches()->whereKey($shift->id)->increment('x_count');
        $shift->auditAction('shift_x');

        $figures = $this->shifts->figures($shift->fresh() ?? $shift);

        // ⓘ ড্রয়ারে নগদের সীমা পেরোলে পর্দা "টাকা তুলুন" বলে ([[ShiftMovements::pickup()]])
        $figures['drawer_limit'] = $this->limit(self::DRAWER_LIMIT, '50000');
        $figures['pickup_due'] = bccomp((string) $figures['expected'], $figures['drawer_limit'], 4) > 0;

        return $figures;
    }

    /** সেটিংসের টাকার সীমা — ভুল বা ঋণাত্মক মান থাকলে নমুনার মান */
    private function limit(string $key, string $fallback): string
    {
        $value = trim((string) $this->settings->get($key, $fallback));

        return is_numeric($value) && bccomp($value, '0', 4) >= 0 ? bcadd($value, '0', 4) : bcadd($fallback, '0', 4);
    }

    /** ⛔ Z-এর পরে, বা বন্ধ শিফটে, আর কিছু লেখা নয় — বিক্রির পর্দাও এখান দিয়েই জিজ্ঞেস করে (ধাপ ৩) */
    public function assertWritable(CounterShift $shift): void
    {
        $fresh = CounterShift::acrossBranches()->whereKey($shift->id)->first() ?? $shift;

        if ($fresh->z_at !== null || ! $fresh->isOpen()) {
            throw ValidationException::withMessages(['shift' => __('sales::shift.shift_z_done', [
                'time' => $fresh->z_at?->format('d-m-Y H:i') ?? $fresh->closed_at?->format('d-m-Y H:i') ?? '',
            ])]);
        }
    }

    public function assertMine(CounterShift $shift): void
    {
        if ((int) $shift->user_id !== (int) auth()->id()) {
            throw ValidationException::withMessages(['shift' => __('sales::shift.not_your_shift')]);
        }
    }
}
