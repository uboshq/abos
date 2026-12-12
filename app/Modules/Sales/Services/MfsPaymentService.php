<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Notifications\ProviderCallbacks;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\TransferMode;
use App\Modules\Sales\Models\MfsGateway;
use App\Modules\Sales\Models\MfsPayment;
use App\Modules\Sales\Support\MfsGatewayDrivers;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ বিকাশ/নগদ/রকেটের অনলাইন চেকআউট — মালিক, ১২ ডিসেম্বর ২০২৬: "সবভাবেই যাতে করা যায়" (কার্ড মেশিনের যমজ, [[CardChargeService]])।
 *
 * ── ধাপ ─────────────────────────────────────────────────────────────
 *   ১. কাউন্টার চেকআউট খোলে ([[start()]]): অঙ্ক সার্ভার ঠিক করে; পথ ([[MfsGatewayDriver::create()]]) লিংক বা QR দেয়।
 *   ২. প্রদানকারী (বা মাঝের সংযোগ) ফল পাঠায় ([[report()]]) — সই-করা; চুক্তি বিজ্ঞপ্তির ফেরত-খবরের হুবহু
 *      ([[ProviderCallbacks::signed()]]): X-ABOS-Timestamp + X-ABOS-Signature: sha256=hex(HMAC(timestamp + "." + body, পথের চাবি))।
 *   ৩. জোড়া নেই (`manual`) — গ্রাহক নিজের ফোনে পে-বিল করেন, ক্যাশিয়ার TrxID হাতে লেখেন ([[byHand()]])।
 *   ৪. বিল পাকা হওয়ার সময় পরিশোধটা ঠিক একটা রসিদে খরচ হয় ([[claim()]], [[spend()]]); রসিদের নম্বর = প্রদানকারীর TrxID,
 *      পথ = পে-বিল ([[payBillModeId()]])।
 *
 * ── ⛔ নিয়ম ─────────────────────────────────────────────────────────
 *   · অঙ্ক পয়সা পর্যন্ত মিলতে হবে — না মিললে কিছুই বসে না।
 *   · ফল একবারই — একই ফল আবার এলে কিছু বদলায় না, অন্য ফল এলে ৪০৯।
 *   · একটা TrxID একটা পরিশোধে, একটা পরিশোধ একটা রসিদে।
 *   · কেবল MFS হিসাব — নগদ বা ব্যাংকের পদ্ধতিতে এই পথ নেই; বন্ধ পথের টাকা বিলে ওঠে না।
 */
final class MfsPaymentService
{
    private const AMOUNT = '/^\d{1,10}(\.\d{1,2})?$/';

    private const TRX = '/^[A-Z0-9]{8,20}$/';

    private const MSISDN = '/^(?:\+?88)?(01\d{9})$/';

    public function __construct(private readonly MfsGatewayDrivers $drivers) {}

    /**
     * @return array{payment: MfsPayment, checkout: array{url: ?string, qr: ?string}}
     */
    public function start(int $gatewayId, string $amount, string $billNo, int $userId): array
    {
        $gateway = MfsGateway::query()->with('paymentMethod')->find($gatewayId);

        if ($gateway === null) {
            throw ValidationException::withMessages(['mfs_gateway_id' => __('sales::mfs_gateway.unknown_gateway')]);
        }

        $this->assertOpen($gateway, 'mfs_gateway_id');

        $amount = trim($amount);

        if (preg_match(self::AMOUNT, $amount) !== 1 || bccomp($amount, '0', 2) <= 0) {
            throw ValidationException::withMessages(['amount' => __('sales::mfs_gateway.bad_amount')]);
        }

        $billNo = trim($billNo);

        if ($billNo === '' || mb_strlen($billNo) > 40) {
            throw ValidationException::withMessages(['bill_no' => __('sales::mfs_gateway.bad_bill_no')]);
        }

        $driver = $this->drivers->for((string) $gateway->driver);

        $payment = MfsPayment::query()->create([
            'mfs_gateway_id' => $gateway->id,
            'bill_no' => $billNo,
            'amount' => bcadd($amount, '0', 4),
            'status' => MfsPayment::PENDING,
            'requested_by' => $userId,
        ]);

        $checkout = $driver->create($payment);
        $payment->update(['checkout' => $checkout['url'] ?? $checkout['qr']]);

        return ['payment' => $payment, 'checkout' => $checkout];
    }

    /**
     * প্রদানকারীর ফল — `{"payment": "...", "status": "paid|failed|cancelled", "amount": "30000.00", "trx_id": "BK7A3XQ9LM",
     * "msisdn": "01712345678"}`।
     *
     * @return array{status: int}
     */
    public function report(string $companyPublicId, string $gatewayPublicId, string $body, ?string $timestamp, ?string $signature): array
    {
        return $this->asGateway($companyPublicId, $gatewayPublicId, $body, $timestamp, $signature, function (MfsGateway $gateway) use ($body): array {
            $in = json_decode($body, true);
            $outcomes = [MfsPayment::PAID, MfsPayment::FAILED, MfsPayment::CANCELLED];

            if (! is_array($in) || ! is_string($in['payment'] ?? null) || ! in_array($in['status'] ?? null, $outcomes, true)) {
                return ['status' => 422];
            }

            $paid = $in['status'] === MfsPayment::PAID;
            $amount = is_string($in['amount'] ?? null) ? $in['amount'] : '';
            $trx = is_string($in['trx_id'] ?? null) ? strtoupper(trim($in['trx_id'])) : '';
            $msisdn = is_string($in['msisdn'] ?? null) ? $this->masked($in['msisdn']) : null;

            if ($paid && ! $this->trxOk($trx)) {
                return ['status' => 422];
            }

            if (is_string($in['msisdn'] ?? null) && $msisdn === null) {
                return ['status' => 422];
            }

            return DB::transaction(function () use ($gateway, $in, $paid, $amount, $trx, $msisdn): array {
                $payment = MfsPayment::query()
                    ->where('mfs_gateway_id', $gateway->id)
                    ->where('public_id', $in['payment'])
                    ->lockForUpdate()
                    ->first();

                if ($payment === null) {
                    return ['status' => 404];
                }

                // ⛔ অঙ্ক পয়সা পর্যন্ত — পরিশোধেও, ব্যর্থতাতেও (অন্য চেকআউটের ফল ভুল সারিতে বসা আটকায়)
                if (preg_match(self::AMOUNT, $amount) !== 1 || bccomp($amount, (string) $payment->amount, 2) !== 0) {
                    return ['status' => 422];
                }

                if ($payment->status !== MfsPayment::PENDING) {
                    $same = $payment->status === $in['status'] && (! $paid || $payment->provider_trx_id === $trx);

                    return ['status' => $same ? 200 : 409];
                }

                // ⛔ একটা TrxID একটা পরিশোধেই — অন্য চেকআউটে আগে বসে থাকলে ৪০৯
                if ($paid && $this->trxTaken((int) $gateway->id, $trx)) {
                    return ['status' => 409];
                }

                $payment->update([
                    'status' => $in['status'],
                    'provider_trx_id' => $paid ? $trx : null,
                    'payer_msisdn' => $msisdn,
                    'decided_at' => now(),
                ]);

                return ['status' => 200];
            });
        });
    }

    /** জোড়া নেই — গ্রাহকের ফোনের TrxID ক্যাশিয়ার হাতে লেখেন */
    public function byHand(MfsPayment $payment, string $trx, ?string $msisdn, int $userId): MfsPayment
    {
        $trx = strtoupper(trim($trx));

        if (! $this->trxOk($trx)) {
            throw ValidationException::withMessages(['trx_id' => __('sales::mfs_gateway.bad_trx')]);
        }

        $masked = null;

        if (filled($msisdn)) {
            $masked = $this->masked((string) $msisdn);

            if ($masked === null) {
                throw ValidationException::withMessages(['msisdn' => __('sales::mfs_gateway.bad_msisdn')]);
            }
        }

        return DB::transaction(function () use ($payment, $trx, $masked, $userId): MfsPayment {
            $payment = MfsPayment::query()->with('gateway')->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== MfsPayment::PENDING) {
                throw ValidationException::withMessages(['mfs_payment' => __('sales::mfs_gateway.not_waiting')]);
            }

            if (! $this->drivers->for((string) $payment->gateway?->driver)->allowsByHand($payment)) {
                throw ValidationException::withMessages(['trx_id' => __('sales::mfs_gateway.by_hand_not_here')]);
            }

            if ($this->trxTaken((int) $payment->mfs_gateway_id, $trx)) {
                throw ValidationException::withMessages(['trx_id' => __('sales::mfs_gateway.trx_used', ['trx' => $trx])]);
            }

            $payment->update([
                'status' => MfsPayment::PAID,
                'provider_trx_id' => $trx,
                'payer_msisdn' => $masked,
                'by_hand' => true,
                'decided_by' => $userId,
                'decided_at' => now(),
            ]);

            return $payment;
        });
    }

    public function cancel(MfsPayment $payment, int $userId): MfsPayment
    {
        return DB::transaction(function () use ($payment, $userId): MfsPayment {
            $payment = MfsPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== MfsPayment::PENDING) {
                throw ValidationException::withMessages(['mfs_payment' => __('sales::mfs_gateway.not_waiting')]);
            }

            $payment->update(['status' => MfsPayment::CANCELLED, 'decided_by' => $userId, 'decided_at' => now()]);

            return $payment;
        });
    }

    /** "পে-বিল / সরাসরি" পথের সারি (PAY_BILL) — না থাকলে null */
    public function payBillModeId(): ?int
    {
        $id = TransferMode::query()->where('code', 'PAY_BILL')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** এই পদ্ধতিতে কি জোড়া পথ বাঁধা? তাহলে পে-বিলের টাকা পরিশোধ ছাড়া বিলে ওঠে না — হাতে লেখা TrxID-তে নয় */
    public function requiresPayment(?PaymentMethod $method): bool
    {
        return $method !== null && MfsGateway::query()->active()
            ->where('payment_method_id', $method->id)
            ->where('driver', MfsGatewayDrivers::SIGNED_CALLBACK)
            ->exists();
    }

    /**
     * বিলের এক ভাগের পরিশোধ — পরিশোধিত, খরচ না হওয়া, চালু পথের, এই পদ্ধতির, আর ঠিক এই অঙ্কের। লক করা থাকে, খরচ [[spend()]]-এ।
     *
     * ⓘ ডাকনেওয়ালার লেনদেনের ভেতরে ডাকতে হয় (বিল পাকা হওয়ার লেনদেন)।
     */
    public function claim(mixed $paymentId, ?PaymentMethod $method, string $amount): MfsPayment
    {
        $payment = filled($paymentId)
            ? MfsPayment::query()->with('gateway.paymentMethod')->lockForUpdate()->find((int) $paymentId)
            : null;

        if ($payment === null || $payment->gateway === null) {
            throw ValidationException::withMessages(['payments' => __('sales::mfs_gateway.payment_unknown')]);
        }

        if ($payment->status !== MfsPayment::PAID) {
            throw ValidationException::withMessages(['payments' => __('sales::mfs_gateway.payment_not_paid')]);
        }

        if ($payment->voucher_id !== null) {
            throw ValidationException::withMessages(['payments' => __('sales::mfs_gateway.trx_used', ['trx' => $payment->provider_trx_id])]);
        }

        $this->assertOpen($payment->gateway, 'payments');

        if ($method === null || (int) $payment->gateway->payment_method_id !== (int) $method->id) {
            throw ValidationException::withMessages(['payments' => __('sales::mfs_gateway.payment_other_method')]);
        }

        if (bccomp((string) $payment->amount, $amount, 2) !== 0) {
            throw ValidationException::withMessages(['payments' => __('sales::mfs_gateway.payment_other_amount', [
                'payment' => bcadd((string) $payment->amount, '0', 2),
                'part' => bcadd($amount, '0', 2),
            ])]);
        }

        return $payment;
    }

    public function spend(MfsPayment $payment, int $voucherId): void
    {
        $payment->update(['voucher_id' => $voucherId]);
    }

    /** দাতার নম্বর — কেবল শেষ ৩ অঙ্ক থাকে (01712345678 → ********678); ভুল নম্বরে null */
    public function masked(string $msisdn): ?string
    {
        $digits = preg_replace('/[\s-]/', '', trim($msisdn)) ?? '';

        if (preg_match(self::MSISDN, $digits, $m) !== 1) {
            return null;
        }

        return str_repeat('*', 8).substr($m[1], -3);
    }

    /** ⛔ পথ চালু, পদ্ধতি চালু, আর পদ্ধতিটা MFS — নগদ বা ব্যাংকে এই পথ নেই */
    private function assertOpen(MfsGateway $gateway, string $field): void
    {
        $method = $gateway->paymentMethod;

        if (! $gateway->is_active || $method === null || ! $method->is_active) {
            throw ValidationException::withMessages([$field => __('sales::mfs_gateway.gateway_off')]);
        }

        if ($method->kind !== 'mfs') {
            throw ValidationException::withMessages([$field => __('sales::mfs_gateway.not_mfs')]);
        }
    }

    private function trxTaken(int $gatewayId, string $trx): bool
    {
        return MfsPayment::query()->where('mfs_gateway_id', $gatewayId)->where('provider_trx_id', $trx)->exists();
    }

    private function trxOk(string $trx): bool
    {
        return preg_match(self::TRX, $trx) === 1;
    }

    /**
     * সই-যাচাই করে পথের নিজের কোম্পানির ভেতরে চালানো — বিজ্ঞপ্তির ফেরত-খবরের একই পাহারা।
     *
     * @param  callable(MfsGateway): array{status: int}  $then
     * @return array{status: int}
     */
    private function asGateway(string $companyPublicId, string $gatewayPublicId, string $body, ?string $timestamp, ?string $signature, callable $then): array
    {
        $company = Company::query()->where('public_id', $companyPublicId)->first();

        if ($company === null) {
            return ['status' => 404];
        }

        return CompanyContext::forCompany((int) $company->id, function () use ($gatewayPublicId, $body, $timestamp, $signature, $then): array {
            $gateway = MfsGateway::query()->active()->where('public_id', $gatewayPublicId)->first();

            if ($gateway === null || $gateway->driver !== MfsGatewayDrivers::SIGNED_CALLBACK) {
                return ['status' => 404];
            }

            if (! app(ProviderCallbacks::class)->signed($gateway->secret, $body, $timestamp, $signature)) {
                return ['status' => 401];
            }

            return $then($gateway);
        });
    }
}
