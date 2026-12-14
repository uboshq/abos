<?php

declare(strict_types=1);

namespace App\Core\Platform\Billing;

/**
 * ⭐ ফোনে স্বয়ংক্রিয় ভয়েস কল / ভয়েস বার্তা — দরজা (মালিক, ১৫ ডিসেম্বর ২০২৬: "তাকে একটা অটোমেটিক ভয়েস কল যাবে … বা ভয়েস মেসেজ")।
 * ⓘ সেবাদাতা (বাংলাদেশের IVR / ভয়েস-SMS) পরে বাছা হবে — তার ক্লাস এটা মানলেই চলবে, [[AppServiceProvider]]-এ বাঁধা।
 * ⓘ আজ [[LogVoiceCaller]] — কেবল খাতায় লেখে ("logged"), কাউকে ফোন করে না।
 */
interface VoiceCaller
{
    /** @return array{status: string, detail: ?string} status: sent · logged · failed */
    public function call(string $phone, string $message): array;
}
