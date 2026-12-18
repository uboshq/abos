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

        if ($hook === null || ! $hook->is_active) {
            return;
        }

        // ⛔ শুধু https, আর নাম একবারই মেলানো — সব IP সাধারণ হলে তবেই, আর ঐ IP-তেই বাঁধা ([[CompanyWebhook::resolveAddress()]])
        $address = CompanyWebhook::resolveAddress((string) $hook->url);

        // ⓘ নাম এই মুহূর্তে মেলেনি (DNS-এর সাময়িক ঝামেলা) — ঘটনা হারায় না, আগের মতোই পরে আবার চেষ্টা আর ব্যর্থতার গোনায়
        if ($address === CompanyWebhook::UNRESOLVED) {
            $this->record($hook, null, 'dns: the address does not resolve right now');
            $this->failedAttempt($hook, null);

            return;
        }

        // ⛔ http, ব্যক্তিগত/ভেতরের ঠিকানা বা ঠিকানায় লগইন — কখনো নয়; আবার চেষ্টা নয়, গোনায়ও নয় (সেভের সময়েই এগুলো আটকায়)
        if (! is_array($address)) {
            $this->record($hook, null, 'refused: not https, or the address is private, loopback or carries a login');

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
        $location = null;

        try {
            // ⓘ যোগ ৩ সে., মোট ১০ সে. (আগের গ্রহীতারা যেন না ভাঙে); ⛔ redirect মানা নয় (অন্য ঠিকানায় ঘুরিয়ে ভেতরে ঢোকানো যায়)
            // ⓘ ঠিকানা নিজেই IP হলে বাঁধার দরকার নেই — curl নাম মেলায় না
            $options = ['allow_redirects' => false];

            if (! filter_var($address['host'], FILTER_VALIDATE_IP)) {
                $options['curl'] = [CURLOPT_RESOLVE => [$address['host'].':'.$address['port'].':'.(str_contains($address['ip'], ':') ? '['.$address['ip'].']' : $address['ip'])]];
            }

            $response = Http::connectTimeout(3)->timeout(10)->withOptions($options)->withHeaders([
                'Content-Type' => 'application/json',
                'X-Managio-Event' => $this->event,
                'X-Managio-Delivery' => $this->delivery,
                'X-Managio-Signature' => 'sha256='.hash_hmac('sha256', $body, $hook->secret),
            ])->withBody($body, 'application/json')->post($hook->url);
            $status = $response->status();
            $location = $response->header('Location');
        } catch (Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 500);
        }

        // ⓘ redirect — গ্রহীতার ঠিকানা বদলেছে; খাতায় নতুন ঠিকানা, আবার চেষ্টা নয়, আর নিজে-বন্ধের গোনায় নয়
        if ($status !== null && $status >= 300 && $status < 400) {
            $this->record($hook, $status, mb_substr('redirect refused — new address: '.($location !== '' ? $location : '?'), 0, 500));
            $hook->forceFill(['last_status' => $status, 'last_sent_at' => now()])->saveQuietly();

            return;
        }

        if ($this->record($hook, $status, $error)) {
            $hook->forceFill(['last_status' => $status, 'last_sent_at' => now(), 'fails' => 0])->saveQuietly();

            return;
        }

        $this->failedAttempt($hook, $status);
    }

    /** ব্যর্থ চেষ্টা — গোনা বাড়ে, দশে নিজে বন্ধ; চেষ্টা বাকি থাকলে সারিতে পরে আবার */
    private function failedAttempt(CompanyWebhook $hook, ?int $status): void
    {
        $fails = $hook->fails + 1;
        $hook->forceFill([
            'last_status' => $status,
            'last_sent_at' => now(),
            'fails' => $fails,
            'is_active' => $fails < CompanyWebhook::GIVE_UP_AFTER,
        ])->saveQuietly();

        if ($this->attempts() < $this->tries) {
            $this->release($this->backoff[$this->attempts() - 1] ?? 3600);
        }
    }

    /** পাঠানোর খাতায় এক সারি (একই `delivery` প্রতি চেষ্টায় হালনাগাদ) — সফল কিনা ফেরায় */
    private function record(CompanyWebhook $hook, ?int $status, ?string $error): bool
    {
        $ok = $status !== null && $status >= 200 && $status < 300;

        DB::table('company_webhook_sends')->updateOrInsert(
            ['delivery' => $this->delivery],
            ['company_webhook_id' => $hook->id, 'event' => $this->event, 'status' => $status, 'attempts' => $this->attempts(),
                'error' => $ok ? null : ($error ?? 'HTTP '.$status), 'updated_at' => now(), 'created_at' => now()],
        );

        return $ok;
    }
}
