<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\User;
use App\Modules\Accounts\Models\Account;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Sales\Models\CounterShift;
use App\Modules\Sales\Models\ShiftMovement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ ড্রয়ার থেকে টাকা বের করা — মাঝপথে তোলা (cash pickup) আর ব্যাংকে জমা (POS পরিকল্পনার ধাপ ২, ৪ ডিসেম্বর ২০২৬; abos-82)।
 *
 * ── কেন ──────────────────────────────────────────────────────────────────
 * ড্রয়ারে বেশি টাকা জমে থাকলে চুরি আর ভুলের ঝুঁকি বাড়ে — আন্তর্জাতিক নিয়মে শিফটের মাঝে একটা সীমার উপরের টাকা সেফে তোলা হয়,
 * দুইজনের সামনে, খামে, কাগজে। দিনশেষের টাকা ব্যাংকে যায়, জমা-স্লিপের নম্বর সহ।
 *
 * ⭐ নিয়ম:
 * - ক্যাশিয়ার নিজে (শিফটের মালিক) তোলেন; সাক্ষী আরেকজন, তাঁর পিনে — লেনদেনের **আগে** মেলানো ([[CounterPins::verify()]]);
 * - তোলা কেবল খোলা শিফটে, Z-এর আগে; ব্যাংকে জমা বন্ধ শিফটেরও (দিনশেষের টাকা);
 * - অঙ্ক ড্রয়ারে যা থাকার কথা তার বেশি নয় ([[ShiftService::figures()]]-এর `expected`);
 * - তোলা যায় একটা নগদ খাতে (সেফ/মূল ক্যাশ), ড্রয়ারটা নিজে নয়; জমা যায় একটা ব্যাংক খাতে, স্লিপ নম্বর সহ;
 * - প্রতিটা একটা পাকা কন্ট্রা ভাউচার (Dr সেফ/ব্যাংক, Cr ড্রয়ার) — শিফটের X/Z-এ "বেরিয়েছে" ঘরে নিজেই গোনা হয়।
 */
final class ShiftMovements
{
    public function __construct(
        private readonly CounterPins $pins,
        private readonly CounterDesk $desk,
        private readonly ShiftService $shifts,
        private readonly VoucherService $vouchers,
    ) {}

    public function pickup(CounterShift $shift, string $amount, int $toAccountId, int $witnessId, string $witnessPin, ?string $reference = null, ?string $narration = null): ShiftMovement
    {
        $this->desk->assertMine($shift);

        if (! $shift->isOpen() || $shift->z_at !== null) {
            throw ValidationException::withMessages(['shift' => __('sales::shift.movement_pickup_open')]);
        }

        return $this->move($shift, ShiftMovement::PICKUP, $amount, $toAccountId, $witnessId, $witnessPin, $reference, $narration);
    }

    public function bankDeposit(CounterShift $shift, string $amount, int $bankAccountId, int $witnessId, string $witnessPin, string $slip, ?string $narration = null): ShiftMovement
    {
        $this->desk->assertMine($shift);

        if (trim($slip) === '') {
            throw ValidationException::withMessages(['reference' => __('sales::shift.movement_slip')]);
        }

        return $this->move($shift, ShiftMovement::BANK_DEPOSIT, $amount, $bankAccountId, $witnessId, $witnessPin, trim($slip), $narration);
    }

    /**
     * ⭐ ড্রয়ারে এখন কত — খোলা শিফটে X-এর অঙ্ক, Z-এর পরে গোনা টাকা থেকে এ শিফটের ব্যাংক-জমা বাদ ("ড্রয়ারে বাকি";
     *   Z-পাতার জমার অংশ, মালিকের ok ১০ ডিসেম্বর ২০২৬, প্রস্তাব ক)। ⓘ জমার সীমা এটাই — [[move()]]-এর একই হিসাব।
     */
    public function leftInDrawer(CounterShift $shift): string
    {
        return $this->drawerNow($shift);
    }

    /**
     * ⭐ এ শিফটের ড্রয়ার থেকে কোন খাতে টাকা যেতে পারে — নগদ (তোলা) বা ব্যাংক (জমা), ড্রয়ারটা নিজে নয়, আর কেবল এই শিফটের
     *   শাখার বা শাখাহীন বাক্সের খাত। অন্য শাখার খাত বাছা গেলে খাতার নিয়ম ([[VoucherService]] till_in_other_branch) ফেরাত
     *   (POS ডেমো gate, ১০ ডিসেম্বর ২০২৬: T2-র শিফট, Head Office-এর সেফ)। কাউন্টারের দুই পর্দা আর Z-পাতা — তিন জায়গায় একই তালিকা।
     *
     * @return Collection<int, Account>
     */
    public function accountsFor(CounterShift $shift, string $kind): Collection
    {
        return Account::query()
            ->ofMoneyKind($kind)
            ->whereKeyNot((int) ($shift->till->account_id ?? 0))
            ->orderBy('code')->get()
            ->filter(fn (Account $a): bool => array_diff(CashTill::branchesOfAccounts([$a->id]), [(int) $shift->branch_id]) === [])
            ->values();
    }

    /**
     * সাক্ষী — আমি ছাড়া কোম্পানির যে কেউ, তাঁর নিজের পিনে ([[CounterPins::verify()]])।
     *
     * @return Collection<int, User>
     */
    public function witnessesFor(int $me): Collection
    {
        return User::query()
            ->whereHas('companies', fn ($q) => $q->whereKey(CompanyContext::id()))
            ->whereKeyNot($me)
            ->orderBy('name')->get(['id', 'name']);
    }

    private function move(CounterShift $shift, string $kind, string $amount, int $toAccountId, int $witnessId, string $witnessPin, ?string $reference, ?string $narration): ShiftMovement
    {
        $amount = trim($amount);
        if (preg_match('/^\d+(\.\d{1,2})?$/', $amount) !== 1 || bccomp($amount, '0', 4) <= 0) {
            throw ValidationException::withMessages(['amount' => __('sales::shift.movement_amount')]);
        }
        $amount = Money::round($amount, 4);

        if ($witnessId === (int) auth()->id()) {
            throw ValidationException::withMessages(['witnessed_by' => __('sales::shift.witness_is_you')]);
        }

        $drawer = (int) ($shift->till->account_id ?? 0);
        $to = Account::query()->whereKey($toAccountId)->where('is_group', false)->first();

        $rightKind = $kind === ShiftMovement::PICKUP ? $to?->isCash() : $to?->isBank();
        if ($to === null || ! $rightKind || (int) $to->id === $drawer) {
            throw ValidationException::withMessages(['to_account_id' => __($kind === ShiftMovement::PICKUP ? 'sales::shift.movement_to_cash' : 'sales::shift.movement_to_bank')]);
        }

        // ⛔ লেনদেনের বাইরে — ভুল পিনের গোনা যেন থেকে যায়
        $this->pins->verify($witnessId, $witnessPin, 'witness_pin');

        return DB::transaction(function () use ($shift, $kind, $amount, $to, $drawer, $witnessId, $reference, $narration): ShiftMovement {
            // ⓘ ড্রয়ারে এখন যা থাকার কথা — শিফটের সারি তালা দিয়ে, যাতে দুই তোলা একসাথে সীমা পেরোতে না পারে
            $locked = CounterShift::acrossBranches()->whereKey($shift->id)->lockForUpdate()->firstOrFail();
            $expected = $this->drawerNow($locked);

            if (bccomp($amount, $expected, 4) > 0) {
                throw ValidationException::withMessages(['amount' => __('sales::shift.movement_over_drawer', ['expected' => Money::format($expected)])]);
            }

            $witness = User::query()->find($witnessId)->name ?? '';
            $note = $kind === ShiftMovement::PICKUP
                ? __('sales::shift.movement_pickup', ['till' => $locked->till?->name(), 'to' => $to->label(), 'witness' => $witness])
                : __('sales::shift.movement_bank_deposit', ['till' => $locked->till?->name(), 'to' => $to->label(), 'slip' => $reference, 'witness' => $witness]);
            $note = trim($note.' '.($narration ?? ''));

            $voucher = $this->vouchers->post($this->vouchers->create([
                'type' => Voucher::CONTRA,
                'trx_date' => now()->toDateString(),
                'narration' => $note,
                'branch_id' => $locked->branch_id,
                'origin' => Voucher::ORIGIN_SHIFT_MOVEMENT,
                // ⭐ ব্যাংকে জমার স্লিপ নম্বর — ব্যাংকের খাতে টাকা গেলে খাতার নিয়মই এটা চায় ([[VoucherService::bankReferenceAccount()]]);
                //   সেফে তোলায় থাকলে খাম নম্বরও কাগজে থাকে
                'instrument_no' => $reference !== null && trim($reference) !== '' ? trim($reference) : null,
            ], [
                ['account_id' => (int) $to->id, 'debit' => $amount, 'credit' => '0', 'narration' => $note],
                ['account_id' => $drawer, 'debit' => '0', 'credit' => $amount, 'narration' => $note],
            ]));

            return ShiftMovement::query()->create([
                'branch_id' => $locked->branch_id ?? CompanyContext::branchId(),
                'counter_shift_id' => $locked->id,
                'kind' => $kind,
                'amount' => $amount,
                'to_account_id' => $to->id,
                'voucher_id' => $voucher->id,
                'reference' => $reference,
                'witnessed_by' => $witnessId,
                'narration' => $narration,
                'created_by' => auth()->id(),
                'updated_by' => auth()->id(),
            ]);
        });
    }

    /**
     * ড্রয়ারে এখন যা থাকার কথা — খোলা শিফটে X-এর অঙ্ক; বন্ধ শিফটে Z-এর গোনা টাকা থেকে এ শিফটের পরের জমাগুলো বাদ।
     */
    private function drawerNow(CounterShift $shift): string
    {
        if ($shift->isOpen()) {
            return $this->shifts->figures($shift)['expected'];
        }

        $deposited = (string) ShiftMovement::query()->where('counter_shift_id', $shift->id)->where('kind', ShiftMovement::BANK_DEPOSIT)->sum('amount');

        return bcsub((string) ($shift->closing_counted ?? '0'), $deposited, 4);
    }
}
