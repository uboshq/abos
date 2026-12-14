<?php

declare(strict_types=1);

namespace App\Core\Platform\Billing;

use App\Core\Platform\Models\PlatformSetting;
use Illuminate\Support\Facades\Http;

/**
 * ⭐ ভয়েস কল — যেকোনো HTTP সেবাদাতা (বাংলাদেশের ভয়েস-ব্রডকাস্ট/IVR সেবা) — ঠিকানা আর প্রেরক প্ল্যাটফর্ম সেটিংয়ে,
 * চাবি কেবল .env-এ (ABOS_VOICE_TOKEN) — ডাটাবেসে কখনো নয়।
 * পাঠায়: POST JSON {to, message, sender, language: "bn"}; 2xx = গেছে।
 */
final class HttpVoiceCaller implements VoiceCaller
{
    public function call(string $phone, string $message): array
    {
        $url = PlatformSetting::get('voice_http_url');
        if ($url === '' || ! str_starts_with($url, 'https://')) {
            return ['status' => 'failed', 'detail' => 'voice_http_url missing or not https'];
        }
        try {
            $res = Http::timeout(15)->withToken((string) config('abos.platform.voice_token'))->acceptJson()
                ->post($url, ['to' => $phone, 'message' => $message, 'sender' => PlatformSetting::get('voice_sender'), 'language' => 'bn']);
        } catch (\Throwable $e) {
            return ['status' => 'failed', 'detail' => mb_substr($e->getMessage(), 0, 300)];
        }

        return $res->successful()
            ? ['status' => 'sent', 'detail' => mb_substr($message, 0, 480)]
            : ['status' => 'failed', 'detail' => 'HTTP '.$res->status().' '.mb_substr($res->body(), 0, 200)];
    }
}
