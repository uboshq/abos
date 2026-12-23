<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Pms\Drivers;

use App\Core\Security\PublicAddress;
use App\Modules\Beauty\Models\PmsLink;
use App\Modules\Beauty\Pms\PmsDriver;
use App\Modules\Beauty\Pms\PmsResult;
use App\Modules\Beauty\Pms\RoomChargePayload;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * ⭐ সাধারণ HTTP ড্রাইভার — Opera-র মাঝের সংযোগ (OHIP/middleware) বা যেকোনো PMS যে JSON নেয়।
 *
 * - যাচাই: GET {endpoint}/guests?room=&name= → 200 {"match": true|false}; 404 = মেলে না; অন্য কিছু বা সাড়া নেই = null (যাচাই হলো না)।
 * - পাঠানো: POST {endpoint}/charges, JSON ([[RoomChargePayload::toArray()]]); শিরোনামে `Idempotency-Key` (চার্জের চাবি, প্রতিটা চেষ্টায়
 *   একই) আর `X-Signature: sha256=<hex>` (বডির HMAC, শাখার গোপন চাবিতে)।
 *   2xx {"status": "accepted"|"pending", "ref": "..."} → গৃহীত বা পাঠানো (PMS পরে ফিরতি খবর দেবে); 409 = আগেই নেওয়া (একই চাবি) → গৃহীত;
 *   অন্য 4xx → ফেরত (আবার পাঠালেও একই); 5xx, 429 বা সাড়া নেই → পরে আবার।
 * ⛔ নিরাপত্তা-নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬ (SSRF): ঠিকানা শাখার প্রশাসকের লেখা, আর PMS-এর উত্তর (অবস্থা, বার্তা) পর্দায় ওঠে — ভেতরের
 *   ঠিকানা (10.x, 127.0.0.1, মেঘের মেটাডেটা) দিলে আমাদের সার্ভার দিয়ে ভেতরের নেটওয়ার্ক দেখা যেত। এখন প্রতিটা ডাকের ঠিক আগে
 *   [[PublicAddress]] (DNS rebinding-ও ধরে), আর অন্য ঠিকানায় ঘুরে যাওয়া নয়।
 */
final class HttpPmsDriver implements PmsDriver
{
    private const TIMEOUT = 10;

    public function verifyGuest(PmsLink $link, string $room, string $guest): ?bool
    {
        if (blank($link->endpoint) || ! PublicAddress::ok((string) $link->endpoint)) {
            return null;
        }
        try {
            $query = ['room' => $room, 'name' => $guest];
            $response = Http::timeout(self::TIMEOUT)->acceptJson()->withOptions(['allow_redirects' => false])
                ->withHeaders(['X-Signature' => $this->sign($link, http_build_query($query))])
                ->get(rtrim((string) $link->endpoint, '/').'/guests', $query);
        } catch (ConnectionException) {
            return null;
        }
        if ($response->status() === 404) {
            return false;
        }

        return $response->successful() && is_bool($response->json('match')) ? (bool) $response->json('match') : null;
    }

    public function post(PmsLink $link, RoomChargePayload $charge): PmsResult
    {
        if (blank($link->endpoint)) {
            return PmsResult::refused(__('beauty::pms.no_endpoint'));
        }
        if (! PublicAddress::ok((string) $link->endpoint)) {
            return PmsResult::refused(__('beauty::pms.endpoint_not_public'));
        }
        $body = (string) json_encode($charge->toArray(), JSON_UNESCAPED_UNICODE);
        try {
            $response = Http::timeout(self::TIMEOUT)->acceptJson()->withOptions(['allow_redirects' => false])
                ->withHeaders(['Idempotency-Key' => $charge->key, 'X-Signature' => $this->sign($link, $body)])
                ->withBody($body, 'application/json')
                ->post(rtrim((string) $link->endpoint, '/').'/charges');
        } catch (ConnectionException $e) {
            return PmsResult::retry(mb_substr(__('beauty::pms.no_answer').' '.$e->getMessage(), 0, 250));
        }

        return $this->read($response);
    }

    private function read(Response $response): PmsResult
    {
        $ref = is_scalar($response->json('ref')) ? mb_substr((string) $response->json('ref'), 0, 80) : null;
        if ($response->status() === 409) {
            return PmsResult::accepted($ref);
        }
        if ($response->successful()) {
            return $response->json('status') === 'pending' ? PmsResult::sent($ref) : PmsResult::accepted($ref);
        }
        $said = is_scalar($response->json('message')) ? (string) $response->json('message') : '';
        $message = mb_substr('HTTP '.$response->status().($said !== '' ? ' · '.$said : ''), 0, 250);

        return $response->status() === 429 || $response->serverError() ? PmsResult::retry($message) : PmsResult::refused($message);
    }

    /** বডির HMAC — PMS-এর দিকেও একই চাবি; ফিরতি খবরও একইভাবে HMAC-চিহ্নসহ ([[\App\Modules\Beauty\Http\Controllers\Api\PmsCallbackController]]) */
    public function sign(PmsLink $link, string $body): string
    {
        return 'sha256='.hash_hmac('sha256', $body, (string) $link->secret);
    }
}
