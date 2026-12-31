<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Payments;

use App\Modules\Commerce\Models\OnlinePayment;
use App\Core\Support\Money;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Support\ConnectionCheck;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Nagad Merchant Checkout (remote payment gateway, API v-0.2.0) — D3-২, 17 Dec 2026।
 *
 * ⓘ ধাপ: initialize (আমাদের চাবিতে সই + Nagad-এর চাবিতে গোপন, challenge) → উত্তর খুলে paymentReferenceId আর challenge →
 *    complete (অঙ্ক, মুদ্রা 050, challenge — আবার সই আর গোপন) → ক্রেতা Nagad-এর পাতায় → ফেরা `?payment_ref_id=&status=`
 *    → আমাদের সার্ভার থেকে verify।
 * ⛔ ফেরার ঠিকানায় সই নেই — ব্রাউজারের `status=Success` কিছুই প্রমাণ করে না; প্রমাণ কেবল Nagad-এর verify-এর উত্তর:
 *    status Success, একই paymentRefId (চেষ্টার session_ref), একই orderId (= আমাদের tran_id), একই merchantId।
 * ⛔ initialize-এর উত্তরের সই Nagad-এর চাবিতে মেলানো হয় — না মিললে শুরুই হয় না।
 * ⓘ মুদ্রা: Nagad কেবল টাকায় চলে, আর verify-এর উত্তরে মুদ্রার ঘর থাকে না; মুদ্রা 050 আমরাই সই করে পাঠাই (complete),
 *    তাই উত্তরের মুদ্রা "BDT" লেখা হয় — অঙ্ক আর অর্ডার মেলানো তবুও [[OnlinePayments::sameMoney()]]-এ।
 * ⓘ ফেরত: Nagad-এর ফেরতের API বণিক-চুক্তিতে আলাদা — এখানে নেই; ফেরত Nagad-এর বণিক-পোর্টালে, তারপর পর্দায় হাতে লেখা
 *    ([[OnlinePayments::refund()]], `null` মানে "গেটওয়ে নিজে করেনি")।
 * ✗ Nagad-এর sandbox-এ এখনো চালানো হয়নি — চাবি পেলে একবার মিলিয়ে নিতে হবে (orderId-র দৈর্ঘ্য, মাথার ঘর)।
 */
final class Nagad implements Gateway
{
    private const LIVE = 'https://api.mynagad.com/api/dfs';

    private const SANDBOX = 'http://sandbox.mynagad.com:10080/remote-payment-gateway-1.0/api/dfs';

    public function start(PaymentGateway $account, OnlinePayment $payment, array $buyer, array $urls): StartedPayment
    {
        $merchant = (string) $account->secret('merchant_id');
        $opened = $this->open($account, $this->initialize($account, (string) $payment->tran_id));
        $ref = (string) ($opened['paymentReferenceId'] ?? '');
        $theirChallenge = (string) ($opened['challenge'] ?? '');

        if ($ref === '' || $theirChallenge === '') {
            throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.gateway_down')]);
        }

        $done = $this->post($account, '/check-out/complete/'.$ref, [
            ...$this->seal($account, [
                'merchantId' => $merchant,
                'orderId' => $payment->tran_id,
                'currencyCode' => '050',
                'amount' => Money::round($payment->amount, 2),
                'challenge' => $theirChallenge,
            ]),
            'merchantCallbackURL' => $urls['success'],
            'additionalMerchantInfo' => (object) [],
        ]);

        $url = (string) ($done['callBackUrl'] ?? '');

        if (($done['status'] ?? '') !== 'Success' || ! str_starts_with($url, 'https://')) {
            throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.gateway_down')]);
        }

        return new StartedPayment($url, $ref);
    }

    public function verify(PaymentGateway $account, OnlinePayment $payment, array $input): Verified
    {
        $ref = (string) ($input['payment_ref_id'] ?? '');

        if ($ref === '' || ! hash_equals((string) $payment->session_ref, $ref)) {
            return Verified::no($payment->tran_id, 'payment_ref');
        }

        return $this->ask($account, $payment, $ref);
    }

    /** ⓘ ক্রেতা নগদে টাকা দিয়ে ব্রাউজার বন্ধ করলে — একই verify, আমাদের রাখা নম্বরে */
    public function recheck(PaymentGateway $account, OnlinePayment $payment): Verified
    {
        $ref = (string) $payment->session_ref;

        if ($ref === '') {
            return Verified::no($payment->tran_id, 'never_opened');
        }

        $verified = $this->ask($account, $payment, $ref);

        // ⓘ বাতিল বা ব্যর্থ ছাড়া অন্য সব ধাপ মানে নগদের দিকে এখনো খোলা
        return $verified->ok || $verified->pending || preg_match('/abort|cancel|fail|reject|expire/i', (string) $verified->reason) === 1
            ? $verified
            : Verified::wait($payment->tran_id, (string) $verified->reason, $verified->raw);
    }

    private function ask(PaymentGateway $account, OnlinePayment $payment, string $ref): Verified
    {
        try {
            $response = Http::timeout(30)->acceptJson()->withHeaders($this->headers())
                ->get($this->base($account).'/verify/payment/'.rawurlencode($ref));
            $answer = $response->serverError() ? null : $response->json();
        } catch (Throwable) {
            $answer = null;
        }

        $answer = is_array($answer) ? $answer : [];

        // ⛔ নগদ চুপ, বা পেমেন্টের অবস্থা না বলে কেবল গোলমালের লেখা — টাকা হয়তো কেটেছে, তাই "ব্যর্থ" নয়; পরে আবার জিজ্ঞেস
        if (blank($answer['status'] ?? null) && blank($answer['statusCode'] ?? null)) {
            return Verified::wait($payment->tran_id, 'nagad:no_answer', $answer);
        }

        if (($answer['status'] ?? '') !== 'Success'
            || (string) ($answer['paymentRefId'] ?? '') !== $ref
            || (string) ($answer['orderId'] ?? '') !== $payment->tran_id
            || (string) ($answer['merchantId'] ?? '') !== (string) $account->secret('merchant_id')
            || blank($answer['issuerPaymentRefNo'] ?? null)) {
            return Verified::no($payment->tran_id, 'nagad:'.($answer['status'] ?? $answer['statusCode'] ?? 'unknown'), $answer);
        }

        return new Verified(true, $payment->tran_id, (string) $answer['issuerPaymentRefNo'], (string) ($answer['amount'] ?? ''), 'BDT', $answer);
    }

    /**
     * ⓘ কেবল প্রথম ধাপ (initialize) — অঙ্ক যায় না, তাই টাকা কাটা অসম্ভব; আমাদের চাবি, Nagad-এর চাবি আর merchant ID তিনটাই মেলে।
     */
    public function check(PaymentGateway $account): ConnectionCheck
    {
        try {
            $answer = $this->initialize($account, 'CHK'.now()->format('ymdHis').Str::upper(Str::random(5)));
        } catch (ValidationException $e) {
            // ⓘ চাবি পড়াই যায়নি (আমাদের দিকে), বা Nagad চুপ
            return ConnectionCheck::fails((string) collect($e->errors())->flatten()->first());
        }

        try {
            return filled($this->open($account, $answer)['paymentReferenceId'] ?? null) ? ConnectionCheck::works() : ConnectionCheck::fails('');
        } catch (ValidationException) {
            return ConnectionCheck::fails((string) ($answer['message'] ?? $answer['reason'] ?? __('commerce::payment.refuse.bad_keys')));
        }
    }

    /** @return array<string, mixed> */
    private function initialize(PaymentGateway $account, string $orderId): array
    {
        $merchant = (string) $account->secret('merchant_id');
        $now = now('Asia/Dhaka')->format('YmdHis');

        return $this->post($account, '/check-out/initialize/'.$merchant.'/'.$orderId, [
            'accountNumber' => '',
            'dateTime' => $now,
            ...$this->seal($account, ['merchantId' => $merchant, 'datetime' => $now, 'orderId' => $orderId, 'challenge' => Str::lower(Str::random(40))]),
        ]);
    }

    public function refund(PaymentGateway $account, OnlinePayment $payment, string $amount, string $reason): ?string
    {
        return null;
    }

    /**
     * ⛔ আমাদের চাবিতে সই (RSA-SHA256), Nagad-এর চাবিতে গোপন (RSA PKCS#1) — দুটোই base64।
     *
     * @param  array<string, string>  $data
     * @return array{sensitiveData: string, signature: string}
     */
    private function seal(PaymentGateway $account, array $data): array
    {
        $json = (string) json_encode($data, JSON_UNESCAPED_SLASHES);
        $theirs = openssl_pkey_get_public($this->pem((string) $account->secret('nagad_public_key'), 'PUBLIC KEY'));
        $ours = $this->ourKey($account);

        if ($theirs === false || $ours === false
            || ! openssl_public_encrypt($json, $secret, $theirs, OPENSSL_PKCS1_PADDING)
            || ! openssl_sign($json, $signature, $ours, OPENSSL_ALGO_SHA256)) {
            throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.bad_keys')]);
        }

        return ['sensitiveData' => base64_encode($secret), 'signature' => base64_encode($signature)];
    }

    /**
     * ⓘ Nagad-এর উত্তর খোলা (আমাদের চাবিতে), আর তার সই Nagad-এর চাবিতে মেলানো — না মিললে কিছুই নয়।
     *
     * @param  array<string, mixed>  $answer
     * @return array<string, mixed>
     */
    private function open(PaymentGateway $account, array $answer): array
    {
        $secret = base64_decode((string) ($answer['sensitiveData'] ?? ''), true);
        $signature = base64_decode((string) ($answer['signature'] ?? ''), true);
        $ours = $this->ourKey($account);
        $theirs = openssl_pkey_get_public($this->pem((string) $account->secret('nagad_public_key'), 'PUBLIC KEY'));

        if ($secret === false || $signature === false || $ours === false || $theirs === false
            || ! openssl_private_decrypt($secret, $json, $ours, OPENSSL_PKCS1_PADDING)
            || openssl_verify($json, $signature, $theirs, OPENSSL_ALGO_SHA256) !== 1) {
            throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.gateway_down')]);
        }

        $data = json_decode($json, true);

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function post(PaymentGateway $account, string $path, array $body): array
    {
        try {
            $answer = Http::timeout(30)->acceptJson()->withHeaders($this->headers())->post($this->base($account).$path, $body)->json();
        } catch (Throwable) {
            $answer = null;
        }

        if (! is_array($answer)) {
            throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.gateway_down')]);
        }

        return $answer;
    }

    /** @return array<string, string> */
    private function headers(): array
    {
        return [
            'X-KM-Api-Version' => 'v-0.2.0',
            'X-KM-IP-V4' => (string) (request()->ip() ?? '127.0.0.1'),
            'X-KM-Client-Type' => 'PC_WEB',
        ];
    }

    /** ⓘ পোর্টাল থেকে চাবি আসে খালি base64 হয়ে, কখনো PEM-সহ — দুটোই চলে */
    private function pem(string $key, string $kind): string
    {
        // ⓘ পাসওয়ার্ডের ঘরে বসালে লাইন ভাঙা হারায় — তাই মাথা-লেজ ফেলে নতুন করে গড়া
        $key = (string) preg_replace('/-----(BEGIN|END)[A-Z ]+-----/', '', $key);

        return "-----BEGIN {$kind}-----\n".chunk_split(preg_replace('/\s+/', '', $key) ?? '', 64, "\n")."-----END {$kind}-----\n";
    }

    /** ⓘ বণিকের চাবি PKCS#8 বা PKCS#1 — যেটা খোলে */
    private function ourKey(PaymentGateway $account): \OpenSSLAsymmetricKey|false
    {
        $raw = (string) $account->secret('merchant_private_key');

        return openssl_pkey_get_private($this->pem($raw, 'PRIVATE KEY')) ?: openssl_pkey_get_private($this->pem($raw, 'RSA PRIVATE KEY'));
    }

    private function base(PaymentGateway $account): string
    {
        return $account->sandbox ? self::SANDBOX : self::LIVE;
    }
}
