<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Couriers;

use App\Modules\Commerce\Models\CourierAccount;
use App\Core\Support\Money;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Support\ShipmentStatus;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * RedX (open API v1.0.0-beta) — D4 (20 Dec 2026)।
 *
 * ⓘ চাবি: হেডার `API-ACCESS-TOKEN: Bearer …`। পার্সেল `POST /parcel` (এলাকার নম্বর আর নাম জোন থেকে — RedX-এ লাগবেই),
 *    ধাপ `GET /parcel/info/{tracking_id}`।
 * ⓘ webhook-এ RedX সই পাঠায় না — প্রমাণ কেবল ঠিকানার গোপন `hook_token`; তাই খবরের ধাপ কখনো বিশ্বাস নয়, সবসময় সার্ভারে আবার জিজ্ঞেস।
 */
final class Redx implements Courier
{
    private const LIVE = 'https://openapi.redx.com.bd/v1.0.0-beta';

    private const SANDBOX = 'https://sandbox.redx.com.bd/v1.0.0-beta';

    private const WORDS = [
        'pickup-pending' => ShipmentStatus::BOOKED,
        'pickup-in-progress' => ShipmentStatus::BOOKED,
        'ready-for-delivery' => ShipmentStatus::IN_TRANSIT,
        'delivery-in-progress' => ShipmentStatus::IN_TRANSIT,
        'agent-area-change' => ShipmentStatus::IN_TRANSIT,
        'agent-hold' => ShipmentStatus::HOLD,
        'agent-returning' => ShipmentStatus::HOLD,
        'delivered' => ShipmentStatus::DELIVERED,
        'partial-delivered' => ShipmentStatus::PARTIAL,
        'returned' => ShipmentStatus::RETURNED,
        'cancelled' => ShipmentStatus::CANCELLED,
    ];

    public function book(CourierAccount $account, array $parcel, ?DeliveryZone $zone): Booked
    {
        if ($zone === null || $zone->area_ref === null) {
            throw ValidationException::withMessages(['zone_id' => __('commerce::shipment.refuse.zone_needs_area')]);
        }

        $answer = $this->call($account, 'post', '/parcel', [
            'customer_name' => mb_substr($parcel['name'], 0, 100),
            'customer_phone' => $parcel['phone'],
            'delivery_area' => $zone->name,
            'delivery_area_id' => $zone->area_ref,
            'customer_address' => mb_substr($parcel['address'], 0, 250),
            'merchant_invoice_id' => $parcel['invoice'],
            'cash_collection_amount' => Money::round($parcel['cod'], 0),
            'parcel_weight' => max(1, $parcel['weight_grams']),
            'instruction' => mb_substr((string) ($parcel['note'] ?? ''), 0, 200),
            'value' => Money::round($parcel['cod'], 0),
        ]);

        $id = (string) ($answer['tracking_id'] ?? '');

        if ($id === '') {
            throw ValidationException::withMessages(['courier' => __('commerce::shipment.refuse.courier_said_no')]);
        }

        return new Booked($id, $id, null, $answer);
    }

    public function track(CourierAccount $account, Shipment $shipment): Tracked
    {
        $answer = $this->call($account, 'get', '/parcel/info/'.rawurlencode($shipment->consignment_id), [], false);
        $parcel = is_array($answer['parcel'] ?? null) ? $answer['parcel'] : [];
        $said = (string) ($parcel['status'] ?? '');
        $word = (string) preg_replace('/[\s_]+/', '-', mb_strtolower(trim($said)));
        $fee = isset($parcel['charge']) && is_numeric($parcel['charge']) ? (string) $parcel['charge'] : null;

        return new Tracked(self::WORDS[$word] ?? null, $said !== '' ? $said : null, $fee, $parcel);
    }

    public function hookConsignment(CourierAccount $account, array $input, array $headers): ?string
    {
        $id = (string) ($input['tracking_number'] ?? $input['tracking_id'] ?? '');

        return $id !== '' ? $id : null;
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function call(CourierAccount $account, string $verb, string $path, array $body, bool $mustAnswer = true): array
    {
        $base = $account->sandbox ? self::SANDBOX : self::LIVE;

        try {
            $request = Http::timeout(30)->acceptJson()->withHeaders(['API-ACCESS-TOKEN' => 'Bearer '.$account->secret('access_token')]);
            $answer = ($verb === 'get' ? $request->get($base.$path) : $request->post($base.$path, $body))->json();
        } catch (Throwable) {
            $answer = null;
        }

        if (! is_array($answer)) {
            if ($mustAnswer) {
                throw ValidationException::withMessages(['courier' => __('commerce::shipment.refuse.courier_down')]);
            }

            return [];
        }

        return $answer;
    }
}
