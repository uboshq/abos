<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Payments;

use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\PaymentGateway;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * bKash Tokenized Checkout (v1.2.0-beta) — D3, 19 Dec 2026।
 *
 * ⓘ ধাপ: টোকেন (grant) → পেমেন্ট খোলা (create, paymentID) → ক্রেতা bKash-এর পাতায় → ফেরা `?paymentID=&status=`
 *    → আমাদের সার্ভার থেকে execute (টাকা কাটা), সমস্যা হলে query।
 * ⛔ ফেরার ঠিকানায় সই নেই — তাই ব্রাউজারের `status=success` কিছুই প্রমাণ করে না; প্রমাণ কেবল আমাদের চাবিতে bKash-এর সার্ভারের
 *    উত্তর: transactionStatus = Completed, একই paymentID, একই merchantInvoiceNumber (= আমাদের tran_id), একই অঙ্ক।
 * ⓘ টোকেন ৫০ মিনিট cache-এ (bKash-এর মেয়াদ ১ ঘণ্টা) — কোম্পানি আর পরিবেশ ধরে আলাদা চাবিতে।
 */
final class Bkash implements Gateway
{
    private const LIVE = 'https://tokenized.pay.bka.sh/v1.2.0-beta';

    private const SANDBOX = 'https://tokenized.sandbox.bka.sh/v1.2.0-beta';

    public function start(PaymentGateway $account, OnlinePayment $payment, array $buyer, array $urls): StartedPayment
    {
        $answer = $this->call($account, '/tokenized/checkout/create', [
            'mode' => '0011',
            'payerReference' => mb_substr((string) ($buyer['phone'] ?? $payment->tran_id), 0, 255),
            'callbackURL' => $urls['success'],
            'amount' => number_format((float) $payment->amount, 2, '.', ''),
            'currency' => 'BDT',
            'intent' => 'sale',
            'merchantInvoiceNumber' => $payment->tran_id,
        ]);

        $url = (string) ($answer['bkashURL'] ?? '');
        $paymentId = (string) ($answer['paymentID'] ?? '');

        if ($url === '' || $paymentId === '' || ! str_starts_with($url, 'https://')) {
            throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.gateway_down')]);
        }

        return new StartedPayment($url, $paymentId);
    }

    public function verify(PaymentGateway $account, OnlinePayment $payment, array $input): Verified
    {
        $paymentId = (string) ($input['paymentID'] ?? '');

        if ($paymentId === '' || ! hash_equals((string) $payment->session_ref, $paymentId)) {
            return Verified::no($payment->tran_id, 'payment_id');
        }

        if (($input['status'] ?? '') !== 'success') {
            return Verified::no($payment->tran_id, (string) ($input['status'] ?? 'not_success'));
        }

        $answer = $this->call($account, '/tokenized/checkout/execute', ['paymentID' => $paymentId], false);

        // ⓘ execute আগে হয়ে গেছে বা নেটওয়ার্কে হারিয়েছে — query দিয়ে আসল অবস্থা
        if (($answer['transactionStatus'] ?? null) === null) {
            $answer = $this->call($account, '/tokenized/checkout/payment/status', ['paymentID' => $paymentId], false);
        }

        if (($answer['transactionStatus'] ?? '') !== 'Completed'
            || (string) ($answer['paymentID'] ?? '') !== $paymentId
            || (string) ($answer['merchantInvoiceNumber'] ?? '') !== $payment->tran_id
            || blank($answer['trxID'] ?? null)) {
            return Verified::no($payment->tran_id, 'bkash:'.($answer['transactionStatus'] ?? $answer['statusCode'] ?? 'unknown'), $answer);
        }

        return new Verified(true, $payment->tran_id, (string) $answer['trxID'], (string) ($answer['amount'] ?? ''), (string) ($answer['currency'] ?? 'BDT'), $answer);
    }

    public function refund(PaymentGateway $account, OnlinePayment $payment, string $amount, string $reason): ?string
    {
        $answer = $this->call($account, '/tokenized/checkout/payment/refund', [
            'paymentID' => (string) $payment->session_ref,
            'trxID' => (string) $payment->gateway_ref,
            'amount' => number_format((float) $amount, 2, '.', ''),
            'sku' => 'order',
            'reason' => mb_substr($reason, 0, 255),
        ], false);

        return ($answer['transactionStatus'] ?? '') === 'Completed' ? ((string) ($answer['refundTrxID'] ?? '') ?: null) : null;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function call(PaymentGateway $account, string $path, array $body, bool $mustAnswer = true): array
    {
        try {
            $answer = Http::timeout(30)->acceptJson()->withHeaders([
                'Authorization' => $this->token($account),
                'X-APP-Key' => $account->secret('app_key'),
            ])->post($this->base($account).$path, $body)->json();
        } catch (Throwable) {
            $answer = null;
        }

        if (! is_array($answer)) {
            if ($mustAnswer) {
                throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.gateway_down')]);
            }

            return [];
        }

        return $answer;
    }

    private function token(PaymentGateway $account): string
    {
        $key = 'commerce.bkash.token.'.$account->company_id.'.'.($account->sandbox ? 's' : 'l');

        return (string) Cache::remember($key, now()->addMinutes(50), function () use ($account) {
            $token = (string) (Http::timeout(30)->acceptJson()->withHeaders([
                'username' => $account->secret('username'),
                'password' => $account->secret('password'),
            ])->post($this->base($account).'/tokenized/checkout/token/grant', [
                'app_key' => $account->secret('app_key'),
                'app_secret' => $account->secret('app_secret'),
            ])->json('id_token') ?? '');

            if ($token === '') {
                throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.gateway_down')]);
            }

            return $token;
        });
    }

    private function base(PaymentGateway $account): string
    {
        return $account->sandbox ? self::SANDBOX : self::LIVE;
    }
}
