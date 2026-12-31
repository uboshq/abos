<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\OnlineMoneyBooks;
use App\Core\Engines\Approval\ApprovalEngine;
use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\Money;
use App\Core\Support\PaymentRecheckSteps;
use App\Models\Approval;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\OnlineRefund;
use App\Modules\Commerce\Models\OrderGiftCard;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Payments\Bkash;
use App\Modules\Commerce\Payments\Gateway;
use App\Modules\Commerce\Payments\Nagad;
use App\Modules\Commerce\Payments\RefundUnsure;
use App\Modules\Commerce\Payments\SslCommerz;
use App\Modules\Commerce\Payments\Verified;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Commerce\Support\PaymentStatus;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Models\SalesOrderLine;
use App\Modules\Sales\Services\CardClearing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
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

    /** ⓘ সইয়ের ছকের ঠিকানা — `commerce.refund` (module.php-র `approvals`) */
    public const MODULE = 'commerce';

    public const REFUND = 'refund';

    public function __construct(
        private readonly OnlineMoneyBooks $books,
        private readonly ModuleRegistry $modules,
        private readonly MenuSwitches $switches,
        private readonly SettingsService $settings,
        private readonly Webhooks $hooks,
        private readonly ApprovalEngine $approvals,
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

    /** ⓘ এই অর্ডারে এখনো কত বাকি — বিক্রয় আদেশের মোট + ডেলিভারি চার্জ (D4) − পাওয়া (ফেরত বাদে) − কুরিয়ারের তোলা */
    public function due(OnlineOrder $order): string
    {
        $total = bcadd((string) (SalesOrder::query()->whereKey($order->sales_order_id)->value('total') ?? '0'), (string) ($order->delivery_charge ?? '0'), 4);
        // ⭐ গ্যাপ ১২ — পাঠানোর আগে কমানো অংশ ([[OrderEdits]]) আর পাওনা নয়: লাইনের টাকার সেই ভাগ
        foreach (SalesOrderLine::query()->where('sales_order_id', $order->sales_order_id)->where('rejected_qty', '>', 0)->get() as $cut) {
            if (bccomp((string) $cut->ordered_qty, '0', 4) > 0) {
                $total = bcsub($total, bcdiv(bcmul((string) $cut->amount, (string) $cut->rejected_qty, 8), (string) $cut->ordered_qty, 4), 4);
            }
        }
        $paid = (string) OnlinePayment::query()->where('online_order_id', $order->id)->where('status', PaymentStatus::PAID->value)
            ->selectRaw('COALESCE(SUM(amount - refunded_amount), 0) as s')->value('s');
        // ⓘ D4: কুরিয়ার ক্যাশ অন ডেলিভারিতে যা তুলেছে ([[Shipments]])
        $collected = (string) Shipment::query()->where('online_order_id', $order->id)->selectRaw('COALESCE(SUM(collected), 0) as s')->value('s');

        // ⓘ D5ঘ: গিফট কার্ড / স্টোর ক্রেডিটে দেওয়া, কার্ডে ফেরত যায়নি ([[OrderGiftCards]])
        $cards = (string) OrderGiftCard::query()->where('online_order_id', $order->id)->whereNull('restore_move_id')
            ->selectRaw('COALESCE(SUM(amount), 0) as s')->value('s');

        // ⭐ গ্যাপ ৭০ — চেকআউটের কুপনে কাটা অংশ পাওনা নয় (খাতায় বিলের ক্রেডিট নোটে, বিক্রয়ের পথে)
        $total = bcsub($total, (string) ($order->coupon_discount ?? '0'), 4);
        $due = bcsub(bcsub(bcsub($total, $paid, 4), $collected, 4), $cards, 4);

        return bccomp($due, '0', 4) > 0 ? $due : '0';
    }

    /**
     * @param  array{success: string, fail: string, cancel: string, ipn: string}  $urls  [[TRAN_SLOT]]-এর জায়গায় আসল নম্বর বসে এখানে
     */
    public function start(OnlineOrder $order, PaymentGateway $account, array $urls): string
    {
        /*
         * ⛔ গ্যাপ ৩০-এর রিভিউ (Service Mgt) — চেষ্টা লেখা অর্ডারের সারির তালায়, খোলা কি না আর বাকি কত তার ভেতরে আবার দেখে:
         *    নিজে-বাতিল ([[UnpaidOrderCancels]]) সেই তালাতেই চলে, তাই বাতিলের মুহূর্তে নতুন চেষ্টা শুরু হয় না।
         * ⓘ গেটওয়ের সাথে কথা তালার বাইরে, নিচে।
         */
        $payment = DB::transaction(function () use ($order, $account): OnlinePayment {
            $fresh = OnlineOrder::query()->lockForUpdate()->findOrFail($order->id);

            if (! $fresh->status->isOpen() || ! $account->is_active) {
                throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.closed')]);
            }

            $amount = $this->due($fresh);

            if (bccomp($amount, '0', 4) <= 0) {
                throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.nothing_due')]);
            }

            return OnlinePayment::query()->create([
                'company_id' => $fresh->company_id,
                'online_order_id' => $fresh->id,
                'gateway_id' => $account->id,
                'gateway' => $account->gateway,
                'amount' => $amount,
                'currency' => 'BDT',
                'status' => PaymentStatus::STARTED,
                // ⓘ ২০ অক্ষর, কেবল অক্ষর-অঙ্ক — SSLCommerz-এর সীমা ৩০; নগদের সীমা লেখা পাওয়া যায়নি, "সংযোগ পরীক্ষা"-ও ২০-ই পাঠায়
                'tran_id' => 'C'.now()->format('ymd').Str::upper(Str::random(13)),
            ]);
        });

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

        return $verified->pending ? $this->keepWaiting($payment, $verified) : $this->settle($payment, $verified);
    }

    /**
     * ⭐ ক্রেতা টাকা দিয়ে ফেরেননি, বা উত্তর হারিয়েছে — সময় হওয়া চেষ্টাগুলো গেটওয়েতে আবার জিজ্ঞেস ([[PaymentRecheckSteps]])।
     * ⓘ "ব্যর্থ"-গুলোও: নকল ফেরা বা হারানো উত্তরে ব্যর্থ লেখা চেষ্টায় সত্যি টাকা থাকতে পারে। ⛔ অঙ্ক না মেলা আর দ্বিতীয়বার বসা
     *    চেষ্টা নয় — সেগুলো কর্মী মেলান।
     *
     * @return array{0: int, 1: int} কতগুলো জিজ্ঞেস হলো, কতগুলোয় টাকা পাওয়া গেল
     */
    public function recheckDue(int $limit = 100): array
    {
        $rows = PaymentRecheckSteps::due(OnlinePayment::query())
            ->whereIn('status', [PaymentStatus::STARTED->value, PaymentStatus::FAILED->value])
            ->where(fn (Builder $q) => $q->whereNull('failed_reason')->orWhere(fn (Builder $w) => $w
                ->where('failed_reason', 'not like', 'amount_mismatch%')->where('failed_reason', 'not like', 'duplicate%')))
            ->orderBy('id')->limit($limit)->get();
        $asked = 0;
        $paid = 0;

        foreach ($rows as $row) {
            $step = (int) $row->rechecks;

            if (! PaymentRecheckSteps::claim(OnlinePayment::query()->whereKey($row->id), $step)) {
                continue;
            }

            $asked++;

            try {
                $paid += $this->recheck($row, PaymentRecheckSteps::isLast($step))->status === PaymentStatus::PAID ? 1 : 0;
            } catch (Throwable $e) {
                // ⓘ একটার ভুলে বাকিগুলো থামে না
                report($e);
            }
        }

        return [$asked, $paid];
    }

    public function recheck(OnlinePayment $payment, bool $last = false): OnlinePayment
    {
        $account = PaymentGateway::query()->findOrFail($payment->gateway_id);
        $verified = $this->driver($payment->gateway)->recheck($account, $payment);

        // ⓘ শেষবারেও গেটওয়ে কিছু বলেনি — চেষ্টা আর খোলা থাকে না, কারণ লেখা থাকে
        return $verified->pending && ! $last ? $this->keepWaiting($payment, $verified) : $this->settle($payment, $verified);
    }

    /** ⓘ এখনো ঠিক হয়নি — অবস্থা বদলায় না; উত্তর হারালে দাগ থাকে, যাতে ক্রেতা দুবার টাকা না দেন আর অর্ডার নিজে বাতিল না হয় */
    private function keepWaiting(OnlinePayment $payment, Verified $verified): OnlinePayment
    {
        if (str_ends_with((string) $verified->reason, 'no_answer') || $verified->reason === 'validator_down') {
            OnlinePayment::query()->whereKey($payment->id)->where('status', PaymentStatus::STARTED->value)
                ->update(['failed_reason' => PaymentRecheckSteps::WAITING.$verified->reason]);
        }

        return $payment->fresh() ?? $payment;
    }

    /** ⓘ গত দুই ঘণ্টার কোনো চেষ্টার উত্তর হারিয়েছে — ততক্ষণে তিনবার জিজ্ঞেস হয়ে যায়; তারপর ক্রেতা আবার দিতে পারেন */
    public function isWaiting(OnlineOrder $order): bool
    {
        return OnlinePayment::query()->where('online_order_id', $order->id)->where('status', PaymentStatus::STARTED->value)
            ->where('failed_reason', 'like', PaymentRecheckSteps::WAITING.'%')->where('created_at', '>', now()->subHours(2)->subMinutes(10))->exists();
    }

    private function settle(OnlinePayment $payment, Verified $verified): OnlinePayment
    {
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
                        // ⓘ টাকা-২ (CO রিভিউ ৪) — গেটওয়ে "হয়েছে" বলল কিন্তু অঙ্ক/মুদ্রা মেলেনি: কত এসেছিল লেখা থাকে, কর্মী মেলান
                        'failed_reason' => mb_substr($verified->ok
                            ? 'amount_mismatch: '.trim((string) $verified->amount).' '.trim((string) $verified->currency)
                            : (string) ($verified->reason ?? 'amount'), 0, 255),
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

            // ⭐ টাকা-২ (CO রিভিউ ৪) — অর্ডারে তালা আগে: এই টাকার আগে কত বাকি ছিল। কার্ড বা অন্য চেষ্টায় আগেই শোধ হয়ে থাকলে
            //    টাকা তবুও সত্যি (গেটওয়ে কেটেছে) — বসে, কিন্তু বাড়তিটা লেখা থাকে, কর্মী ফেরত দেন; চুপচাপ দুবার নয়
            $order = OnlineOrder::query()->lockForUpdate()->findOrFail($fresh->online_order_id);
            /*
             * ⛔ গ্যাপ ৩০-এর রিভিউ — বাতিল অর্ডারে দেরিতে টাকা এল (ফেরার পাতায় "হয়নি", তারপর সত্যি IPN; বা ছেড়ে যাওয়া চেষ্টা):
             *    টাকা সত্যি, তাই বসে — কিন্তু পুরোটাই বাড়তি (ফেরতের দাগ, অর্ডারের পাতায়), অর্ডারের টাকার অবস্থায় হাত নয়, "paid" খবরও নয়।
             */
            $cancelled = $order->status === OnlineOrderStatus::CANCELLED;
            $over = $cancelled ? (string) $fresh->amount : bcsub((string) $fresh->amount, $this->due($order), 4);
            // ⭐ গ্যাপ ৬৮ — গেটওয়ে কত রাখল (গেটওয়ের কথা, নইলে পদ্ধতির হার)
            [$fee, $feeFrom] = app(GatewayFees::class)->for($fresh, $verified);

            $fresh->update([
                'status' => PaymentStatus::PAID,
                'gateway_ref' => $verified->gatewayRef,
                'failed_reason' => null,
                'overpaid' => bccomp($over, '0', 4) > 0 ? $over : null,
                'gateway_fee' => $fee,
                'gateway_fee_from' => $feeFrom,
                'raw' => $this->clean($verified->raw),
                'paid_at' => now(),
            ]);

            if (! $cancelled && bccomp($this->due($order), '0', 4) <= 0) {
                $order->update(['payment_state' => 'paid']);
            }

            return [$fresh, true, $cancelled];
        });

        [$fresh, $newlyPaid] = $done;

        if ($newlyPaid) {
            $this->book($fresh);

            if (! ($done[2] ?? false)) {
                $this->hooks->tell(OnlineOrder::query()->findOrFail($fresh->online_order_id), 'order.paid');
            }
        }

        return $fresh;
    }

    /**
     * ⓘ হিসাব চালু থাকলে রসিদ ভাউচার — কাউন্টারের কার্ড/MFS রসিদের একই পথ। ব্যর্থ হলে টাকার সারি থাকে, কারণসহ।
     */
    public function book(OnlinePayment $payment): ?Model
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
                    $this->books->assertMoneyAccount($money);
                }

                $narration = __('commerce::payment.narration', ['no' => $so->document_no, 'gateway' => $fresh->gateway, 'ref' => $fresh->gateway_ref]);

                $voucher = $this->books->receipt([
                    'trx_date' => ($fresh->paid_at ?? now())->toDateString(),
                    'branch_id' => $so->branch_id,
                    'party_type' => 'customer',
                    'party_id' => $order->customer_id,
                    'instrument' => $method->code,
                    'instrument_no' => $fresh->gateway_ref,
                    'against_type' => SalesOrder::drillSourceType(),
                    'against_id' => $so->id,
                ], $money, (string) $fresh->amount, $narration);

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
     * ⭐ ফেরত — D3-২ (17 Dec 2026)। আংশিক বা পুরো; একই টাকার কয়েকবার, যতক্ষণ ফেরত (অপেক্ষার ফেরতসহ) ≤ পাওয়া।
     *
     * ⭐ সই — মালিকের নিয়ম "সব জায়গায় সই, সুইচে চালু/বন্ধ" (CO, 17 Dec 2026): কোম্পানির ছক ধরলে (`commerce.refund`) ফেরতের সারি
     *    অপেক্ষায় বসে, গেটওয়েকে কিছুই বলা হয় না; শেষ সইয়ে [[applySigned()]] চালায়, "না"-তে কিছুই না। ছক না ধরলে সরাসরি।
     * ⓘ গেটওয়ে নিজে না পারলে (যেমন নগদ) বণিক-পোর্টালের নম্বর লাগে — সরাসরি পথে নম্বর ছাড়া কিছুই লেখা হয় না; সইয়ের পথে নম্বর
     *    আগে দেওয়া না থাকলে সারি "নম্বরের অপেক্ষায়" থাকে, কর্মী পরে লেখেন ([[recordRef()]])।
     * ⓘ হিসাব চালু থাকলে পরিশোধ ভাউচার: ডেবিট গ্রাহকের পাওনা, ক্রেডিট টাকা যে খাতে বসেছিল (clearing) — রসিদের উল্টো।
     */
    public function refund(OnlinePayment $payment, string $amount, string $reason, ?string $manualRef = null): OnlineRefund
    {
        $amount = bcadd(trim($amount), '0', 4);
        $this->assertRoom($payment, $amount);
        $manualRef = filled($manualRef) ? mb_substr(trim((string) $manualRef), 0, 120) : null;

        if ($this->approvals->requires(self::MODULE, self::REFUND, $amount, class_basename(OnlineRefund::class))) {
            $row = DB::transaction(function () use ($payment, $amount, $reason, $manualRef) {
                OnlinePayment::query()->lockForUpdate()->findOrFail($payment->id);
                $this->assertRoom($payment->fresh() ?? $payment, $amount);

                $row = OnlineRefund::query()->create([
                    'company_id' => $payment->company_id, 'online_payment_id' => $payment->id, 'amount' => $amount, 'ref' => $manualRef,
                    'by_gateway' => false, 'reason' => mb_substr($reason, 0, 255), 'status' => OnlineRefund::PENDING, 'created_by' => auth()->id(),
                ]);

                $approval = $this->approvals->request(document: $row, module: self::MODULE, action: self::REFUND, amount: $amount,
                    reason: $reason, userId: auth()->id());

                // ⓘ ছক এইমাত্র বন্ধ হলো — সরাসরি পথে, ছক বন্ধের নিয়মে
                if ($approval !== null) {
                    $row->forceFill(['approval_id' => $approval->id])->save();
                }

                return $row;
            });

            return $row->approval_id !== null || ! $this->claim($row, OnlineRefund::PENDING) ? $row : $this->carry($row, true);
        }

        // ⛔ টাকা-২ (CO রিভিউ ৪) — গেটওয়েকে বলার আগে তালায় জায়গা ধরে রাখা ("পাঠানো হচ্ছে" সারি): একসাথে দুটো ফেরত দুবার
        //    গেটওয়েতে যায় না — দ্বিতীয়টা জায়গা না পেয়ে ফেরে, টাকা বেরোনোর আগেই
        $row = DB::transaction(function () use ($payment, $amount, $reason, $manualRef) {
            $fresh = OnlinePayment::query()->lockForUpdate()->findOrFail($payment->id);
            $this->assertRoom($fresh, $amount);

            return OnlineRefund::query()->create([
                'company_id' => $fresh->company_id, 'online_payment_id' => $fresh->id, 'amount' => $amount, 'ref' => $manualRef,
                'by_gateway' => false, 'reason' => mb_substr($reason, 0, 255), 'status' => OnlineRefund::SENDING, 'created_by' => auth()->id(),
            ]);
        });

        try {
            $account = PaymentGateway::query()->findOrFail($payment->gateway_id);
            // ⛔ পোর্টালের নম্বর দেওয়া মানে টাকা সেখানেই ফেরত গেছে — গেটওয়েকে আবার বললে ক্রেতা দুবার পেতেন
            $ref = $manualRef === null ? $this->driver($payment->gateway)->refund($account, $payment, $amount, $reason) : null;
        } catch (RefundUnsure $e) {
            return $this->unsure($row, $e);
        } catch (Throwable $e) {
            $row->forceFill(['status' => OnlineRefund::REJECTED, 'decided_at' => now(), 'books_note' => mb_substr('gateway: '.$e->getMessage(), 0, 255)])->save();

            throw $e;
        }
        $byGateway = $ref !== null;
        $ref ??= $manualRef;

        if ($ref === null) {
            $row->forceFill(['status' => OnlineRefund::REJECTED, 'decided_at' => now()])->save();

            throw ValidationException::withMessages(['refund_ref' => __('commerce::payment.refuse.refund_ref')]);
        }

        return $this->finish($row, $payment, $amount, $reason, $ref, $byGateway);
    }

    /**
     * ⛔ ফেরত পাঠানো হয়েছে, উত্তর আসেনি — "হয়নি" নয়: জায়গা ধরা থাকে, তাই আবার চাপলে দ্বিতীয় ফেরত যায় না; কর্মী পোর্টালে
     *    দেখে (না গেলে সেখানেই দিয়ে) নম্বর লেখেন ([[recordRef()]])।
     */
    private function unsure(OnlineRefund $row, RefundUnsure $e): OnlineRefund
    {
        report($e);
        $row->forceFill(['status' => OnlineRefund::AWAITING_REF, 'decided_at' => now(), 'books_note' => OnlineRefund::NO_ANSWER])->save();

        return $row;
    }

    /** ⓘ শেষ সই বা "না" — [[ApplyTheSignedRefund]] থেকে */
    public function applySigned(Approval $approval): void
    {
        $row = OnlineRefund::query()->withoutGlobalScopes()->where('company_id', $approval->company_id)->whereKey($approval->approvable_id)->first();

        if ($row === null || $row->status !== OnlineRefund::PENDING) {
            return;
        }

        if ($approval->status === Approval::REJECTED) {
            $row->forceFill(['status' => OnlineRefund::REJECTED, 'decided_at' => now()])->save();

            return;
        }

        // ⛔ টাকা-২ (CO রিভিউ ৪) — সইয়ের খবর দুবার এলে (বা একসাথে) গেটওয়েকে একবারই: সারিটা "অপেক্ষা" থেকে "পাঠানো হচ্ছে"-তে
        //    যে নিতে পারে, কেবল সে চালায়
        if ($approval->status === Approval::APPROVED && $this->claim($row, OnlineRefund::PENDING)) {
            try {
                $this->carry($row, false);
            } catch (Throwable $e) {
                report($e);
                $row->forceFill(['status' => OnlineRefund::AWAITING_REF, 'decided_at' => now(), 'books_note' => mb_substr('refund: '.$e->getMessage(), 0, 255)])->save();
            }
            $approval->markUsed();
        }
    }

    /** ⓘ সই হওয়া ফেরত, গেটওয়ে নিজে পারেনি — বণিক-পোর্টালে ফেরত দিয়ে কর্মীর লেখা নম্বর */
    public function recordRef(OnlineRefund $row, string $ref): OnlineRefund
    {
        $ref = mb_substr(trim($ref), 0, 120);

        // ⓘ পাঠানোর মাঝপথে সার্ভার থেমে গেলে সারি "পাঠানো হচ্ছে"-তেই আটকে থাকত — তখনো পথ এটাই: পোর্টালে দেখে নম্বর
        if ($row->isStuck()) {
            $row->forceFill(['status' => OnlineRefund::AWAITING_REF, 'books_note' => OnlineRefund::NO_ANSWER])->save();
        }

        // ⛔ টাকা-২ (CO রিভিউ ৪) — নম্বর দুবার জমা পড়লে ফেরত দুবার গোনা হয় না: সারিটা একজনই নেয়
        if ($row->status !== OnlineRefund::AWAITING_REF || $ref === '' || ! $this->claim($row, OnlineRefund::AWAITING_REF)) {
            throw ValidationException::withMessages(['refund_ref' => __('commerce::payment.refuse.refund_ref')]);
        }

        $payment = OnlinePayment::query()->findOrFail($row->online_payment_id);

        try {
            return $this->finish($row, $payment, (string) $row->amount, (string) $row->reason, $ref, false);
        } catch (Throwable $e) {
            $row->forceFill(['status' => OnlineRefund::AWAITING_REF])->save();

            throw $e;
        }
    }

    /**
     * ⓘ সই পাওয়া (বা ছক এইমাত্র বন্ধ) ফেরত চালানো — গেটওয়েকে বলা; না পারলে আগে দেওয়া পোর্টাল-নম্বর; তাও না থাকলে নম্বরের অপেক্ষা।
     * ⛔ গেটওয়ে ভাঙলেও সই হারায় না — সারি নম্বরের অপেক্ষায়, কারণসহ।
     */
    private function carry(OnlineRefund $row, bool $mustFinish): OnlineRefund
    {
        $payment = OnlinePayment::query()->findOrFail($row->online_payment_id);
        $ref = null;

        try {
            $account = PaymentGateway::query()->findOrFail($payment->gateway_id);
            // ⛔ নম্বর আগে দেওয়া থাকলে টাকা পোর্টালেই ফেরত গেছে — গেটওয়েকে আবার নয়
            $ref = $row->ref === null ? $this->driver($payment->gateway)->refund($account, $payment, (string) $row->amount, (string) $row->reason) : null;
        } catch (RefundUnsure $e) {
            return $this->unsure($row, $e);
        } catch (Throwable $e) {
            report($e);
            $row->forceFill(['books_note' => mb_substr('gateway: '.$e->getMessage(), 0, 255)])->save();
        }

        $byGateway = $ref !== null;
        $ref ??= $row->ref;

        if ($ref === null) {
            if ($mustFinish) {
                $row->forceFill(['status' => OnlineRefund::REJECTED, 'decided_at' => now()])->save();

                throw ValidationException::withMessages(['refund_ref' => __('commerce::payment.refuse.refund_ref')]);
            }

            $row->forceFill(['status' => OnlineRefund::AWAITING_REF, 'decided_at' => now()])->save();

            return $row;
        }

        return $this->finish($row, $payment, (string) $row->amount, (string) $row->reason, $ref, $byGateway);
    }

    /** ⓘ টাকা সত্যি ফিরেছে — টাকার সারি, অর্ডার আর ফেরতের সারি একসাথে, তালায়; তারপর খাতা */
    private function finish(?OnlineRefund $row, OnlinePayment $payment, string $amount, string $reason, string $ref, bool $byGateway): OnlineRefund
    {
        $refund = DB::transaction(function () use ($row, $payment, $amount, $reason, $ref, $byGateway) {
            $fresh = OnlinePayment::query()->lockForUpdate()->findOrFail($payment->id);

            // ⛔ টাকা-২ — একই ফেরতের সারি দ্বিতীয়বার শেষ হয় না (তালার ভেতরে আবার দেখা)
            if ($row !== null && OnlineRefund::query()->whereKey($row->id)->lockForUpdate()->value('status') === OnlineRefund::DONE) {
                return $row->fresh() ?? $row;
            }
            $after = bcadd((string) $fresh->refunded_amount, $amount, 4);

            if ($fresh->status !== PaymentStatus::PAID || bccomp($after, (string) $fresh->amount, 4) > 0) {
                throw ValidationException::withMessages(['amount' => __('commerce::payment.refuse.refund_amount', ['left' => Money::format(bcsub((string) $fresh->amount, (string) $fresh->refunded_amount, 4), 2)])]);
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

            $values = ['ref' => $ref, 'by_gateway' => $byGateway, 'status' => OnlineRefund::DONE, 'decided_at' => now(), 'books_note' => null];

            if ($row !== null) {
                $row->forceFill($values)->save();

                return $row;
            }

            return OnlineRefund::query()->create($values + [
                'company_id' => $fresh->company_id, 'online_payment_id' => $fresh->id, 'amount' => $amount,
                'reason' => mb_substr($reason, 0, 255), 'created_by' => auth()->id(),
            ]);
        });

        $this->bookRefund($refund);

        return $refund->fresh() ?? $refund;
    }

    /** ⓘ টাকা-২ — সারিটা `from` অবস্থা থেকে "পাঠানো হচ্ছে"-তে, এক বাক্যে; অন্য কেউ আগে নিলে false */
    private function claim(OnlineRefund $row, string $from): bool
    {
        $taken = OnlineRefund::query()->withoutGlobalScopes()->whereKey($row->id)->where('status', $from)
            ->update(['status' => OnlineRefund::SENDING]) === 1;
        if ($taken) {
            $row->status = OnlineRefund::SENDING;
        }

        return $taken;
    }

    /** ⛔ পাওয়ার বেশি নয় — আগে ফেরত আর সইয়ের বা নম্বরের অপেক্ষার ফেরতও গোনা */
    private function assertRoom(OnlinePayment $payment, string $amount): void
    {
        $waiting = (string) OnlineRefund::query()->where('online_payment_id', $payment->id)
            ->whereIn('status', [OnlineRefund::PENDING, OnlineRefund::AWAITING_REF, OnlineRefund::SENDING])->sum('amount');
        $left = bcsub(bcsub((string) $payment->amount, (string) $payment->refunded_amount, 4), $waiting, 4);

        if ($payment->status !== PaymentStatus::PAID || bccomp($amount, '0', 4) <= 0 || bccomp($amount, $left, 4) > 0) {
            throw ValidationException::withMessages(['amount' => __('commerce::payment.refuse.refund_amount', ['left' => Money::format(bccomp(Money::of($left), '0', 4) === 1 ? $left : '0', 2)])]);
        }
    }

    /** ⓘ ফেরতের পরিশোধ ভাউচার — টাকা খাতায় উঠে থাকলেই; একবারই */
    public function bookRefund(OnlineRefund $refund): ?Model
    {
        $payment = OnlinePayment::query()->findOrFail($refund->online_payment_id);

        if ($refund->status !== OnlineRefund::DONE || $refund->voucher_id !== null || $payment->receipt_voucher_id === null || ! $this->booksAreOn()) {
            return null;
        }

        try {
            return DB::transaction(function () use ($refund, $payment) {
                $fresh = OnlineRefund::query()->lockForUpdate()->findOrFail($refund->id);

                if ($fresh->voucher_id !== null) {
                    return null;
                }

                // ⓘ রসিদ যে খাতে টাকা ডেবিট করেছিল, ফেরত সেখান থেকেই — রসিদের নিজের লাইন থেকে পড়া, নতুন করে আন্দাজ নয়
                $receipt = $this->books->receiptMoneyLine((int) $payment->receipt_voucher_id);

                if ($receipt === null) {
                    throw ValidationException::withMessages(['amount' => __('commerce::payment.refuse.no_method')]);
                }

                $order = OnlineOrder::query()->with('salesOrder')->findOrFail($payment->online_order_id);
                $narration = __('commerce::payment.refund_narration', ['no' => $order->salesOrder?->document_no, 'gateway' => $payment->gateway, 'ref' => $fresh->ref]);

                $voucher = $this->books->payment([
                    'trx_date' => now()->toDateString(),
                    'branch_id' => $receipt['branch_id'],
                    'party_type' => 'customer',
                    'party_id' => $order->customer_id,
                    'instrument' => $receipt['instrument'],
                    'instrument_no' => $fresh->ref,
                ], $receipt['account_id'], (string) $fresh->amount, $narration);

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

        return $this->books->isAvailable();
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
    public function clean(array $raw): array
    {
        $drop = ['store_passwd', 'store_password', 'id_token', 'refresh_token', 'app_secret', 'password', 'card_no', 'card_number', 'verify_sign', 'verify_sign_sha2', 'cus_email'];

        return array_diff_key(array_slice($raw, 0, 80, true), array_flip($drop));
    }
}
