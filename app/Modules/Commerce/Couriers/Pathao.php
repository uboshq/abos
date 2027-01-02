<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Couriers;

use App\Modules\Commerce\Models\CourierAccount;
use App\Core\Support\Money;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Support\ConnectionCheck;
use App\Modules\Commerce\Support\ShipmentStatus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Pathao Courier (merchant API, aladdin v1) — D4 (20 Dec 2026)।
 *
 * ⓘ টোকেন `POST /aladdin/api/v1/issue-token` (password grant), ক্যাশে ৫০ মিনিট। পার্সেল `POST /aladdin/api/v1/orders`
 *    (store_id, শহর/জোন/এলাকার নম্বর জোন থেকে), ধাপ `GET /aladdin/api/v1/orders/{id}/info`।
 * ⓘ webhook: হেডার `X-PATHAO-Signature` = পোর্টালে বসানো গোপন কথা (`webhook_secret`)।
 */
final class Pathao implements Courier
{
    private const LIVE = 'https://api-hermes.pathao.com';

    private const SANDBOX = 'https://courier-api-sandbox.pathao.com';

    private const WORDS = [
        'pending' => ShipmentStatus::BOOKED,
        'pickup-requested' => ShipmentStatus::BOOKED,
        'assigned-for-pickup' => ShipmentStatus::BOOKED,
        'pickup-failed' => ShipmentStatus::BOOKED,
        'picked' => ShipmentStatus::PICKED,
        'at-the-sorting-hub' => ShipmentStatus::IN_TRANSIT,
        'in-transit' => ShipmentStatus::IN_TRANSIT,
        'received-at-last-mile-hub' => ShipmentStatus::IN_TRANSIT,
        'assigned-for-delivery' => ShipmentStatus::IN_TRANSIT,
        'delivery-failed' => ShipmentStatus::HOLD,
        'on-hold' => ShipmentStatus::HOLD,
        'delivered' => ShipmentStatus::DELIVERED,
        'partial-delivery' => ShipmentStatus::PARTIAL,
        'return' => ShipmentStatus::RETURNED,
        'returned' => ShipmentStatus::RETURNED,
        'paid-return' => ShipmentStatus::RETURNED,
        'pickup-cancelled' => ShipmentStatus::CANCELLED,
        'cancelled' => ShipmentStatus::CANCELLED,
    ];

    public function book(CourierAccount $account, array $parcel, ?DeliveryZone $zone): Booked
    {
        $body = [
            'store_id' => (int) $account->secret('store_id'),
            'merchant_order_id' => $parcel['invoice'],
            'recipient_name' => mb_substr($parcel['name'], 0, 100),
            'recipient_phone' => $parcel['phone'],
            'recipient_address' => mb_substr($parcel['address'], 0, 220),
            'delivery_type' => 48,
            'item_type' => 2,
            'item_quantity' => max(1, $parcel['items']),
            'item_weight' => max(0.5, round($parcel['weight_grams'] / 1000, 1)),
            'amount_to_collect' => (int) Money::round($parcel['cod'], 0),
            'special_instruction' => mb_substr((string) ($parcel['note'] ?? ''), 0, 200),
        ];

        // ⓘ জোনে কুরিয়ারের নম্বর বসানো থাকলে পাঠানো হয়; না থাকলে Pathao ঠিকানা থেকে নিজে খোঁজে
        foreach (['recipient_city' => $zone?->city_ref, 'recipient_zone' => $zone?->zone_ref, 'recipient_area' => $zone?->area_ref] as $key => $ref) {
            if ($ref !== null) {
                $body[$key] = $ref;
            }
        }

        $answer = $this->call($account, 'post', '/aladdin/api/v1/orders', $body);
        $data = $answer['data'] ?? null;

        if (! is_array($data) || blank($data['consignment_id'] ?? null)) {
            throw Refusal::of($account, $answer);
        }

        $fee = isset($data['delivery_fee']) && is_numeric($data['delivery_fee']) ? (string) $data['delivery_fee'] : null;

        return new Booked((string) $data['consignment_id'], (string) $data['consignment_id'], $fee, $data);
    }

    public function track(CourierAccount $account, Shipment $shipment): Tracked
    {
        $answer = $this->call($account, 'get', '/aladdin/api/v1/orders/'.rawurlencode($shipment->consignment_id).'/info', [], false);
        $data = is_array($answer['data'] ?? null) ? $answer['data'] : [];
        $said = (string) ($data['order_status_slug'] ?? $data['order_status'] ?? '');
        $word = self::word($said);
        $fee = isset($data['delivery_fee']) && is_numeric($data['delivery_fee']) ? (string) $data['delivery_fee'] : null;

        return new Tracked(self::WORDS[$word] ?? null, $said !== '' ? $said : null, $fee, $data);
    }

    /** ⓘ নতুন টোকেন (চার চাবি), তারপর দোকানের তালিকায় আমাদের store_id আছে কি না */
    public function check(CourierAccount $account): ConnectionCheck
    {
        $token = $this->issue($account);

        if (blank($token['access_token'] ?? null)) {
            return ConnectionCheck::fails($token === [] ? null : Refusal::words($account, $token));
        }

        $wanted = $account->secret('store_id');

        // ⓘ তালিকা পাতায় পাতায় — দশ পাতা পর্যন্ত
        for ($page = 1; $page <= 10; $page++) {
            $answer = $this->call($account, 'get', '/aladdin/api/v1/stores?page='.$page, [], false);
            $data = is_array($answer['data'] ?? null) ? $answer['data'] : [];
            $stores = array_filter(is_array($data['data'] ?? null) ? $data['data'] : [], 'is_array');

            foreach ($stores as $store) {
                if ((string) ($store['store_id'] ?? '') === $wanted) {
                    return ConnectionCheck::works((string) ($store['store_name'] ?? ''));
                }
            }

            if ($stores === [] || $page >= (int) ($data['last_page'] ?? 1)) {
                break;
            }
        }

        return ConnectionCheck::fails(__('commerce::shipment.store_unknown'));
    }

    /** ⓘ আমাদের নম্বরে খোঁজার পথ Pathao-র API-তে নেই — কর্মী পোর্টালে দেখেন */
    public function has(CourierAccount $account, string $invoice): ?bool
    {
        return null;
    }

    public function cancel(CourierAccount $account, Shipment $shipment): bool
    {
        $answer = $this->call($account, 'post', '/aladdin/api/v1/orders/'.rawurlencode($shipment->consignment_id).'/cancel', [], false);

        if ($answer === [] || (int) ($answer['code'] ?? 0) !== 200) {
            throw Refusal::of($account, $answer);
        }

        return true;
    }

    public function places(CourierAccount $account, string $level, ?int $parent): array
    {
        $path = match (true) {
            $level === 'city' => '/aladdin/api/v1/city-list',
            $level === 'zone' && $parent !== null => '/aladdin/api/v1/cities/'.$parent.'/zone-list',
            $level === 'area' && $parent !== null => '/aladdin/api/v1/zones/'.$parent.'/area-list',
            default => null,
        };

        if ($path === null) {
            return [];
        }

        $answer = $this->call($account, 'get', $path, [], false);

        // ⓘ শহরের তালিকার দুটো ঠিকানা দেখা যায় (কাগজে আর খোলা লাইব্রেরিতে আলাদা) — একটা না বললে অন্যটা
        if ($level === 'city' && ! is_array($answer['data'] ?? null)) {
            $answer = $this->call($account, 'get', '/aladdin/api/v1/countries/1/city-list', [], false);
        }

        $rows = is_array($answer['data']['data'] ?? null) ? $answer['data']['data'] : [];

        return Places::list($rows, $level.'_id', $level.'_name');
    }

    public function hookConsignment(CourierAccount $account, array $input, array $headers): ?string
    {
        $secret = $account->secret('webhook_secret');
        $given = (string) ($headers['x-pathao-signature'] ?? '');

        if ($secret === '' || $given === '' || ! hash_equals($secret, $given)) {
            return null;
        }

        $id = (string) ($input['consignment_id'] ?? '');

        return $id !== '' ? $id : null;
    }

    /** ⓘ "Partial Delivery", "order.partial-delivery", "Partial_Delivery" — সব এক শব্দে */
    public static function word(string $said): string
    {
        $word = mb_strtolower(trim($said));
        $word = (string) preg_replace('/^order\./', '', $word);

        return (string) preg_replace('/[\s_]+/', '-', $word);
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function call(CourierAccount $account, string $verb, string $path, array $body, bool $mustAnswer = true): array
    {
        try {
            $request = Http::timeout(30)->acceptJson()->withToken($this->token($account));
            $response = $verb === 'get' ? $request->get($this->base($account).$path) : $request->post($this->base($account).$path, $body);
            // ⓘ 5xx-এর সাথে লেখা এলেও সেটা "না" নয় — পার্সেল হয়েছে কি না বলা যায় না
            $answer = $response->serverError() || $response->requestTimeout() ? null : $response->json();

            // ⓘ লেখা ছাড়া 4xx (ভুল চাবি, নেই এমন নম্বর) — কুরিয়ার উত্তর দিয়েছে, তাই "উত্তর নেই" নয়
            if (! is_array($answer) && $response->clientError() && ! $response->requestTimeout()) {
                $answer = ['status' => $response->status(), 'message' => 'HTTP '.$response->status()];
            }
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable) {
            $answer = null;
        }

        if (! is_array($answer)) {
            if ($mustAnswer) {
                // ⛔ অনুরোধ গেছে, উত্তর নেই — পার্সেল হয়তো হয়ে গেছে
                throw BookingUnsure::withMessages(['courier' => __('commerce::shipment.refuse.unsure')]);
            }

            return [];
        }

        return $answer;
    }

    private function token(CourierAccount $account): string
    {
        // Gap 80: one token per set of keys (a shop may have its own) — the key name carries a hash, never the key
        $key = 'commerce.pathao.token.'.$account->company_id.'.'.($account->sandbox ? 's' : 'l').'.'
            .substr(hash('sha256', implode('|', array_map($account->secret(...), ['client_id', 'client_secret', 'username', 'password']))), 0, 16);

        return (string) Cache::remember($key, now()->addMinutes(50), function () use ($account) {
            $token = (string) ($this->issue($account)['access_token'] ?? '');

            if ($token === '') {
                throw ValidationException::withMessages(['courier' => __('commerce::shipment.refuse.courier_down')]);
            }

            return $token;
        });
    }

    /** @return array<string, mixed> */
    private function issue(CourierAccount $account): array
    {
        try {
            $answer = Http::timeout(30)->acceptJson()->post($this->base($account).'/aladdin/api/v1/issue-token', [
                'client_id' => $account->secret('client_id'),
                'client_secret' => $account->secret('client_secret'),
                'grant_type' => 'password',
                'username' => $account->secret('username'),
                'password' => $account->secret('password'),
            ])->json();
        } catch (Throwable) {
            $answer = null;
        }

        return is_array($answer) ? $answer : [];
    }

    private function base(CourierAccount $account): string
    {
        return $account->sandbox ? self::SANDBOX : self::LIVE;
    }
}
