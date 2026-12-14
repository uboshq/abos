<?php

declare(strict_types=1);

namespace App\Core\Platform\Billing;

/** ⓘ সেবাদাতা বসানো নেই — কল হয় না, কেবল খাতায় যা বলা হত তা লেখা ([[VoiceCaller]]) */
final class LogVoiceCaller implements VoiceCaller
{
    public function call(string $phone, string $message): array
    {
        return ['status' => 'logged', 'detail' => mb_substr($message, 0, 480)];
    }
}
