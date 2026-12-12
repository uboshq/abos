<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Notifications\ProviderCallbacks;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\MasterData\Models\PaymentMethod;
use App\Modules\MasterData\Models\TransferMode;
use App\Modules\Sales\Models\QrNoticeSource;
use App\Modules\Sales\Models\QrPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * ⭐ বাংলা QR ধাপ গ — ব্যাংকের "টাকা এল" খবরেই বিল মেটে (১২ ডিসেম্বর ২০২৬; কার্ড মেশিন আর MFS-এর একই ছাঁচ,
 *   [[CardChargeService]], [[MfsPaymentService]])।
 *
 * ── ধাপ ─────────────────────────────────────────────────────────────
 *   ১. কাউন্টার বিলের QR চায় ([[start()]]): অঙ্ক আর বিল নম্বর সার্ভার বসায় ([[PaymentMethod::billQr()]]); QR ১০ মিনিট চলে।
 *      একই বিলের নতুন QR পুরনোটা বাতিল করে।
 *   ২. ব্যাংক (বা মাঝের সংযোগ) খবর পাঠায় ([[report()]]) — সই-করা; চুক্তি বিজ্ঞপ্তির ফেরত-খবরের হুবহু
 *      ([[ProviderCallbacks::signed()]]): X-ABOS-Timestamp + X-ABOS-Signature: sha256=hex(HMAC(timestamp + "." + body, উৎসের চাবি))।
 *      খবর মেলে বিল নম্বর + পয়সা পর্যন্ত অঙ্ক + পদ্ধতি দিয়ে।
 *   ৩. বিল পাকা হওয়ার সময় পরিশোধিত QR ঠিক একটা রসিদে খরচ হয় ([[claim()]], [[spend()]]); রসিদের নম্বর = ব্যাংকের রেফারেন্স,
 *      পথ = বাংলা QR ([[banglaQrModeId()]])।
 *
 * ── ⛔ নিয়ম ─────────────────────────────────────────────────────────
 *   · অঙ্ক পয়সা পর্যন্ত মিলতে হবে — না মিললে কিছুই বসে না।
 *   · একই খবর আবার এলে কিছু বদলায় না; অন্য ফল, বা একই রেফারেন্স অন্য বিলে — ৪০৯।
 *   · অপেক্ষায় কোনো QR না থাকলে (মেয়াদ গেছে, বা কখনো ছিল না) খবরটা হারায় না — `orphan` সারি, দিনশেষের মেলানোর জন্য।
 *   · মেয়াদ পেরোনো QR-এর টাকা বিলে ওঠে না।
 *   · নগদের পদ্ধতিতে বাংলা QR নেই।
 */
final class QrPaymentService
{
    public const LIFETIME_MINUTES = 10;

    private const AMOUNT = '/^\d{1,10}(\.\d{1,2})?$/';

    private const REF = '/^[A-Z0-9]{6,40}$/';

    private const PAYER = '/^[0-9A-Za-z]{4,34}$/';

    /**
     * @return array{payment: QrPayment, payload: string}
     */
    public function start(int $methodId, string $amount, string $billNo, int $userId): array
    {
        $method = PaymentMethod::query()->active()->find($methodId);

        if ($method === null) {
            throw ValidationException::withMessages(['payment_method_id' => __('sales::bangla_qr.unknown_method')]);
        }

        if (! in_array($method->kind, ['bank', 'mfs'], true)) {
            throw ValidationException::withMessages(['payment_method_id' => __('sales::qr_notice.not_bank_or_mfs')]);
        }

        $amount = trim($amount);
        $billNo = trim($billNo);

        try {
            $payload = $method->billQr($amount, $billNo);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['payment_method_id' => __('sales::'.$e->getMessage())]);
        }

        $payment = DB::transaction(function () use ($method, $amount, $billNo, $payload, $userId): QrPayment {
            // ⓘ একই বিলের আগের অপেক্ষার QR বাতিল — গ্রাহকের ফোনে দুটো চলতি QR থাকে না
            QrPayment::query()
                ->where('payment_method_id', $method->id)
                ->where('bill_no', $billNo)
                ->where('status', QrPayment::PENDING)
                ->lockForUpdate()
                ->get()
                ->each(fn (QrPayment $old) => $old->update(['status' => QrPayment::CANCELLED, 'decided_at' => now()]));

            return QrPayment::query()->create([
                'payment_method_id' => $method->id,
                'bill_no' => $billNo,
                'amount' => bcadd($amount, '0', 4),
                'payload' => $payload,
                'payload_hash' => hash('sha256', $payload),
                'status' => QrPayment::PENDING,
                'expires_at' => now()->addMinutes(self::LIFETIME_MINUTES),
                'requested_by' => $userId,
            ]);
        });

        return ['payment' => $payment, 'payload' => $payload];
    }

    /**
     * ব্যাংকের খবর — `{"bill_no": "POS-1-3307", "amount": "44839.00", "status": "paid|failed", "bank_ref": "IBL2612120001",
     * "payer": "20501234567"}`।
     *
     * @return array{status: int}
     */
    public function report(string $companyPublicId, string $sourcePublicId, string $body, ?string $timestamp, ?string $signature): array
    {
        return $this->asSource($companyPublicId, $sourcePublicId, $body, $timestamp, $signature, function (QrNoticeSource $source) use ($body): array {
            $in = json_decode($body, true);

            if (! is_array($in) || ! is_string($in['bill_no'] ?? null) || ! in_array($in['status'] ?? null, [QrPayment::PAID, QrPayment::FAILED], true)) {
                return ['status' => 422];
            }

            $paid = $in['status'] === QrPayment::PAID;
            $billNo = trim($in['bill_no']);
            $amount = is_string($in['amount'] ?? null) ? $in['amount'] : '';
            $ref = is_string($in['bank_ref'] ?? null) ? strtoupper(trim($in['bank_ref'])) : '';
            $payer = null;

            if ($billNo === '' || mb_strlen($billNo) > 25 || preg_match(self::AMOUNT, $amount) !== 1 || bccomp($amount, '0', 2) <= 0) {
                return ['status' => 422];
            }

            if ($paid && preg_match(self::REF, $ref) !== 1) {
                return ['status' => 422];
            }

            if (is_string($in['payer'] ?? null)) {
                $payer = $this->masked($in['payer']);

                if ($payer === null) {
                    return ['status' => 422];
                }
            }

            $methodId = (int) $source->payment_method_id;

            return DB::transaction(function () use ($methodId, $paid, $billNo, $amount, $ref, $payer): array {
                // ⓘ এই রেফারেন্স আগে এসেছে? — একই খবর আবার হলে ঠিক আছে, অন্য বিলের বা অন্য অঙ্কের হলে ৪০৯
                if ($paid) {
                    $seen = QrPayment::query()->where('payment_method_id', $methodId)->where('bank_ref', $ref)->lockForUpdate()->first();

                    if ($seen !== null) {
                        $same = $seen->bill_no === $billNo && bccomp((string) $seen->amount, $amount, 2) === 0;

                        return ['status' => $same ? 200 : 409];
                    }
                }

                $waiting = QrPayment::query()
                    ->where('payment_method_id', $methodId)
                    ->where('bill_no', $billNo)
                    ->where('status', QrPayment::PENDING)
                    ->where('expires_at', '>', now())
                    ->latest('id')
                    ->lockForUpdate()
                    ->first();

                if ($waiting === null) {
                    // ⓘ এই বিলের QR আগেই অন্য ফল পেয়েছে — অন্য ফল মানে ৪০৯
                    $decided = QrPayment::query()
                        ->where('payment_method_id', $methodId)
                        ->where('bill_no', $billNo)
                        ->whereIn('status', [QrPayment::PAID, QrPayment::FAILED])
                        ->latest('id')
                        ->first();

                    if ($decided !== null) {
                        $same = ! $paid && $decided->status === QrPayment::FAILED && bccomp((string) $decided->amount, $amount, 2) === 0;

                        return ['status' => $same ? 200 : 409];
                    }

                    if (! $paid) {
                        return ['status' => 404];
                    }

                    // ⛔ টাকা এসেছে কিন্তু অপেক্ষায় QR নেই — খবরটা হারায় না, মেলানোর জন্য থাকে
                    QrPayment::query()->create([
                        'payment_method_id' => $methodId,
                        'bill_no' => $billNo,
                        'amount' => bcadd($amount, '0', 4),
                        'status' => QrPayment::ORPHAN,
                        'bank_ref' => $ref,
                        'payer_account' => $payer,
                        'decided_at' => now(),
                    ]);

                    return ['status' => 202];
                }

                // ⛔ অঙ্ক পয়সা পর্যন্ত — QR-এ যা বসানো, ব্যাংক ঠিক তাই নিয়েছে
                if (bccomp($amount, (string) $waiting->amount, 2) !== 0) {
                    return ['status' => 422];
                }

                $waiting->update([
                    'status' => $paid ? QrPayment::PAID : QrPayment::FAILED,
                    'bank_ref' => $paid ? $ref : null,
                    'payer_account' => $payer,
                    'decided_at' => now(),
                ]);

                return ['status' => 200];
            });
        });
    }

    public function cancel(QrPayment $payment, int $userId): QrPayment
    {
        return DB::transaction(function () use ($payment, $userId): QrPayment {
            $payment = QrPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->status !== QrPayment::PENDING) {
                throw ValidationException::withMessages(['qr_payment' => __('sales::qr_notice.not_waiting')]);
            }

            $payment->update(['status' => QrPayment::CANCELLED, 'decided_by' => $userId, 'decided_at' => now()]);

            return $payment;
        });
    }

    /** "বাংলা QR" পথের সারি (BANGLA_QR) — না থাকলে null */
    public function banglaQrModeId(): ?int
    {
        $id = TransferMode::query()->where('code', 'BANGLA_QR')->value('id');

        return $id === null ? null : (int) $id;
    }

    /** এই পদ্ধতিতে কি ব্যাংকের খবর জোড়া? তাহলে বাংলা QR-এর টাকা পরিশোধিত QR ছাড়া বিলে ওঠে না */
    public function requiresPayment(?PaymentMethod $method): bool
    {
        return $method !== null && QrNoticeSource::query()->active()
            ->where('payment_method_id', $method->id)
            ->where('driver', QrNoticeSource::SIGNED_CALLBACK)
            ->exists();
    }

    /**
     * বিলের এক ভাগের QR — পরিশোধিত, খরচ না হওয়া, এই পদ্ধতির, আর ঠিক এই অঙ্কের। লক করা থাকে, খরচ [[spend()]]-এ।
     *
     * ⓘ ডাকনেওয়ালার লেনদেনের ভেতরে ডাকতে হয় (বিল পাকা হওয়ার লেনদেন)।
     */
    public function claim(mixed $paymentId, ?PaymentMethod $method, string $amount): QrPayment
    {
        $payment = filled($paymentId) ? QrPayment::query()->lockForUpdate()->find((int) $paymentId) : null;

        if ($payment === null) {
            throw ValidationException::withMessages(['payments' => __('sales::qr_notice.payment_unknown')]);
        }

        if ($payment->hasLapsed() || $payment->status === QrPayment::EXPIRED) {
            throw ValidationException::withMessages(['payments' => __('sales::qr_notice.expired', ['minutes' => self::LIFETIME_MINUTES])]);
        }

        if ($payment->status !== QrPayment::PAID) {
            throw ValidationException::withMessages(['payments' => __('sales::qr_notice.not_paid')]);
        }

        if ($payment->voucher_id !== null) {
            throw ValidationException::withMessages(['payments' => __('sales::qr_notice.ref_used', ['ref' => $payment->bank_ref])]);
        }

        if ($method === null || (int) $payment->payment_method_id !== (int) $method->id) {
            throw ValidationException::withMessages(['payments' => __('sales::qr_notice.other_method')]);
        }

        if (bccomp((string) $payment->amount, $amount, 2) !== 0) {
            throw ValidationException::withMessages(['payments' => __('sales::qr_notice.other_amount', [
                'qr' => bcadd((string) $payment->amount, '0', 2),
                'part' => bcadd($amount, '0', 2),
            ])]);
        }

        return $payment;
    }

    public function spend(QrPayment $payment, int $voucherId): void
    {
        $payment->update(['voucher_id' => $voucherId]);
    }

    /** দাতার হিসাব — কেবল শেষ ৩ অঙ্ক (20501234567 → ********567); ভুল লেখায় null */
    public function masked(string $payer): ?string
    {
        $payer = preg_replace('/[\s-]/', '', trim($payer)) ?? '';

        if (preg_match(self::PAYER, $payer) !== 1) {
            return null;
        }

        return str_repeat('*', 8).substr($payer, -3);
    }

    /**
     * সই-যাচাই করে উৎসের নিজের কোম্পানির ভেতরে চালানো — বিজ্ঞপ্তির ফেরত-খবরের একই পাহারা।
     *
     * @param  callable(QrNoticeSource): array{status: int}  $then
     * @return array{status: int}
     */
    private function asSource(string $companyPublicId, string $sourcePublicId, string $body, ?string $timestamp, ?string $signature, callable $then): array
    {
        $company = Company::query()->where('public_id', $companyPublicId)->first();

        if ($company === null) {
            return ['status' => 404];
        }

        return CompanyContext::forCompany((int) $company->id, function () use ($sourcePublicId, $body, $timestamp, $signature, $then): array {
            $source = QrNoticeSource::query()->active()->where('public_id', $sourcePublicId)->first();

            if ($source === null || $source->driver !== QrNoticeSource::SIGNED_CALLBACK) {
                return ['status' => 404];
            }

            if (! app(ProviderCallbacks::class)->signed($source->secret, $body, $timestamp, $signature)) {
                return ['status' => 401];
            }

            return $then($source);
        });
    }
}
