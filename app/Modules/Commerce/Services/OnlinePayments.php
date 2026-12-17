<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Modules\Accounts\Models\Voucher;
use App\Modules\Accounts\Services\MoneyAccountRule;
use App\Modules\Accounts\Services\StandardChart;
use App\Modules\Accounts\Services\VoucherService;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\OnlineRefund;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Payments\Bkash;
use App\Modules\Commerce\Payments\Gateway;
use App\Modules\Commerce\Payments\Nagad;
use App\Modules\Commerce\Payments\SslCommerz;
use App\Modules\Commerce\Payments\Verified;
use App\Modules\Commerce\Support\PaymentStatus;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\CardClearing;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * অনলাইনে টাকা নেওয়া — D3 (19 Dec 2026)।
 *
 * ⓘ ধাপ: [[start()]] (অঙ্ক আমাদের হিসাবে: বিক্রয় আদেশের মোট − আগে পাওয়া) → গেটওয়ে → ফেরা বা IPN → [[complete()]]।
 * ⛔ একবারই: সারিতে তালা, আগে থেকে "পাওয়া" হলে কিছুই নয়; (gateway, gateway_ref) অনন্য — একই লেনদেন দুই চেষ্টায় বসে না।
 *    ফেরা আর IPN একসাথে এলেও টাকা একবার বসে।
 * ⛔ এক ইঞ্জিন, হিসাব চালু থাকলে: রসিদ ভাউচার, কাউন্টারের কার্ড/MFS রসিদের হুবহু পথ — ডেবিট পদ্ধতির clearing খাত
 *    ([[CardClearing::accountFor()]]), ক্রেডিট গ্রাহকের পাওনা, বিক্রয় আদেশের বিপরীতে অগ্রিম, উৎস কাউন্টার — তাই settlement মিলানো
 *    আর সই [[CardSettlements]]-এর পর্দাতেই। হিসাব বা বিক্রয় বন্ধ থাকলে এই টেবিলটাই আদায়ের খাতা।
 * ⓘ খাতায় তোলা ব্যর্থ হলেও (যেমন সইয়ের নিয়ম) টাকার সারি থাকে — `receipt_voucher_id` ফাঁকা, কর্মী পরে [[book()]] আবার চালান।
 */
final class OnlinePayments
{
    /** ⓘ ঠিকানায় চেষ্টার নম্বরের জায়গা — রুটের আকারে মেলে, তাই route() দিয়ে বানানো যায়; [[start()]] আসল নম্বর বসায় */
    public const TRAN_SLOT = 'C000000ZZZZZZZZZZZZZZ';

    /** ⓘ যে গেটওয়েগুলোর চালক আছে ([[driver()]]) */
    public const DRIVERS = ['sslcommerz', 'bkash', 'nagad'];

    public function __construct(
        private readonly VoucherService $vouchers,
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
        private readonly Webhooks $hooks,
    ) {}

    public function driver(string $gateway): Gateway
    {
        return match ($gateway) {
            'sslcommerz' => app(SslCommerz::class),
            'bkash' => app(Bkash::class),
            'nagad' => app(Nagad::class),
            default => throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.no_gateway')]),
        };
    }

    /** ⓘ এই অর্ডারে এখনো কত বাকি — বিক্রয় আদেশের মোট − পাওয়া (ফেরত বাদে) */
    public function due(OnlineOrder $order): string
    {
        $total = (string) (SalesOrder::query()->whereKey($order->sales_order_id)->value('total') ?? '0');
        $paid = (string) OnlinePayment::query()->where('online_order_id', $order->id)->where('status', PaymentStatus::PAID->value)
            ->selectRaw('COALESCE(SUM(amount - refunded_amount), 0) as s')->value('s');

        $due = bcsub($total, $paid, 4);

        return bccomp($due, '0', 4) > 0 ? $due : '0';
    }

    /**
     * @param  array{success: string, fail: string, cancel: string, ipn: string}  $urls  [[TRAN_SLOT]]-এর জায়গায় আসল নম্বর বসে এখানে
     */
    public function start(OnlineOrder $order, PaymentGateway $account, array $urls): string
    {
        if (! $order->status->isOpen() || ! $account->is_active) {
            throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.closed')]);
        }

        $amount = $this->due($order);

        if (bccomp($amount, '0', 4) <= 0) {
            throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.nothing_due')]);
        }

        $payment = OnlinePayment::query()->create([
            'company_id' => $order->company_id,
            'online_order_id' => $order->id,
            'gateway_id' => $account->id,
            'gateway' => $account->gateway,
            'amount' => $amount,
            'currency' => 'BDT',
            'status' => PaymentStatus::STARTED,
            // ⓘ ৩০ অক্ষরের কম, কেবল অক্ষর-অঙ্ক (SSLCommerz-এর সীমা)
            'tran_id' => 'C'.now()->format('ymd').Str::upper(Str::random(14)),
        ]);

        $order->loadMissing('salesOrder');
        $urls = array_map(fn (string $u) => str_replace(self::TRAN_SLOT, $payment->tran_id, $u), $urls);

        $started = $this->driver($account->gateway)->start($account, $payment, [
            'name' => $order->ship_name,
            'phone' => $order->ship_phone,
            'address' => $order->ship_address,
            'area' => $order->ship_area,
            'order_no' => $order->salesOrder?->document_no,
        ], $urls);

        $payment->forceFill(['session_ref' => $started->sessionRef])->save();

        return $started->redirectUrl;
    }

    /**
     * ⓘ ফেরা বা IPN — গেটওয়ের সার্ভারে মিলিয়ে, একবারই বসানো। ফেরে চেষ্টাটা (অবস্থাসহ)।
     *
     * @param  array<string, mixed>  $input
     */
    public function complete(OnlinePayment $payment, array $input): OnlinePayment
    {
        if ($payment->status === PaymentStatus::PAID) {
            return $payment;
        }

        $account = PaymentGateway::query()->findOrFail($payment->gateway_id);
        // ⓘ গেটওয়ের সাথে কথা তালার বাইরে — নেটওয়ার্কের দেরিতে সারি আটকে থাকে না
        $verified = $this->driver($payment->gateway)->verify($account, $payment, $input);

        $done = DB::transaction(function () use ($payment, $verified) {
            $fresh = OnlinePayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($fresh->status === PaymentStatus::PAID) {
                return [$fresh, false];
            }

            if (! $verified->ok || ! $this->sameMoney($fresh, $verified)) {
                // ⓘ গেটওয়ে "হয়নি" বলল — কেবল শুরু-অবস্থার চেষ্টা ব্যর্থ হয়; পরে সত্যি টাকা এলে (IPN) তবুও বসে
                if ($fresh->status === PaymentStatus::STARTED) {
                    $fresh->update([
                        'status' => PaymentStatus::FAILED,
                        'failed_reason' => mb_substr((string) ($verified->reason ?? 'amount'), 0, 255),
                        'raw' => $this->clean($verified->raw),
                    ]);
                }

                return [$fresh, false];
            }

            // ⛔ একই গেটওয়ে-লেনদেন অন্য চেষ্টায় আগেই বসে থাকলে — দ্বিতীয়বার নয়
            if (OnlinePayment::query()->where('gateway', $fresh->gateway)->where('gateway_ref', $verified->gatewayRef)->whereKeyNot($fresh->id)->exists()) {
                $fresh->update(['status' => PaymentStatus::FAILED, 'failed_reason' => 'duplicate_gateway_ref']);

                return [$fresh, false];
            }

            $fresh->update([
                'status' => PaymentStatus::PAID,
                'gateway_ref' => $verified->gatewayRef,
                'failed_reason' => null,
                'raw' => $this->clean($verified->raw),
                'paid_at' => now(),
            ]);

            $order = OnlineOrder::query()->lockForUpdate()->findOrFail($fresh->online_order_id);

            if (bccomp($this->due($order), '0', 4) <= 0) {
                $order->update(['payment_state' => 'paid']);
            }

            return [$fresh, true];
        });

        [$fresh, $newlyPaid] = $done;

        if ($newlyPaid) {
            $this->book($fresh);
            $this->hooks->tell(OnlineOrder::query()->findOrFail($fresh->online_order_id), 'order.paid');
        }

        return $fresh;
    }

    /**
     * ⓘ হিসাব চালু থাকলে রসিদ ভাউচার — কাউন্টারের কার্ড/MFS রসিদের একই পথ। ব্যর্থ হলে টাকার সারি থাকে, কারণসহ।
     */
    public function book(OnlinePayment $payment): ?Voucher
    {
        if ($payment->status !== PaymentStatus::PAID || $payment->receipt_voucher_id !== null || ! $this->booksAreOn()) {
            return null;
        }

        try {
            return DB::transaction(function () use ($payment) {
                $fresh = OnlinePayment::query()->lockForUpdate()->findOrFail($payment->id);

                if ($fresh->receipt_voucher_id !== null) {
                    return null;
                }

                $order = OnlineOrder::query()->with('salesOrder')->findOrFail($fresh->online_order_id);
                $method = PaymentGateway::query()->with('paymentMethod')->findOrFail($fresh->gateway_id)->paymentMethod;
                $so = $order->salesOrder;

                if ($method === null || $so === null) {
                    throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.no_method')]);
                }

                $money = app(CardClearing::class)->accountFor($method);

                if ($money === null) {
                    $money = (int) $method->account_id;
                    app(MoneyAccountRule::class)->assert($money, false, 'payment_method_id');
                }

                $receivable = StandardChart::accountFor(StandardChart::RECEIVABLE);
                $narration = __('commerce::payment.narration', ['no' => $so->document_no, 'gateway' => $fresh->gateway, 'ref' => $fresh->gateway_ref]);

                $voucher = $this->vouchers->post($this->vouchers->create([
                    'type' => Voucher::RECEIPT,
                    'trx_date' => ($fresh->paid_at ?? now())->toDateString(),
                    'branch_id' => $so->branch_id,
                    'party_type' => 'customer',
                    'party_id' => $order->customer_id,
                    'instrument' => $method->code,
                    'instrument_no' => $fresh->gateway_ref,
                    'narration' => $narration,
                    'against_type' => SalesOrder::drillSourceType(),
                    'against_id' => $so->id,
                    'origin' => Voucher::ORIGIN_COUNTER,
                ], $this->vouchers->twoLineEntry(Voucher::RECEIPT, (int) $receivable->id, $money, (string) $fresh->amount, $narration)));

                $fresh->update(['receipt_voucher_id' => $voucher->id, 'failed_reason' => null]);

                return $voucher;
            });
        } catch (Throwable $e) {
            report($e);
            $payment->forceFill(['failed_reason' => mb_substr('books: '.$e->getMessage(), 0, 255)])->saveQuietly();

            return null;
        }
    }

    /**
     * ⭐ ফেরত — D3-২ (17 Dec 2026)। আংশিক বা পুরো; একই টাকার কয়েকবার, যতক্ষণ ফেরত ≤ পাওয়া।
     *
     * ⓘ আগে গেটওয়েকে বলা ([[Gateway::refund()]]); গেটওয়ে নিজে না পারলে (যেমন নগদ) কর্মী বণিক-পোর্টালে ফেরত দিয়ে তার নম্বর লেখেন
     *    (`$manualRef`) — নম্বর ছাড়া কিছুই লেখা হয় না। ⛔ গেটওয়েকে বলার আগে সারিতে তালা নয় (বাইরের ডাক), তাই পরে তালার ভিতরে আবার যাচাই।
     * ⓘ হিসাব চালু থাকলে পরিশোধ ভাউচার: ডেবিট গ্রাহকের পাওনা, ক্রেডিট টাকা যে খাতে বসেছিল (clearing) — রসিদের উল্টো;
     *    খাতায় না উঠলে ফেরতের সারি থাকে, কারণসহ (`books_note`)।
     */
    public function refund(OnlinePayment $payment, string $amount, string $reason, ?string $manualRef = null): OnlineRefund
    {
        $amount = bcadd(trim($amount), '0', 4);
        $left = bcsub((string) $payment->amount, (string) $payment->refunded_amount, 4);

        if ($payment->status !== PaymentStatus::PAID || bccomp($amount, '0', 4) <= 0 || bccomp($amount, $left, 4) > 0) {
            throw ValidationException::withMessages(['amount' => __('commerce::payment.refuse.refund_amount', ['left' => number_format((float) $left, 2)])]);
        }

        $account = PaymentGateway::query()->findOrFail($payment->gateway_id);
        $ref = $this->driver($payment->gateway)->refund($account, $payment, $amount, $reason);
        $byGateway = $ref !== null;
        $ref ??= filled($manualRef) ? mb_substr(trim((string) $manualRef), 0, 120) : null;

        if ($ref === null) {
            throw ValidationException::withMessages(['refund_ref' => __('commerce::payment.refuse.refund_ref')]);
        }

        $refund = DB::transaction(function () use ($payment, $amount, $reason, $ref, $byGateway) {
            $fresh = OnlinePayment::query()->lockForUpdate()->findOrFail($payment->id);
            $after = bcadd((string) $fresh->refunded_amount, $amount, 4);

            if ($fresh->status !== PaymentStatus::PAID || bccomp($after, (string) $fresh->amount, 4) > 0) {
                throw ValidationException::withMessages(['amount' => __('commerce::payment.refuse.refund_amount', ['left' => number_format((float) bcsub((string) $fresh->amount, (string) $fresh->refunded_amount, 4), 2)])]);
            }

            $full = bccomp($after, (string) $fresh->amount, 4) === 0;
            $fresh->update([
                'refunded_amount' => $after,
                'refund_ref' => $ref,
                'refunded_at' => now(),
                'status' => $full ? PaymentStatus::REFUNDED : PaymentStatus::PAID,
            ]);

            $order = OnlineOrder::query()->lockForUpdate()->findOrFail($fresh->online_order_id);
            $stillPaid = OnlinePayment::query()->where('online_order_id', $order->id)->where('status', PaymentStatus::PAID->value)->exists();
            $order->update(['payment_state' => $stillPaid && bccomp($this->due($order), '0', 4) <= 0 ? 'paid' : ($stillPaid ? 'unpaid' : 'refunded')]);

            return OnlineRefund::query()->create([
                'company_id' => $fresh->company_id,
                'online_payment_id' => $fresh->id,
                'amount' => $amount,
                'ref' => $ref,
                'by_gateway' => $byGateway,
                'reason' => mb_substr($reason, 0, 255),
                'created_by' => auth()->id(),
            ]);
        });

        $this->bookRefund($refund);

        return $refund;
    }

    /** ⓘ ফেরতের পরিশোধ ভাউচার — টাকা খাতায় উঠে থাকলেই; একবারই */
    public function bookRefund(OnlineRefund $refund): ?Voucher
    {
        $payment = OnlinePayment::query()->findOrFail($refund->online_payment_id);

        if ($refund->voucher_id !== null || $payment->receipt_voucher_id === null || ! $this->booksAreOn()) {
            return null;
        }

        try {
            return DB::transaction(function () use ($refund, $payment) {
                $fresh = OnlineRefund::query()->lockForUpdate()->findOrFail($refund->id);

                if ($fresh->voucher_id !== null) {
                    return null;
                }

                // ⓘ রসিদ যে খাতে টাকা ডেবিট করেছিল, ফেরত সেখান থেকেই — রসিদের নিজের লাইন থেকে পড়া, নতুন করে আন্দাজ নয়
                $receipt = Voucher::query()->with('lines')->findOrFail($payment->receipt_voucher_id);
                $receivable = (int) StandardChart::accountFor(StandardChart::RECEIVABLE)->id;
                $money = (int) $receipt->lines->first(fn ($line) => (int) $line->account_id !== $receivable && bccomp((string) $line->debit, '0', 4) > 0)?->account_id;

                if ($money === 0) {
                    throw ValidationException::withMessages(['amount' => __('commerce::payment.refuse.no_method')]);
                }

                $order = OnlineOrder::query()->with('salesOrder')->findOrFail($payment->online_order_id);
                $narration = __('commerce::payment.refund_narration', ['no' => $order->salesOrder?->document_no, 'gateway' => $payment->gateway, 'ref' => $fresh->ref]);

                $voucher = $this->vouchers->post($this->vouchers->create([
                    'type' => Voucher::PAYMENT,
                    'trx_date' => now()->toDateString(),
                    'branch_id' => $receipt->branch_id,
                    'party_type' => 'customer',
                    'party_id' => $order->customer_id,
                    'instrument' => $receipt->instrument,
                    'instrument_no' => $fresh->ref,
                    'narration' => $narration,
                    'origin' => Voucher::ORIGIN_COUNTER,
                ], $this->vouchers->twoLineEntry(Voucher::PAYMENT, $money, $receivable, (string) $fresh->amount, $narration)));

                $fresh->update(['voucher_id' => $voucher->id, 'books_note' => null]);

                return $voucher;
            });
        } catch (Throwable $e) {
            report($e);
            $refund->forceFill(['books_note' => mb_substr('books: '.$e->getMessage(), 0, 255)])->saveQuietly();

            return null;
        }
    }

    /** ⓘ হিসাব আর বিক্রয় দুটোই চালু — নইলে এই টেবিলটাই খাতা (কমার্স একা চলে) */
    public function booksAreOn(): bool
    {
        foreach (['accounts', 'sales'] as $code) {
            $module = $this->modules->get($code);

            if ($module === null || ! $this->switches->moduleIsOn($this->settings, $module)) {
                return false;
            }
        }

        return true;
    }

    private function sameMoney(OnlinePayment $payment, Verified $verified): bool
    {
        return $verified->amount !== null && is_numeric($verified->amount)
            && bccomp(bcadd($verified->amount, '0', 2), bcadd((string) $payment->amount, '0', 2), 2) === 0
            // ⛔ মুদ্রা গেটওয়েকে বলতেই হবে, আর চেষ্টার মুদ্রার সাথে মিলতে হবে — ফাঁকা মানে যাচাই হয়নি, তাই টাকা নয়
            //    (CO, 17 Dec 2026: আগে ফাঁকাকে BDT ধরা হত, তাই গেটওয়ে মুদ্রা না পাঠালে যাচাই হত না)
            && trim((string) $verified->currency) !== ''
            && strtoupper(trim((string) $verified->currency)) === strtoupper((string) $payment->currency);
    }

    /**
     * ⛔ গেটওয়ের উত্তর থেকে চাবি, টোকেন আর কার্ডের নম্বর বাদ — বাকিটা মিলানোর জন্য রাখা।
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function clean(array $raw): array
    {
        $drop = ['store_passwd', 'store_password', 'id_token', 'refresh_token', 'app_secret', 'password', 'card_no', 'card_number', 'verify_sign', 'verify_sign_sha2', 'cus_email'];

        return array_diff_key(array_slice($raw, 0, 80, true), array_flip($drop));
    }
}
