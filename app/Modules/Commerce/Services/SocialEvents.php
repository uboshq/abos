<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\CustomerConsent;
use App\Core\Services\DuplicateGuard;
use App\Core\Support\Money;
use App\Core\Support\PhoneInput;
use App\Modules\Commerce\Jobs\SendSocialEvent;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\SocialChannel;
use App\Modules\Commerce\Models\Storefront;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * ⭐ D6গ (27 Dec 2026) — Facebook/Instagram/TikTok: কোথা থেকে এল, আর অর্ডারের খবর সার্ভার থেকে।
 *
 * ── কোথা থেকে ───────────────────────────────────────────────────
 * - দোকানের পাতা খোলার সময় utm_source / fbclid / ttclid সেশনে (দোকান ধরে, ৭ দিন); অর্ডারে `source` আর `click_ids`।
 *
 * ── অর্ডারের খবর (Meta Conversions API, TikTok Events API) ────────
 * - ওয়েবের অর্ডার বসলে, দোকানে চালু সংযোগপ্রতি একটা সারির কাজ ([[SendSocialEvent]]) — অর্ডার বসাতে দেরি হয় না, ওদের সার্ভার বসে থাকলেও না।
 * - event_id = অর্ডারের public_id — ব্রাউজারের পিক্সেলও পাঠালে ওরা একটা ধরে (দুবার গোনে না)।
 * - ক্রেতার ফোন যায় কেবল SHA-256 করে (ওদের নিয়মে 880…), নাম/ঠিকানা কখনো নয়; সম্মতির খাতা ([[CustomerConsent]]) 'ads'-এ "না" বললে কিছুই নয়।
 * - ⛔ চাবি অনুরোধের ভেতরে (TikTok-এ হেডারে, Meta-য় body-তে) — ঠিকানায় নয়, তাই লগে ওঠে না; ভুল হলে কেবল ভুলের কোড রাখা হয়।
 */
final class SocialEvents
{
    public const SESSION = 'commerce_source.';

    public const META_URL = 'https://graph.facebook.com/v21.0/%s/events';

    public const TIKTOK_URL = 'https://business-api.tiktok.com/open_api/v1.3/event/track/';

    /** Gap 85: GA4 Measurement Protocol (debug address when the test code is set) */
    public const GA4_URL = 'https://www.google-analytics.com/mp/collect';

    public const GA4_DEBUG_URL = 'https://www.google-analytics.com/debug/mp/collect';

    public function __construct(private readonly CustomerConsent $consent) {}

    /** ⭐ D6 কনসেন্ট — দোকান জিজ্ঞেস করতে বললে কেবল "হ্যাঁ"-র পরে */
    public const ADS_SESSION = 'commerce.ads.';

    public function adsAllowed(Request $request, Storefront $shop): bool
    {
        return ! $shop->ads_consent || $request->session()->get(self::ADS_SESSION.$shop->id) === 'yes';
    }

    public function remember(Request $request, Storefront $shop): void
    {
        if (! $this->adsAllowed($request, $shop)) {
            return;
        }

        $utm = strtolower(trim(PhoneInput::text($request, 'utm_source', '')));
        $fbclid = PhoneInput::text($request, 'fbclid', '');
        $ttclid = PhoneInput::text($request, 'ttclid', '');

        if ($utm === '' && $fbclid === '' && $ttclid === '') {
            return;
        }

        $source = match (true) {
            in_array($utm, ['facebook', 'fb', 'meta'], true) => 'facebook',
            in_array($utm, ['instagram', 'ig'], true) => 'instagram',
            in_array($utm, ['tiktok', 'tt'], true) => 'tiktok',
            in_array($utm, ['google', 'gads', 'shopping'], true) => 'google',
            $fbclid !== '' => 'facebook',
            $ttclid !== '' => 'tiktok',
            default => 'other',
        };

        $clicks = array_filter([
            // ⓘ Meta-র fbc ছাঁচ: fb.1.<সময় মিলিসেকেন্ড>.<fbclid>
            'fbc' => $fbclid !== '' ? 'fb.1.'.((int) (microtime(true) * 1000)).'.'.mb_substr($fbclid, 0, 200) : null,
            'ttclid' => $ttclid !== '' ? mb_substr($ttclid, 0, 200) : null,
        ]);

        $request->session()->put(self::SESSION.$shop->id, ['source' => $source, 'clicks' => $clicks, 'at' => now()->getTimestamp()]);
    }

    /** @return array{source: string|null, clicks: array<string, string>} */
    public function remembered(Request $request, Storefront $shop): array
    {
        $kept = $request->session()->get(self::SESSION.$shop->id);

        if (! is_array($kept) || (int) ($kept['at'] ?? 0) < now()->subDays(7)->getTimestamp()) {
            return ['source' => null, 'clicks' => []];
        }

        return ['source' => (string) $kept['source'], 'clicks' => (array) ($kept['clicks'] ?? [])];
    }

    /** ⓘ অর্ডার বসার পরে — চালু সংযোগপ্রতি একটা সারির কাজ */
    public function purchase(OnlineOrder $order): void
    {
        $channels = SocialChannel::query()->where('storefront_id', $order->storefront_id)->where('is_active', true)->pluck('id');

        foreach ($channels as $id) {
            SendSocialEvent::dispatch((int) $order->company_id, (int) $id, (int) $order->id)->afterCommit();
        }
    }

    /** ⓘ সারির কাজ থেকে; ফেরত: পাঠানো হলো কি না */
    public function send(SocialChannel $channel, OnlineOrder $order): bool
    {
        if (! $channel->is_active) {
            return false;
        }

        if ($order->customer_id !== null && $this->consent->allows((int) $order->customer_id, 'ads') === false) {
            return false;
        }

        $order->loadMissing('salesOrder.lines.product', 'storefront');
        $payload = match ($channel->kind) {
            'tiktok' => $this->tiktok($channel, $order),
            'ga4' => $this->ga4($order),
            default => $this->meta($channel, $order),
        };

        try {
            $response = match ($channel->kind) {
                'tiktok' => Http::timeout(10)->withHeaders(['Access-Token' => $channel->access_token])->post(self::TIKTOK_URL, $payload),
                // Gap 85: server to server — no script on the buyer's page, so the shop's CSP stays as it is
                'ga4' => Http::timeout(10)->post((filled($channel->test_code) ? self::GA4_DEBUG_URL : self::GA4_URL).'?'.http_build_query([
                    'measurement_id' => $channel->pixel_id, 'api_secret' => $channel->access_token]), $payload),
                default => Http::timeout(10)->post(sprintf(self::META_URL, rawurlencode($channel->pixel_id)), [...$payload, 'access_token' => $channel->access_token]),
            };

            // GA4 answers 2xx with no body; its debug address lists problems in validationMessages
            $ok = $response->successful() && ($channel->kind !== 'tiktok' || (int) $response->json('code', -1) === 0)
                && ($channel->kind !== 'ga4' || ! filled($channel->test_code) || (array) $response->json('validationMessages', []) === []);
            $channel->forceFill($ok ? ['last_sent_at' => now(), 'last_error' => null] : ['last_error' => 'HTTP '.$response->status().' '.mb_substr((string) $response->json('message', $response->json('error.message', '')), 0, 200)])->save();

            return $ok;
        } catch (Throwable $e) {
            $channel->forceFill(['last_error' => mb_substr(class_basename($e), 0, 200)])->save();

            return false;
        }
    }

    /** @return array<string, mixed> */
    private function meta(SocialChannel $channel, OnlineOrder $order): array
    {
        $user = array_filter([
            'ph' => ($phone = $this->hashedPhone($order)) !== null ? [$phone] : null,
            'fbc' => $order->click_ids['fbc'] ?? null,
            'external_id' => $order->customer_id !== null ? [hash('sha256', 'c'.$order->customer_id)] : null,
        ]);

        return array_filter([
            'data' => [[
                'event_name' => 'Purchase',
                'event_time' => $order->created_at?->getTimestamp() ?? now()->getTimestamp(),
                'event_id' => (string) $order->public_id,
                'action_source' => 'website',
                'event_source_url' => route('commerce.storefront.show', $order->storefront?->public_id),
                'user_data' => $user,
                'custom_data' => [
                    'currency' => $order->storefront?->currency ?? 'BDT',
                    'value' => Money::jsonNumber((string) ($order->salesOrder?->total ?? '0')),
                    'content_type' => 'product',
                    'content_ids' => $this->lines($order)->pluck('id')->all(),
                    'order_id' => (string) $order->public_id,
                ],
            ]],
            'test_event_code' => $channel->test_code,
        ]);
    }

    /**
     * Gap 85: GA4 purchase. ⛔ No phone, name or address — only a pseudonymous client id (hash of the buyer / order) and
     * the order's public id, value and items.
     *
     * @return array<string, mixed>
     */
    private function ga4(OnlineOrder $order): array
    {
        $who = $order->customer_id !== null ? 'c'.$order->customer_id : 'o'.$order->public_id;

        return [
            'client_id' => sprintf('%u.%d', crc32(hash('sha256', $who)), $order->created_at?->getTimestamp() ?? now()->getTimestamp()),
            'timestamp_micros' => (int) (($order->created_at?->getTimestamp() ?? now()->getTimestamp()) * 1000000),
            'events' => [[
                'name' => 'purchase',
                'params' => [
                    'transaction_id' => (string) $order->public_id,
                    'currency' => $order->storefront?->currency ?? 'BDT',
                    'value' => Money::jsonNumber((string) ($order->salesOrder?->total ?? '0')),
                    'items' => $this->lines($order)->map(fn (array $l) => ['item_id' => $l['id'], 'quantity' => $l['qty'], 'price' => $l['price']])->all(),
                ],
            ]],
        ];
    }

    /** @return array<string, mixed> */
    private function tiktok(SocialChannel $channel, OnlineOrder $order): array
    {
        return array_filter([
            'event_source' => 'web',
            'event_source_id' => $channel->pixel_id,
            'test_event_code' => $channel->test_code,
            'data' => [[
                'event' => 'PlaceAnOrder',
                'event_time' => $order->created_at?->getTimestamp() ?? now()->getTimestamp(),
                'event_id' => (string) $order->public_id,
                'user' => array_filter([
                    'phone' => $this->hashedPhone($order),
                    'ttclid' => $order->click_ids['ttclid'] ?? null,
                    'external_id' => $order->customer_id !== null ? hash('sha256', 'c'.$order->customer_id) : null,
                ]),
                'page' => ['url' => route('commerce.storefront.show', $order->storefront?->public_id)],
                'properties' => [
                    'currency' => $order->storefront?->currency ?? 'BDT',
                    'value' => Money::jsonNumber((string) ($order->salesOrder?->total ?? '0')),
                    'content_type' => 'product',
                    'contents' => $this->lines($order)->map(fn (array $l) => ['content_id' => $l['id'], 'quantity' => $l['qty'], 'price' => $l['price']])->all(),
                    'order_id' => (string) $order->public_id,
                ],
            ]],
        ]);
    }

    /** @return \Illuminate\Support\Collection<int, array{id: string, qty: int|float, price: int|float}> */
    private function lines(OnlineOrder $order): \Illuminate\Support\Collection
    {
        return collect($order->salesOrder?->lines ?? [])->map(fn ($l) => [
            'id' => (string) ($l->product?->code ?? $l->product_id),
            'qty' => Money::jsonNumber((string) $l->ordered_qty, 4),
            'price' => Money::jsonNumber((string) $l->rate),
        ])->values();
    }

    /** ⓘ ওদের নিয়ম: দেশের কোডসহ কেবল অঙ্ক, তারপর SHA-256 (বাংলাদেশ 880 + শেষ ১০ অঙ্ক) */
    private function hashedPhone(OnlineOrder $order): ?string
    {
        $nine = DuplicateGuard::normalisePhone($order->ship_phone);

        return strlen($nine) === 9 ? hash('sha256', '8801'.$nine) : null;
    }
}
