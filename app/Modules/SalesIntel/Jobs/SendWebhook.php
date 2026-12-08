<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Jobs;

use App\Modules\SalesIntel\Models\Connect\ApiKey;
use App\Modules\SalesIntel\Models\Connect\WebhookSend;
use App\Modules\SalesIntel\Services\Connect\PublicAddress;
use App\Modules\SalesIntel\Services\Connect\Webhooks;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * ⭐ একটা ওয়েবহুক খবর তাদের ঠিকানায় — সইসহ ([[Webhooks]]; নমুনা v6-এর পর্দা ২৭)।
 *
 * ⓘ ২xx = পৌঁছেছে। নইলে আবার চেষ্টা: ১ মিনিট, ৫ মিনিট, ১৫ মিনিট, ১ ঘণ্টা, ৬ ঘণ্টা — তারপর খাতায় "ব্যর্থ" (তারা "আমার পাঠানোর
 *   ফল" পড়ে যা হারিয়েছে তা মিলিয়ে নিতে পারে; খবর কেবল সুবিধা, সত্য সেখানে)।
 * ⛔ পাঠানোর ঠিক আগে ঠিকানা আবার দেখা ([[PublicAddress]]) — ভেতরের নেটওয়ার্ক হলে পাঠানো নয়, আবার চেষ্টাও নয়।
 * ⛔ অন্যত্র ঘুরিয়ে দেওয়া (redirect) মানা হয় না — নইলে ঘুরিয়ে ভেতরের ঠিকানায় আনা যেত।
 * ⓘ একই খবর দুবার পৌঁছাতে পারে (তাদের উত্তর হারালে) — `X-SI-Delivery` দেখে তারা চিনে নেয়।
 */
final class SendWebhook implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const TIMEOUT_SECONDS = 10;

    public int $tries = 6;

    public function __construct(
        public readonly int $companyId,
        public readonly int $sendId,
    ) {}

    /** @return list<int> */
    public function backoff(): array
    {
        return [60, 300, 900, 3600, 21600];
    }

    public function handle(): void
    {
        Webhooks::inCompany($this->companyId, function (): void {
            $send = WebhookSend::query()->find($this->sendId);
            if ($send === null || $send->status === 'sent') {
                return;
            }
            $key = ApiKey::query()->find($send->api_key_id);
            if ($key === null || $key->webhook_url === null || $key->webhook_secret === null || $key->revoked_at !== null) {
                $send->forceFill(['status' => 'failed', 'last_error' => 'no address'])->save();

                return;
            }
            if (! PublicAddress::ok($key->webhook_url)) {
                $send->forceFill(['status' => 'failed', 'attempts' => $send->attempts + 1, 'last_error' => 'address is not on the public internet'])->save();

                return;
            }

            $body = (string) json_encode(['id' => $send->public_id, 'event' => $send->event, 'created_at' => $send->created_at->toIso8601String(),
                'data' => $send->payload], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $time = now()->getTimestamp();

            try {
                $response = Http::withHeaders([
                    'X-SI-Event' => $send->event,
                    'X-SI-Delivery' => $send->public_id,
                    'X-SI-Signature' => Webhooks::signature($key->webhook_secret, $time, $body),
                ])->withOptions(['allow_redirects' => false])->timeout(self::TIMEOUT_SECONDS)
                    ->withBody($body, 'application/json')->post($key->webhook_url);
                $ok = $response->successful();
                $status = $response->status();
                $error = $ok ? null : 'HTTP '.$status;
            } catch (Throwable $e) {
                $ok = false;
                $status = null;
                $error = mb_substr($e->getMessage(), 0, 255);
            }

            $last = $this->attempts() >= $this->tries;
            $send->forceFill([
                'attempts' => $send->attempts + 1, 'last_status' => $status, 'last_error' => $error,
                'status' => $ok ? 'sent' : ($last ? 'failed' : 'pending'), 'sent_at' => $ok ? now() : null,
            ])->save();

            if (! $ok && ! $last) {
                // ⓘ ভুল নয়, অপেক্ষা — খাতায় ভুলের ঢল না তুলে পরের চেষ্টা সময়মতো
                $this->release($this->backoff()[min($this->attempts(), count($this->backoff())) - 1] ?? 60);
            }
        });
    }
}
