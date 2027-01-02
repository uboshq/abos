<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Couriers;

use App\Core\Support\Money;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Support\ConnectionCheck;
use App\Modules\Commerce\Support\ShipmentStatus;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Steadfast Courier (packzy) — D4 (20 Dec 2026)।
 *
 * ⓘ চাবি: `Api-Key`, `Secret-Key` হেডারে। পার্সেল `POST /create_order`, ধাপ `GET /status_by_cid/{id}`।
 * ⓘ webhook: Steadfast-এর পোর্টালে আমাদের ঠিকানা আর "Bearer" টোকেন হিসেবে একই `hook_token` বসাতে হয় — দুটোই মিলতে হবে।
 * ⓘ Steadfast-এর আলাদা sandbox নেই — `sandbox` চালু থাকলে পার্সেল বুক হয় না (ভুল করে আসল পার্সেল এড়াতে)।
 */
final class Steadfast implements Courier
{
    private const BASE = 'https://portal.packzy.com/api/v1';

    private const WORDS = [
        'in_review' => ShipmentStatus::BOOKED,
        'pending' => ShipmentStatus::IN_TRANSIT,
        'hold' => ShipmentStatus::HOLD,
        // ⓘ "অনুমোদনের অপেক্ষায়" — Steadfast নিজে এখনো পাকা করেনি, তাই শেষ ধাপ নয়
        'delivered_approval_pending' => ShipmentStatus::IN_TRANSIT,
        'partial_delivered_approval_pending' => ShipmentStatus::IN_TRANSIT,
        'cancelled_approval_pending' => ShipmentStatus::IN_TRANSIT,
        'unknown_approval_pending' => ShipmentStatus::IN_TRANSIT,
        'delivered' => ShipmentStatus::DELIVERED,
        'partial_delivered' => ShipmentStatus::PARTIAL,
        'cancelled' => ShipmentStatus::CANCELLED,
    ];

    public function book(CourierAccount $account, array $parcel, ?DeliveryZone $zone): Booked
    {
        if ($account->sandbox) {
            throw ValidationException::withMessages(['courier' => __('commerce::shipment.refuse.no_sandbox')]);
        }

        $answer = $this->call($account, 'post', '/create_order', [
            'invoice' => $parcel['invoice'],
            'recipient_name' => mb_substr($parcel['name'], 0, 100),
            'recipient_phone' => $parcel['phone'],
            'recipient_address' => mb_substr($parcel['address'], 0, 250),
            'cod_amount' => Money::jsonNumber((string) $parcel['cod']),
            'note' => $parcel['note'] ?? '',
        ]);

        $cons = $answer['consignment'] ?? null;

        if ((int) ($answer['status'] ?? 0) !== 200 || ! is_array($cons) || blank($cons['consignment_id'] ?? null)) {
            throw Refusal::of($account, $answer);
        }

        return new Booked((string) $cons['consignment_id'], isset($cons['tracking_code']) ? (string) $cons['tracking_code'] : null, null, $cons);
    }

    public function track(CourierAccount $account, Shipment $shipment): Tracked
    {
        $answer = $this->call($account, 'get', '/status_by_cid/'.rawurlencode($shipment->consignment_id), [], false);
        $word = (string) ($answer['delivery_status'] ?? '');

        return new Tracked(self::WORDS[$word] ?? null, $word !== '' ? $word : null, null, $answer);
    }

    /** ⓘ ব্যালান্স জিজ্ঞেস — Steadfast-এর কাছে সবচেয়ে হালকা প্রশ্ন, দুটো চাবিই লাগে */
    public function check(CourierAccount $account): ConnectionCheck
    {
        $answer = $this->call($account, 'get', '/get_balance', [], false);

        return (int) ($answer['status'] ?? 0) === 200 && array_key_exists('current_balance', $answer)
            ? ConnectionCheck::works(__('commerce::shipment.balance', ['amount' => Money::format((string) $answer['current_balance'], 2)]))
            : ConnectionCheck::fails($answer === [] ? null : Refusal::words($account, $answer));
    }

    public function has(CourierAccount $account, string $invoice): ?bool
    {
        $answer = $this->call($account, 'get', '/status_by_invoice/'.rawurlencode($invoice), [], false);

        return match (true) {
            filled($answer['delivery_status'] ?? null) => true,
            (int) ($answer['status'] ?? 0) === 404 => false,
            default => null,
        };
    }

    /** ⓘ Steadfast-এর API-তে বাতিল নেই (কাগজে কেবল ফেরতের অনুরোধ) — তার পোর্টালে */
    public function cancel(CourierAccount $account, Shipment $shipment): bool
    {
        return false;
    }

    /** ⓘ Steadfast ঠিকানা থেকেই এলাকা বোঝে — নম্বর লাগে না */
    public function places(CourierAccount $account, string $level, ?int $parent): array
    {
        return [];
    }

    public function hookConsignment(CourierAccount $account, array $input, array $headers): ?string
    {
        $bearer = trim((string) preg_replace('/^Bearer\s+/i', '', $headers['authorization'] ?? ''));

        if ($bearer === '' || ! hash_equals($account->hook_token, $bearer)) {
            return null;
        }

        $id = (string) ($input['consignment_id'] ?? '');

        return $id !== '' ? $id : null;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function call(CourierAccount $account, string $verb, string $path, array $body, bool $mustAnswer = true): array
    {
        try {
            $request = Http::timeout(30)->acceptJson()->withHeaders([
                'Api-Key' => $account->secret('api_key'),
                'Secret-Key' => $account->secret('secret_key'),
            ]);
            $response = $verb === 'get' ? $request->get(self::BASE.$path) : $request->post(self::BASE.$path, $body);
            // ⓘ 5xx-এর সাথে লেখা এলেও সেটা "না" নয় — পার্সেল হয়েছে কি না বলা যায় না
            $answer = $response->serverError() || $response->requestTimeout() ? null : $response->json();

            // ⓘ লেখা ছাড়া 4xx (ভুল চাবি, নেই এমন নম্বর) — কুরিয়ার উত্তর দিয়েছে, তাই "উত্তর নেই" নয়
            if (! is_array($answer) && $response->clientError() && ! $response->requestTimeout()) {
                $answer = ['status' => $response->status(), 'message' => 'HTTP '.$response->status()];
            }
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
}
