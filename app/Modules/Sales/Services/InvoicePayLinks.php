<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\OnlineMoneyBooks;
use App\Core\Contracts\OnlinePaymentGateways;
use App\Core\Contracts\OnlinePaymentRecheck;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\DocumentStatus;
use App\Core\Support\PaymentRecheckSteps;
use App\Modules\Sales\Models\InvoicePayLink;
use App\Modules\Sales\Models\InvoiceWebPayment;
use App\Modules\Sales\Models\SalesInvoice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * ⭐ সাধারণ বিলের অনলাইন পরিশোধ (মালিকের "গ", ২ জানুয়ারি ২০২৭) — একটাই গেটওয়ে ইঞ্জিন ([[OnlinePaymentGateways]]), বিলের নিজের লিংক।
 *
 * ⓘ কোম্পানির সুইচ `sales.online_pay`, শুরুতে বন্ধ; গেটওয়ে বসানো না থাকলে সুইচ চালু হলেও কিছু দেখা যায় না।
 * ⓘ লিংকে কোনো অঙ্ক নেই — গ্রাহক যখন দেন তখনকার বাকিই অঙ্ক ([[SalesInvoice::dueAmount()]]), তাই মাঝে নগদে কিছু দিলে বেশি চাওয়া হয় না।
 * ⛔ টাকা ধরা হয় কেবল গেটওয়ের সার্ভার নিশ্চিত করলে, আর অঙ্ক ও মুদ্রা আমাদের সারির সাথে মিললে; এক লেনদেন একবারই।
 * ⓘ রসিদ বসে বিলের বিপরীতে। এর মধ্যে বিল শোধ বা বাতিল হয়ে গেলে টাকা গ্রাহকের অগ্রিম — সত্যি টাকা কখনো হারায় না।
 */
final class InvoicePayLinks
{
    public const SWITCH = 'sales.online_pay';

    public const LINK_DAYS = 30;

    /** ফেরার ঠিকানায় চেষ্টার নম্বরের জায়গা — রুটের ছাঁচে মেলে, তাই route() বানাতে পারে */
    public const TRAN_SLOT = 'S000000ZZZZZZZZZZZZZ';

    public const TRAN_SHAPE = 'S[0-9]{6}[A-Z0-9]{13}';

    public function __construct(
        private readonly OnlinePaymentGateways $gateways,
        private readonly OnlineMoneyBooks $books,
        private readonly SettingsService $settings,
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
    ) {}

    public function isOn(): bool
    {
        return (bool) $this->settings->get(self::SWITCH, false) && $this->gateways->choices() !== [];
    }

    /** এই বিলের লিংক দেওয়া যায় কি */
    public function offeredFor(SalesInvoice $invoice): bool
    {
        return $this->isOn() && $this->owes($invoice);
    }

    /**
     * নতুন লিংক; টোকেনটা একবারই হাতে আসে, খাতায় কেবল তার ছাপ।
     *
     * @return array{0: InvoicePayLink, 1: string}
     */
    public function open(SalesInvoice $invoice, ?int $by = null): array
    {
        if (! $this->isOn()) {
            throw ValidationException::withMessages(['pay_link' => __('sales::online_pay.refuse.off')]);
        }

        if (! $this->owes($invoice)) {
            throw ValidationException::withMessages(['pay_link' => __('sales::online_pay.refuse.nothing_owed')]);
        }

        $token = Str::random(40);
        $link = InvoicePayLink::query()->forceCreate([
            'company_id' => $invoice->company_id,
            'branch_id' => $invoice->branch_id,
            'sales_invoice_id' => $invoice->id,
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(self::LINK_DAYS),
            'created_by' => $by,
        ]);

        return [$link, $token];
    }

    /** টোকেনের লিংক, যেকোনো কোম্পানির — কোম্পানি বসায় দরজা ([[\App\Http\Middleware\TokenDoor]]) */
    public function forToken(string $token): ?InvoicePayLink
    {
        return preg_match('/^[A-Za-z0-9]{40}$/', $token) === 1
            ? InvoicePayLink::acrossAllCompanies()->where('token_hash', hash('sha256', $token))->first() : null;
    }

    public function forTran(string $tran): ?InvoiceWebPayment
    {
        return preg_match('/^'.self::TRAN_SHAPE.'$/', $tran) === 1
            ? InvoiceWebPayment::acrossAllCompanies()->where('tran_id', $tran)->first() : null;
    }

    /** ⓘ শাখার দেয়াল ছাড়া — লিংকের নিজের বিল, কোম্পানি মিলিয়ে */
    public function invoiceOf(InvoicePayLink $link): SalesInvoice
    {
        return SalesInvoice::query()->withoutGlobalScopes()->where('company_id', $link->company_id)->findOrFail($link->sales_invoice_id);
    }

    public function owes(SalesInvoice $invoice): bool
    {
        return in_array($invoice->status, DocumentStatus::POSTED, true) && $invoice->deleted_at === null
            && bccomp($this->payable($invoice), '0', 2) > 0;
    }

    /**
     * গ্রাহকের কাছে এখন যতটা চাওয়া যায় — গেটওয়ে পয়সার দুই ঘর পর্যন্ত নেয়।
     *
     * ⛔ যে টাকা এসে গেছে অথচ খাতায় এখনো ওঠেনি (মাস বন্ধ, খাত বসানো নেই) তা বাদ — নইলে একই টাকা দুবার চাওয়া হত।
     */
    public function payable(SalesInvoice $invoice): string
    {
        $waiting = (string) (InvoiceWebPayment::query()->where('status', InvoiceWebPayment::PAID)->whereNull('receipt_voucher_id')
            ->whereIn('pay_link_id', InvoicePayLink::query()->where('sales_invoice_id', $invoice->id)->select('id'))->sum('amount') ?: '0');
        $left = bcsub($invoice->dueAmount(), $waiting, 2);

        return bccomp($left, '0', 2) > 0 ? $left : '0.00';
    }

    /**
     * গেটওয়েতে একটা চেষ্টা শুরু; গ্রাহককে কোথায় পাঠাতে হবে ফেরায়।
     *
     * @param  array{success: string, fail: string, cancel: string, ipn: string}  $urls  [[TRAN_SLOT]]-এর জায়গায় নম্বর বসে
     */
    public function start(InvoicePayLink $link, int $gatewayId, array $urls): string
    {
        $choice = collect($this->gateways->choices())->firstWhere('id', $gatewayId);

        if (! $this->isOn() || $choice === null) {
            throw ValidationException::withMessages(['gateway' => __('sales::online_pay.refuse.off')]);
        }

        $invoice = $this->invoiceOf($link);

        if (! $link->isOpen() || ! $this->owes($invoice)) {
            throw ValidationException::withMessages(['gateway' => __('sales::online_pay.refuse.nothing_owed')]);
        }

        $payment = InvoiceWebPayment::query()->forceCreate([
            'company_id' => $link->company_id,
            'pay_link_id' => $link->id,
            'gateway_id' => $gatewayId,
            'gateway' => (string) $choice['gateway'],
            'amount' => $this->payable($invoice),
            'currency' => 'BDT',
            'status' => InvoiceWebPayment::STARTED,
            'tran_id' => 'S'.now()->format('ymd').Str::upper(Str::random(13)),
        ]);

        $customer = $invoice->customer;
        $started = $this->gateways->start($gatewayId, ['tran_id' => $payment->tran_id, 'amount' => (string) $payment->amount, 'currency' => $payment->currency], [
            'name' => (string) ($customer->name_en ?? ''),
            'phone' => (string) ($customer->phone ?? ''),
            'order_no' => (string) $invoice->document_no,
        ], array_map(fn (string $u): string => str_replace(self::TRAN_SLOT, $payment->tran_id, $u), $urls));

        $payment->forceFill(['session_ref' => $started['session_ref']])->save();

        return $started['redirect'];
    }

    /**
     * গ্রাহক ফিরলেন বা গেটওয়ের সার্ভার জানাল — গেটওয়েকে জিজ্ঞেস করে মেলানো, একবারই খাতায়।
     *
     * @param  array<string, mixed>  $input
     */
    public function complete(InvoiceWebPayment $payment, array $input): InvoiceWebPayment
    {
        if ($payment->status === InvoiceWebPayment::PAID) {
            return $payment;
        }

        // ⓘ তালার বাইরে জিজ্ঞেস — ধীর নেটওয়ার্ক সারি আটকে রাখে না
        $answer = $this->gateways->verify((int) $payment->gateway_id, $this->attemptOf($payment), $input);

        return ($answer['pending'] ?? false) ? $this->keepWaiting($payment, $answer) : $this->settle($payment, $answer);
    }

    /**
     * টাকা দিয়ে যিনি আর ফেরেননি — গেটওয়েকে আবার জিজ্ঞেস ([[PaymentRecheckSteps]])।
     *
     * @return array{0: int, 1: int} কয়টা জিজ্ঞেস, কয়টা পাওয়া গেল
     */
    public function recheckDue(int $limit = 100): array
    {
        $rows = PaymentRecheckSteps::due(InvoiceWebPayment::query())->whereIn('status', [InvoiceWebPayment::STARTED, InvoiceWebPayment::FAILED])
            ->where(fn (Builder $q) => $q->whereNull('failed_reason')->orWhere(fn (Builder $w) => $w
                ->where('failed_reason', 'not like', 'amount_mismatch%')->where('failed_reason', 'not like', 'duplicate%')))
            ->orderBy('id')->limit($limit)->get();
        [$asked, $paid] = [0, 0];

        foreach ($rows as $row) {
            $step = $row->rechecks;

            if (! PaymentRecheckSteps::claim(InvoiceWebPayment::query()->whereKey($row->id), $step)) {
                continue;
            }

            $asked++;

            try {
                $answer = app(OnlinePaymentRecheck::class)->recheck((int) $row->gateway_id, $this->attemptOf($row));
                $after = $answer['pending'] && ! PaymentRecheckSteps::isLast($step) ? $this->keepWaiting($row, $answer) : $this->settle($row, $answer);
                $paid += $after->status === InvoiceWebPayment::PAID ? 1 : 0;
            } catch (Throwable $e) {
                report($e);
            }
        }

        // ⓘ টাকা এসেছে অথচ তখন খাতা নেয়নি (মাস বন্ধ, খাত বসানো নেই) — কারণ সারলে নিজেই ওঠে
        InvoiceWebPayment::query()->where('status', InvoiceWebPayment::PAID)->whereNull('receipt_voucher_id')
            ->orderBy('id')->limit($limit)->get()->each(fn (InvoiceWebPayment $row) => $this->book($row));

        return [$asked, $paid];
    }

    /** @return array{tran_id: string, amount: string, currency: string, session_ref: ?string, gateway_ref: ?string} */
    private function attemptOf(InvoiceWebPayment $payment): array
    {
        return ['tran_id' => $payment->tran_id, 'amount' => (string) $payment->amount, 'currency' => $payment->currency,
            'session_ref' => $payment->session_ref, 'gateway_ref' => $payment->gateway_ref];
    }

    /** @param array{reason: ?string} $answer */
    private function keepWaiting(InvoiceWebPayment $payment, array $answer): InvoiceWebPayment
    {
        InvoiceWebPayment::query()->whereKey($payment->id)->where('status', InvoiceWebPayment::STARTED)
            ->update(['failed_reason' => mb_substr(PaymentRecheckSteps::WAITING.(string) $answer['reason'], 0, 255)]);

        return $payment->fresh() ?? $payment;
    }

    /** @param array{ok: bool, gateway_ref: ?string, amount: ?string, currency: ?string, reason: ?string, raw: array<string, mixed>, pending?: bool} $answer */
    private function settle(InvoiceWebPayment $payment, array $answer): InvoiceWebPayment
    {
        $fresh = DB::transaction(function () use ($payment, $answer): InvoiceWebPayment {
            $row = InvoiceWebPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($row->status === InvoiceWebPayment::PAID) {
                return $row;
            }

            $ref = trim((string) ($answer['gateway_ref'] ?? ''));
            $why = match (true) {
                ! $answer['ok'] => (string) ($answer['reason'] ?? 'not_paid'),
                ! $this->sameMoney($row, $answer) => 'amount_mismatch: '.trim((string) $answer['amount']).' '.trim((string) $answer['currency']),
                $ref !== '' && InvoiceWebPayment::acrossAllCompanies()->where('gateway', $row->gateway)->where('gateway_ref', $ref)->whereKeyNot($row->id)->exists() => 'duplicate_gateway_ref',
                default => null,
            };

            $row->update($why !== null
                ? ['status' => InvoiceWebPayment::FAILED, 'failed_reason' => mb_substr($why, 0, 255), 'raw' => $answer['raw']]
                : ['status' => InvoiceWebPayment::PAID, 'gateway_ref' => $ref === '' ? null : $ref, 'failed_reason' => null, 'raw' => $answer['raw'], 'paid_at' => now()]);

            return $row;
        });

        $this->book($fresh);

        return $fresh->fresh() ?? $fresh;
    }

    /** রসিদ, একবারই। ব্যর্থ হলে টাকার সারি থাকে, কারণসহ; পরের রোজকার জিজ্ঞাসায় আবার চেষ্টা। */
    public function book(InvoiceWebPayment $payment): void
    {
        if ($payment->status !== InvoiceWebPayment::PAID || $payment->receipt_voucher_id !== null || ! $this->booksAreOn()) {
            return;
        }

        try {
            DB::transaction(function () use ($payment): void {
                $row = InvoiceWebPayment::query()->lockForUpdate()->findOrFail($payment->id);

                if ($row->receipt_voucher_id !== null) {
                    return;
                }

                $money = $this->gateways->moneyAccount((int) $row->gateway_id);

                if ($money === null) {
                    throw ValidationException::withMessages(['gateway' => __('sales::online_pay.refuse.no_money_account')]);
                }

                $this->books->assertMoneyAccount($money['account_id']);
                // ⓘ বিলের সারিতে তালা — একই বিলের দুই রসিদ একসাথে হলে দ্বিতীয়টা কমে যাওয়া বাকি দেখে
                $link = InvoicePayLink::query()->findOrFail($row->pay_link_id);
                SalesInvoice::query()->withoutGlobalScopes()->whereKey($link->sales_invoice_id)->lockForUpdate()->value('id');
                $invoice = $this->invoiceOf($link);
                $fits = in_array($invoice->status, DocumentStatus::POSTED, true) && bccomp($invoice->dueAmount(), (string) $row->amount, 2) >= 0;

                $voucher = $this->books->receipt([
                    'trx_date' => ($row->paid_at ?? now())->toDateString(),
                    'branch_id' => $invoice->branch_id,
                    'party_type' => 'customer',
                    'party_id' => $invoice->customer_id,
                    'instrument' => $money['instrument'],
                    'instrument_no' => $row->gateway_ref,
                ] + ($fits ? ['against_type' => SalesInvoice::drillSourceType(), 'against_id' => $invoice->id] : []),
                    $money['account_id'], (string) $row->amount,
                    __($fits ? 'sales::online_pay.narration' : 'sales::online_pay.narration_advance', ['no' => $invoice->document_no, 'gateway' => $row->gateway, 'ref' => $row->gateway_ref]));

                $row->update(['receipt_voucher_id' => $voucher->getKey(), 'failed_reason' => null]);
            });
        } catch (Throwable $e) {
            report($e);
            InvoiceWebPayment::query()->whereKey($payment->id)->update(['failed_reason' => mb_substr('books: '.$e->getMessage(), 0, 255)]);
        }
    }

    /** @param array{amount: ?string, currency: ?string} $answer */
    private function sameMoney(InvoiceWebPayment $payment, array $answer): bool
    {
        return is_numeric($answer['amount'])
            && bccomp(bcadd((string) $answer['amount'], '0', 2), bcadd((string) $payment->amount, '0', 2), 2) === 0
            && strtoupper(trim((string) $answer['currency'])) === strtoupper($payment->currency);
    }

    private function booksAreOn(): bool
    {
        $module = $this->modules->get('accounts');

        return $module !== null && $this->switches->moduleIsOn($this->settings, $module) && $this->books->isAvailable();
    }
}
