<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect;

use App\Core\Support\CompanyContext;
use App\Modules\SalesIntel\Jobs\SendWebhook;
use App\Modules\SalesIntel\Models\Connect\ApiCall;
use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\WaitingEntry;
use App\Modules\SalesIntel\Models\Connect\WebhookSend;
use App\Modules\SalesIntel\Models\Entry;

/**
 * ⭐ উল্টো দিকে খবর — ওয়েবহুক (নমুনা v6-এর পর্দা ২৭; মালিক, ৭ ডিসেম্বর ২০২৬: "প্রতিটা খবরে আমাদের সই, যাতে নকল ধরা যায়")।
 *
 * খবর চারটা — কেবল সেই চাবির পাঠানো নিয়ে, যার ঠিকানা আছে:
 * - `entry.landed`  এন্ট্রি ঢুকল (সরাসরি, বা অপেক্ষার পরে কোড মেলানোয়)
 * - `entry.waiting` অচেনা কোডে পুরোটা অপেক্ষায় (কোন কোডগুলো)
 * - `entry.dropped` অপেক্ষার এন্ট্রি বাদ দেওয়া হল (কারণ)
 * - `entry.decided` যাচাইয়ে সিদ্ধান্ত — অনুমোদিত, বাতিল বা সংশোধনে ফেরত (কারণ)
 *
 * ⓘ প্রতিটা খবর আগে খাতায় ([[WebhookSend]]), তারপর সারিতে ([[SendWebhook]]) — পোস্ট বা যাচাই কখনো তাদের সার্ভারের ধীরতায় আটকায় না।
 * ⓘ সই: `X-SI-Signature: t=<unix>,v1=<hex>` — HMAC-SHA256(`<t>.<body>`, চাবির গোপন); সময়টা সইয়ের ভেতরে, তাই পুরোনো খবর আবার
 *   পাঠিয়ে ঠকানো যায় না (তাদের দিকে ৫ মিনিটের বেশি পুরোনো ফেলে দিতে বলা আছে, API দলিলে)।
 */
final class Webhooks
{
    public function tell(ApiKey $key, string $event, array $data): ?WebhookSend
    {
        if ($key->webhook_url === null || $key->webhook_secret === null || $key->revoked_at !== null) {
            return null;
        }

        $send = new WebhookSend(['api_key_id' => $key->id, 'event' => $event, 'payload' => $data]);
        $send->save();
        SendWebhook::dispatch((int) $key->company_id, $send->id)->afterCommit();

        return $send;
    }

    /** এন্ট্রিটা কোন চাবি পাঠিয়েছিল — সরাসরি ঢোকা (ডাকের খাতা) বা অপেক্ষার পরে ঢোকা */
    public function keyOf(Entry $entry): ?ApiKey
    {
        $keyId = ApiCall::query()->where('entry_id', $entry->id)->orderBy('id')->value('api_key_id')
            ?? WaitingEntry::query()->where('entry_id', $entry->id)->value('api_key_id');

        return $keyId === null ? null : ApiKey::query()->find((int) $keyId);
    }

    /** @return array<string, mixed> */
    public static function entry(Entry $entry): array
    {
        return ['id' => $entry->public_id, 'kind' => $entry->kind, 'entry_date' => $entry->entry_date->toDateString(),
            'status' => $entry->status, 'net_amount' => (string) $entry->net_amount];
    }

    public function landed(ApiKey $key, Entry $entry, ?string $idempotencyKey): void
    {
        $this->tell($key, 'entry.landed', ['idempotency_key' => $idempotencyKey, 'entry' => self::entry($entry)]);
    }

    public function waiting(ApiKey $key, WaitingEntry $row): void
    {
        $this->tell($key, 'entry.waiting', ['idempotency_key' => $row->idempotency_key, 'id' => $row->public_id, 'waiting' => $row->missing]);
    }

    public function dropped(WaitingEntry $row): void
    {
        $key = ApiKey::query()->find($row->api_key_id);
        if ($key !== null) {
            $this->tell($key, 'entry.dropped', ['idempotency_key' => $row->idempotency_key, 'id' => $row->public_id, 'reason' => $row->drop_reason]);
        }
    }

    public function decided(Entry $entry): void
    {
        $key = $this->keyOf($entry);
        if ($key !== null) {
            $this->tell($key, 'entry.decided', ['entry' => self::entry($entry), 'note' => $entry->getAttribute('decision_note')]);
        }
    }

    /** তাদের সার্ভারে যাওয়া লেখা আর সই — পাঠানো আর পরীক্ষা একই হিসাবে */
    public static function signature(string $secret, int $time, string $body): string
    {
        return 't='.$time.',v1='.hash_hmac('sha256', $time.'.'.$body, $secret);
    }

    /** কোম্পানির প্রসঙ্গ ছাড়া সারির কাজ থেকে ([[SendWebhook]]) */
    public static function inCompany(int $companyId, callable $work): mixed
    {
        return CompanyContext::forCompany($companyId, $work);
    }
}
