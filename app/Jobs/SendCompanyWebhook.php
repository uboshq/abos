<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Core\Platform\Models\CompanyWebhook;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * ⭐ একটা ঘটনা একটা webhook-এ পাঠানো (১৬ ডিসেম্বর ২০২৬)।
 * ⓘ `X-Managio-Delivery` একই থাকে প্রতি চেষ্টায় — গ্রহীতা দ্বিতীয়বার এলে চিনতে পারে।
 * ⛔ উত্তরের শরীর রাখা হয় না; কেবল কোড আর ছোট ভুলের লেখা।
 */
final class SendCompanyWebhook implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    private string $delivery;

    /** @param array<string, mixed> $data */
    public function __construct(public int $webhookId, public string $event, public array $data)
    {
        $this->delivery = (string) Str::uuid();
    }

    public function handle(): void
    {
        $hook = CompanyWebhook::query()->find($this->webhookId);

        if ($hook === null || ! $hook->is_active || CompanyWebhook::isPrivateHost((string) parse_url($hook->url, PHP_URL_HOST))) {
            return;
        }

        $body = (string) json_encode([
            'event' => $this->event,
            'delivery' => $this->delivery,
            'company_id' => $hook->company_id,
            'sent_at' => now()->toIso8601String(),
            'data' => $this->data,
        ], JSON_UNESCAPED_UNICODE);

        $status = null;
        $error = null;

        try {
            $response = Http::timeout(10)->withHeaders([
                'Content-Type' => 'application/json',
                'X-Managio-Event' => $this->event,
                'X-Managio-Delivery' => $this->delivery,
                'X-Managio-Signature' => 'sha256='.hash_hmac('sha256', $body, $hook->secret),
            ])->withBody($body, 'application/json')->post($hook->url);
            $status = $response->status();
        } catch (Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 500);
        }

        $ok = $status !== null && $status >= 200 && $status < 300;

        DB::table('company_webhook_sends')->updateOrInsert(
            ['delivery' => $this->delivery],
            ['company_webhook_id' => $hook->id, 'event' => $this->event, 'status' => $status, 'attempts' => $this->attempts(),
                'error' => $ok ? null : ($error ?? 'HTTP '.$status), 'updated_at' => now(), 'created_at' => now()],
        );

        $fails = $ok ? 0 : $hook->fails + 1;
        $hook->forceFill([
            'last_status' => $status,
            'last_sent_at' => now(),
            'fails' => $fails,
            'is_active' => $fails < CompanyWebhook::GIVE_UP_AFTER,
        ])->saveQuietly();

        if (! $ok && $this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 3600);
        }
    }
}
