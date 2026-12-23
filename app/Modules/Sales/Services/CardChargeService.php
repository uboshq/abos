<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Notifications\ProviderCallbacks;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\TransferMode;
use App\Modules\Sales\Models\CardCharge;
use App\Modules\Sales\Models\CardTerminal;
use App\Modules\Sales\Support\CardTerminalDrivers;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ কার্ড মেশিনের টাকা (ECR) — মালিক, ১২ ডিসেম্বর ২০২৬: "সবভাবেই যাতে করা যায়"।
 *
 * ── ধাপ ─────────────────────────────────────────────────────────────
 *   ১. কাউন্টার চার্জ চায় ([[start()]]): অঙ্ক সার্ভার ঠিক করে, ক্যাশিয়ার মেশিনে টাইপ করেন না।
 *   ২. মেশিন সেটা টেনে নেয় ([[next()]]) আর ফল পাঠায় ([[report()]]) — দুটোই সই-করা; চুক্তিটা বিজ্ঞপ্তির ফেরত-খবরের হুবহু
 *      ([[ProviderCallbacks::signed()]]): X-ABOS-Timestamp + X-ABOS-Signature: sha256=hex(HMAC(timestamp + "." + body, মেশিনের চাবি))।
 *   ৩. মেশিন সাড়া না দিলে, বা মেশিন জোড়া না থাকলে, স্লিপ থেকে হাতে ([[byHand()]])।
 *   ৪. বিল পাকা হওয়ার সময় চার্জটা ঠিক একটা রসিদে খরচ হয় ([[claim()]], [[spend()]])।
 *
 * ── ⛔ নিয়ম ─────────────────────────────────────────────────────────
 *   · মেশিনের ফেরত অঙ্ক চাওয়া অঙ্কের সমান না হলে কিছুই বসে না — ভুল অঙ্কের কার্ড-লেনদেন বিলে ওঠে না।
 *   · একটা মেশিনে একসাথে একটাই চলতি চার্জ; চুপ হয়ে যাওয়া পুরনোটা আপনিই বাতিল।
 *   · ফল একবারই — একই ফল আবার এলে কিছু বদলায় না, অন্য ফল এলে ৪০৯।
 *   · যে পদ্ধতিতে মেশিন বাঁধা, সেখানে কার্ডের টাকা চার্জ ছাড়া বিলে ওঠে না ([[requiresCharge()]])।
 */
final class CardChargeService
{
    private const AMOUNT = '/^\d{1,10}(\.\d{1,2})?$/';

    public function __construct(private readonly CardTerminalDrivers $drivers) {}

    public function start(int $terminalId, string $amount, string $billNo, int $userId): CardCharge
    {
        $terminal = CardTerminal::query()->with('paymentMethod')->find($terminalId);

        if ($terminal === null) {
            throw ValidationException::withMessages(['card_terminal_id' => __('sales::card_machine.unknown_terminal')]);
        }

        if (! $terminal->is_active || $terminal->paymentMethod === null || ! $terminal->paymentMethod->is_active) {
            throw ValidationException::withMessages(['card_terminal_id' => __('sales::card_machine.terminal_off')]);
        }

        if ($terminal->paymentMethod->kind !== 'bank') {
            throw ValidationException::withMessages(['card_terminal_id' => __('sales::card_machine.not_bank')]);
        }

        $amount = trim($amount);

        if (preg_match(self::AMOUNT, $amount) !== 1 || bccomp($amount, '0', 2) <= 0) {
            throw ValidationException::withMessages(['amount' => __('sales::card_machine.bad_amount')]);
        }

        $billNo = trim($billNo);

        if ($billNo === '' || mb_strlen($billNo) > 40) {
            throw ValidationException::withMessages(['bill_no' => __('sales::card_machine.bad_bill_no')]);
        }

        $driver = $this->drivers->for((string) $terminal->driver);

        $charge = DB::transaction(function () use ($terminal, $amount, $billNo, $userId): CardCharge {
            $waiting = CardCharge::query()
                ->where('card_terminal_id', $terminal->id)
                ->where('status', CardCharge::SENT)
                ->lockForUpdate()
                ->get();

            foreach ($waiting as $old) {
                if ($old->created_at !== null && $old->created_at->gt(now()->subSeconds(CardTerminalDrivers::SILENT_SECONDS))) {
                    throw ValidationException::withMessages(['card_terminal_id' => __('sales::card_machine.busy', ['bill' => $old->bill_no])]);
                }

                // ⓘ চুপ হয়ে যাওয়া পুরনো চার্জ — মেশিন আর ওটা নেবে না
                $old->update(['status' => CardCharge::CANCELLED, 'decided_at' => now()]);
            }

            return CardCharge::query()->create([
                'card_terminal_id' => $terminal->id,
                'bill_no' => $billNo,
                'amount' => bcadd($amount, '0', 4),
                'status' => CardCharge::SENT,
                'requested_by' => $userId,
            ]);
        });

        $driver->send($charge);

        return $charge;
    }

    /**
     * মেশিন পরের চার্জটা টেনে নেয় — সই-করা অনুরোধে (দেহ খালি)।
     *
     * @return array{status: int, charge: ?array{charge: string, amount: string, bill_no: string}}
     */
    public function next(string $companyPublicId, string $terminalPublicId, ?string $timestamp, ?string $signature): array
    {
        return $this->asTerminal($companyPublicId, $terminalPublicId, '', $timestamp, $signature, function (CardTerminal $terminal): array {
            $charge = CardCharge::query()
                ->where('card_terminal_id', $terminal->id)
                ->where('status', CardCharge::SENT)
                ->where('created_at', '>', now()->subSeconds(CardTerminalDrivers::SILENT_SECONDS))
                ->oldest('id')
                ->first();

            return ['status' => 200, 'charge' => $charge === null ? null : [
                'charge' => (string) $charge->public_id,
                'amount' => bcadd((string) $charge->amount, '0', 2),
                'bill_no' => (string) $charge->bill_no,
            ]];
        }) + ['charge' => null];
    }

    /**
     * মেশিনের ফল — `{"charge": "...", "status": "approved|declined", "amount": "44839.00", "approval_code": "482913",
     * "card_last4": "1234", "scheme": "VISA", "rrn": "123456789012"}`।
     *
     * @return array{status: int, charge: ?array{charge: string, amount: string, bill_no: string}}
     */
    public function report(string $companyPublicId, string $terminalPublicId, string $body, ?string $timestamp, ?string $signature): array
    {
        return $this->asTerminal($companyPublicId, $terminalPublicId, $body, $timestamp, $signature, function (CardTerminal $terminal) use ($body): array {
            $in = json_decode($body, true);

            if (! is_array($in) || ! is_string($in['charge'] ?? null) || ! in_array($in['status'] ?? null, [CardCharge::APPROVED, CardCharge::DECLINED], true)) {
                return ['status' => 422];
            }

            $approved = $in['status'] === CardCharge::APPROVED;
            $amount = is_string($in['amount'] ?? null) ? $in['amount'] : '';
            $code = is_string($in['approval_code'] ?? null) ? strtoupper($in['approval_code']) : '';
            $last4 = is_string($in['card_last4'] ?? null) ? $in['card_last4'] : '';
            $scheme = is_string($in['scheme'] ?? null) ? $in['scheme'] : null;
            $rrn = is_string($in['rrn'] ?? null) ? $in['rrn'] : null;

            if ($approved && (! $this->codeOk($code) || ! $this->last4Ok($last4))) {
                return ['status' => 422];
            }

            if (($scheme !== null && preg_match('/^[A-Za-z ]{2,20}$/', $scheme) !== 1) || ($rrn !== null && preg_match('/^\d{12}$/', $rrn) !== 1)) {
                return ['status' => 422];
            }

            return DB::transaction(function () use ($terminal, $in, $approved, $amount, $code, $last4, $scheme, $rrn): array {
                $charge = CardCharge::query()
                    ->where('card_terminal_id', $terminal->id)
                    ->where('public_id', $in['charge'])
                    ->lockForUpdate()
                    ->first();

                if ($charge === null) {
                    return ['status' => 404];
                }

                // ⛔ অঙ্ক মিলতে হবে — অনুমোদনেও, প্রত্যাখ্যানেও (অন্য চার্জের ফল ভুল সারিতে বসা আটকায়)
                if (preg_match(self::AMOUNT, $amount) !== 1 || bccomp($amount, (string) $charge->amount, 2) !== 0) {
                    return ['status' => 422];
                }

                if ($charge->status !== CardCharge::SENT) {
                    $same = $charge->status === $in['status'] && (! $approved || $charge->approval_code === $code);

                    return ['status' => $same ? 200 : 409];
                }

                $charge->update([
                    'status' => $in['status'],
                    'approval_code' => $approved ? $code : null,
                    'card_last4' => $approved ? $last4 : null,
                    'scheme' => $scheme,
                    'rrn' => $rrn,
                    'decided_at' => now(),
                ]);

                return ['status' => 200];
            });
        }) + ['charge' => null];
    }

    /**
     * মেশিন সাড়া দেয়নি বা জোড়া নেই — স্লিপ থেকে হাতে।
     *
     * ⛔ জোড়া মেশিন চুপ থাকলে হাতে লেখায় আরেকজনের (ম্যানেজারের) PIN লাগে, নিজে নিজের নয় — নইলে একজন ক্যাশিয়ারই টাকা ছাড়া
     *   "কার্ডে পেয়েছি" লিখে দিতে পারতেন (Nexus CO, ১২ ডিসেম্বর ২০২৬; NEXUS-এর একই নিয়ম)। খাতায় থাকে কে লিখলেন
     *   (`typed_by`) আর কে অনুমোদন দিলেন (`decided_by`), `by_hand` চিহ্নসহ।
     * ⓘ জোড়া-ছাড়া মেশিনে (`manual`) আজকের বিকাশ TrxID-এর মতোই — ক্যাশিয়ার নিজে লেখেন।
     * ⓘ PIN যাচাই লেনদেনের বাইরে ([[CounterPins::verify()]]) — ভুলের গোনা যেন মুছে না যায়।
     */
    public function byHand(CardCharge $charge, string $code, string $last4, int $userId, ?int $approverId = null, ?string $approverPin = null): CardCharge
    {
        $code = strtoupper(trim($code));
        $last4 = trim($last4);

        if (! $this->codeOk($code)) {
            throw ValidationException::withMessages(['approval_code' => __('sales::card_machine.bad_code')]);
        }

        if (! $this->last4Ok($last4)) {
            throw ValidationException::withMessages(['card_last4' => __('sales::card_machine.bad_last4')]);
        }

        $charge = CardCharge::query()->with('terminal')->findOrFail($charge->id);
        $this->assertByHandNow($charge);

        $decider = $userId;

        if ($charge->terminal?->driver !== CardTerminalDrivers::MANUAL) {
            if ($approverId === null || $approverId <= 0) {
                throw ValidationException::withMessages(['approver_id' => __('sales::card_machine.by_hand_needs_manager')]);
            }

            if ($approverId === $userId) {
                throw ValidationException::withMessages(['approver_id' => __('sales::card_machine.approver_is_you')]);
            }
            // ⛔ "ম্যানেজারের পিন" — এখন সত্যিই অনুমোদনের চাবিধারী ([[CounterOverride]])
            app(CounterOverride::class)->assertMayApprove($approverId, 'approver_id', __('sales::card_machine.approver_is_you'));

            app(CounterPins::class)->verify($approverId, (string) $approverPin, 'approver_pin');
            $decider = $approverId;
        }

        return DB::transaction(function () use ($charge, $code, $last4, $userId, $decider): CardCharge {
            $charge = CardCharge::query()->with('terminal')->lockForUpdate()->findOrFail($charge->id);
            $this->assertByHandNow($charge);

            $charge->update([
                'status' => CardCharge::APPROVED,
                'approval_code' => $code,
                'card_last4' => $last4,
                'by_hand' => true,
                'typed_by' => $userId,
                'decided_by' => $decider,
                'decided_at' => now(),
            ]);

            return $charge;
        });
    }

    private function assertByHandNow(CardCharge $charge): void
    {
        if ($charge->status !== CardCharge::SENT) {
            throw ValidationException::withMessages(['card_charge' => __('sales::card_machine.not_waiting')]);
        }

        if (! $this->drivers->for((string) $charge->terminal?->driver)->allowsByHand($charge)) {
            throw ValidationException::withMessages(['approval_code' => __('sales::card_machine.by_hand_too_soon', [
                'seconds' => CardTerminalDrivers::SILENT_SECONDS,
            ])]);
        }
    }

    public function cancel(CardCharge $charge, int $userId): CardCharge
    {
        return DB::transaction(function () use ($charge, $userId): CardCharge {
            $charge = CardCharge::query()->lockForUpdate()->findOrFail($charge->id);

            if ($charge->status !== CardCharge::SENT) {
                throw ValidationException::withMessages(['card_charge' => __('sales::card_machine.not_waiting')]);
            }

            $charge->update(['status' => CardCharge::CANCELLED, 'decided_by' => $userId, 'decided_at' => now()]);

            return $charge;
        });
    }

    /** "কার্ড মেশিন" পথের সারি (CARD) — না থাকলে null */
    public function cardModeId(): ?int
    {
        $id = TransferMode::query()->where('code', 'CARD')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** এই পদ্ধতিতে কি মেশিন বাঁধা? তাহলে কার্ডের টাকা চার্জ ছাড়া বিলে ওঠে না */
    public function requiresCharge(?PaymentMethod $method): bool
    {
        return $method !== null && CardTerminal::query()->active()->where('payment_method_id', $method->id)->exists();
    }

    /**
     * বিলের এক ভাগের চার্জ — অনুমোদিত, খরচ না হওয়া, এই পদ্ধতির মেশিনের, আর ঠিক এই অঙ্কের। লক করা থাকে, খরচ [[spend()]]-এ।
     *
     * ⓘ ডাকনেওয়ালার লেনদেনের ভেতরে ডাকতে হয় (বিল পাকা হওয়ার লেনদেন)।
     */
    public function claim(mixed $chargeId, ?PaymentMethod $method, string $amount): CardCharge
    {
        $charge = filled($chargeId)
            ? CardCharge::query()->with('terminal')->lockForUpdate()->find((int) $chargeId)
            : null;

        if ($charge === null) {
            throw ValidationException::withMessages(['payments' => __('sales::card_machine.charge_unknown')]);
        }

        if ($charge->status !== CardCharge::APPROVED) {
            throw ValidationException::withMessages(['payments' => __('sales::card_machine.charge_not_approved')]);
        }

        if ($charge->voucher_id !== null) {
            throw ValidationException::withMessages(['payments' => __('sales::card_machine.charge_used', ['code' => $charge->approval_code])]);
        }

        if ($method === null || (int) $charge->terminal?->payment_method_id !== (int) $method->id) {
            throw ValidationException::withMessages(['payments' => __('sales::card_machine.charge_other_method')]);
        }

        if (bccomp((string) $charge->amount, $amount, 2) !== 0) {
            throw ValidationException::withMessages(['payments' => __('sales::card_machine.charge_other_amount', [
                'charge' => bcadd((string) $charge->amount, '0', 2),
                'part' => bcadd($amount, '0', 2),
            ])]);
        }

        return $charge;
    }

    public function spend(CardCharge $charge, int $voucherId): void
    {
        $charge->update(['voucher_id' => $voucherId]);
    }

    /**
     * সই-যাচাই করে মেশিনের নিজের কোম্পানির ভেতরে চালানো — বিজ্ঞপ্তির ফেরত-খবরের একই পাহারা।
     *
     * @param  callable(CardTerminal): array{status: int, charge?: ?array{charge: string, amount: string, bill_no: string}}  $then
     * @return array{status: int, charge?: ?array{charge: string, amount: string, bill_no: string}}
     */
    private function asTerminal(string $companyPublicId, string $terminalPublicId, string $body, ?string $timestamp, ?string $signature, callable $then): array
    {
        $company = Company::query()->where('public_id', $companyPublicId)->first();

        if ($company === null) {
            return ['status' => 404];
        }

        return CompanyContext::forCompany((int) $company->id, function () use ($terminalPublicId, $body, $timestamp, $signature, $then): array {
            $terminal = CardTerminal::query()->active()->where('public_id', $terminalPublicId)->first();

            if ($terminal === null || $terminal->driver !== CardTerminalDrivers::SIGNED_CALLBACK) {
                return ['status' => 404];
            }

            if (! app(ProviderCallbacks::class)->signed($terminal->secret, $body, $timestamp, $signature)) {
                return ['status' => 401];
            }

            return $then($terminal);
        });
    }

    private function codeOk(string $code): bool
    {
        return preg_match('/^[A-Z0-9]{6}$/', $code) === 1;
    }

    private function last4Ok(string $last4): bool
    {
        return preg_match('/^\d{4}$/', $last4) === 1;
    }
}
