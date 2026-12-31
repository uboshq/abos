<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Payments;

use App\Modules\Commerce\Models\OnlinePayment;
use App\Core\Support\Money;
use App\Modules\Commerce\Models\PaymentGateway;
use App\Modules\Commerce\Support\ConnectionCheck;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * SSLCommerz (v4) — কার্ড, ইন্টারনেট ব্যাংকিং, MFS, কিস্তি (EMI) এক পাতায় (D3, 19 Dec 2026)।
 *
 * ⓘ ধাপ: সেশন খোলা (`gwprocess/v4/api.php`) → ক্রেতা গেটওয়ের পাতায় → ফেরা/IPN-এ `val_id`।
 * ⛔ যাচাই দুই স্তরে: (ক) `verify_sign` = md5(`verify_key`-এর ঘরগুলো + md5(store_password), ক্রমে সাজানো) — নকল ফেরা ধরে;
 *    (খ) validator API-তে `val_id` দিয়ে গেটওয়ের সার্ভারকে আবার জিজ্ঞেস — VALID/VALIDATED, একই tran_id, একই অঙ্ক।
 */
final class SslCommerz implements Gateway
{
    private const LIVE = 'https://securepay.sslcommerz.com';

    private const SANDBOX = 'https://sandbox.sslcommerz.com';

    public function start(PaymentGateway $account, OnlinePayment $payment, array $buyer, array $urls): StartedPayment
    {
        try {
            $response = Http::asForm()->timeout(20)->post($this->base($account).'/gwprocess/v4/api.php', [
                'store_id' => $account->secret('store_id'),
                'store_passwd' => $account->secret('store_password'),
                'total_amount' => Money::round($payment->amount, 2),
                'currency' => $payment->currency,
                'tran_id' => $payment->tran_id,
                'success_url' => $urls['success'],
                'fail_url' => $urls['fail'],
                'cancel_url' => $urls['cancel'],
                'ipn_url' => $urls['ipn'],
                'emi_option' => $account->emi ? 1 : 0,
                'cus_name' => mb_substr((string) ($buyer['name'] ?? ''), 0, 50) ?: 'Customer',
                'cus_email' => 'no-reply@example.com',
                'cus_phone' => (string) ($buyer['phone'] ?? ''),
                'cus_add1' => mb_substr((string) ($buyer['address'] ?? '-'), 0, 50) ?: '-',
                'cus_city' => mb_substr((string) ($buyer['area'] ?? '-'), 0, 50) ?: '-',
                'cus_country' => 'Bangladesh',
                'shipping_method' => 'NO',
                'num_of_item' => 1,
                'product_name' => mb_substr((string) ($buyer['order_no'] ?? 'Order'), 0, 50),
                'product_category' => 'general',
                'product_profile' => 'general',
            ]);
            $url = (string) $response->json('GatewayPageURL');
            $session = (string) ($response->json('sessionkey') ?? '');
        } catch (Throwable) {
            $url = '';
            $session = '';
        }

        if ($url === '' || ! str_starts_with($url, 'https://')) {
            throw ValidationException::withMessages(['gateway' => __('commerce::payment.refuse.gateway_down')]);
        }

        return new StartedPayment($url, $session ?: null);
    }

    public function verify(PaymentGateway $account, OnlinePayment $payment, array $input): Verified
    {
        $tranId = (string) ($input['tran_id'] ?? '');

        if ($tranId !== $payment->tran_id) {
            return Verified::no($tranId, 'tran_id');
        }

        if (! $this->signatureFits($account, $input)) {
            return Verified::no($tranId, 'signature');
        }

        $valId = (string) ($input['val_id'] ?? '');

        if ($valId === '') {
            return Verified::no($tranId, (string) ($input['status'] ?? 'no_val_id'));
        }

        return $this->validated($account, $payment, $valId);
    }

    /**
     * ⓘ IPN হারালে — আমাদের `tran_id` দিয়ে গেটওয়ের কাছে চেষ্টাগুলোর তালিকা; সফলটা পেলে তার `val_id` আবার validator-এ।
     * ⛔ তালিকার কথাতেই টাকা নয়: অঙ্ক, মুদ্রা আর tran_id মেলে validator-এর উত্তরে, IPN-এর মতোই।
     */
    public function recheck(PaymentGateway $account, OnlinePayment $payment): Verified
    {
        $tranId = (string) $payment->tran_id;

        $answer = $this->query($account, $tranId);

        if (! is_array($answer) || ($answer['APIConnect'] ?? '') !== 'DONE') {
            return Verified::wait($tranId, 'query:'.(is_array($answer) && is_string($answer['APIConnect'] ?? null) ? $answer['APIConnect'] : 'no_answer'));
        }

        $tries = array_filter(is_array($answer['element'] ?? null) ? $answer['element'] : [], 'is_array');

        foreach ($tries as $try) {
            if (in_array($try['status'] ?? '', ['VALID', 'VALIDATED'], true) && ($try['tran_id'] ?? '') === $tranId && filled($try['val_id'] ?? null)) {
                return $this->validated($account, $payment, (string) $try['val_id']);
            }
        }

        // ⓘ কোনো চেষ্টা নেই বা কোনোটা এখনো চলছে — ক্রেতা হয়তো এখনো গেটওয়ের পাতায়
        $said = array_map(fn (array $try) => (string) ($try['status'] ?? ''), $tries);

        return $said === [] || in_array('PENDING', $said, true)
            ? Verified::wait($tranId, 'query:'.($said === [] ? 'none' : 'PENDING'))
            : Verified::no($tranId, 'query:'.end($said));
    }

    /** ⓘ এমন নম্বর জিজ্ঞেস যা নেই — চাবি ঠিক হলে "DONE", ভুল হলে গেটওয়ের না */
    public function check(PaymentGateway $account): ConnectionCheck
    {
        $answer = $this->query($account, 'CHK'.now()->format('ymdHis'));
        $said = is_string($answer['APIConnect'] ?? null) ? $answer['APIConnect'] : null;

        return $said === 'DONE' ? ConnectionCheck::works() : ConnectionCheck::fails($answer === null ? null : (string) $said);
    }

    /** @return array<string, mixed>|null */
    private function query(PaymentGateway $account, string $tranId): ?array
    {
        try {
            $response = Http::timeout(20)->get($this->base($account).'/validator/api/merchantTransIDvalidationAPI.php', [
                'tran_id' => $tranId,
                'store_id' => $account->secret('store_id'),
                'store_passwd' => $account->secret('store_password'),
                'format' => 'json',
            ]);
            $answer = $response->serverError() ? null : $response->json();
        } catch (Throwable) {
            return null;
        }

        return is_array($answer) ? $answer : null;
    }

    private function validated(PaymentGateway $account, OnlinePayment $payment, string $valId): Verified
    {
        $tranId = (string) $payment->tran_id;

        try {
            $response = Http::timeout(20)->get($this->base($account).'/validator/api/validationserverAPI.php', [
                'val_id' => $valId,
                'store_id' => $account->secret('store_id'),
                'store_passwd' => $account->secret('store_password'),
                'format' => 'json',
            ]);
            $check = $response->serverError() ? null : $response->json();
        } catch (Throwable) {
            $check = null;
        }

        // ⛔ validator চুপ, বা অবস্থা না বলে কেবল গোলমালের লেখা — টাকা হয়তো এসেছে, তাই "ব্যর্থ" নয়; পরে আবার জিজ্ঞেস
        if (! is_array($check) || blank($check['status'] ?? null)) {
            return Verified::wait($tranId, 'validator_down');
        }

        $status = (string) ($check['status'] ?? '');

        if (! in_array($status, ['VALID', 'VALIDATED'], true) || (string) ($check['tran_id'] ?? '') !== $payment->tran_id) {
            return Verified::no($tranId, 'validator:'.$status, $check);
        }

        return new Verified(true, $tranId, $valId, (string) ($check['currency_amount'] ?? $check['amount'] ?? ''),
            (string) ($check['currency_type'] ?? $check['currency'] ?? ''), $check);
    }

    public function refund(PaymentGateway $account, OnlinePayment $payment, string $amount, string $reason): ?string
    {
        $bankTranId = (string) ($payment->raw['bank_tran_id'] ?? '');

        if ($bankTranId === '') {
            return null;
        }

        try {
            $response = Http::timeout(20)->get($this->base($account).'/validator/api/merchantTransIDvalidationAPI.php', [
                'bank_tran_id' => $bankTranId,
                'refund_amount' => Money::round($amount, 2),
                'refund_remarks' => mb_substr($reason, 0, 250),
                'store_id' => $account->secret('store_id'),
                'store_passwd' => $account->secret('store_password'),
                'format' => 'json',
            ]);
            $answer = $response->serverError() ? null : $response->json();
        } catch (Throwable) {
            $answer = null;
        }

        $taken = is_array($answer) && ($answer['APIConnect'] ?? '') === 'DONE' && in_array($answer['status'] ?? '', ['success', 'processing'], true);

        // ⛔ উত্তর নেই, বা "নিয়েছি" কিন্তু নম্বর নেই — টাকা হয়তো ফিরছে
        if (! is_array($answer) || blank($answer['APIConnect'] ?? null) || ($taken && blank($answer['refund_ref_id'] ?? null))) {
            throw new RefundUnsure('sslcommerz');
        }

        return $taken ? (string) $answer['refund_ref_id'] : null;
    }

    /** @param array<string, mixed> $input */
    private function signatureFits(PaymentGateway $account, array $input): bool
    {
        $sign = (string) ($input['verify_sign'] ?? '');
        $keys = array_filter(explode(',', (string) ($input['verify_key'] ?? '')));

        if ($sign === '' || $keys === []) {
            return false;
        }

        $parts = [];

        foreach ($keys as $key) {
            $parts[$key] = (string) ($input[$key] ?? '');
        }

        $parts['store_passwd'] = md5($account->secret('store_password'));
        ksort($parts);

        $line = implode('&', array_map(fn ($k, $v) => $k.'='.$v, array_keys($parts), $parts));

        return hash_equals(md5($line), $sign);
    }

    private function base(PaymentGateway $account): string
    {
        return $account->sandbox ? self::SANDBOX : self::LIVE;
    }
}
