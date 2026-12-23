<?php

declare(strict_types=1);

namespace App\Modules\Beauty\Services\Digital;

use App\Core\Services\DuplicateGuard;
use App\Core\Support\CompanyContext;
use Illuminate\Support\Facades\Cache;

/**
 * ⛔ এক ফোনে কোডের SMS — দরজা ধরে ঘণ্টায় পাঁচটা, দিনে বিশটা, কোম্পানি ধরে (নিরাপত্তা নিরীক্ষা, ২৩ ডিসেম্বর ২০২৬;
 *   [[NoPhoneIsFloodedWithCodeTextsTest]])।
 *
 * সাইটের তিন দরজা (সময় ধরা, ক্লাস, নিজের পাতায় ঢোকা) লগইন ছাড়াই নম্বরে কোড পাঠায়। আগে সীমা ছিল কেবল IP ধরে, তাই অনেক IP
 * থেকে একই নম্বরে অগুনতি SMS যেত — খরচ আমাদের SMS-এর টাকায়, আর মানুষটা কোডে ডুবে যেতেন।
 * ⓘ মিনিটের ফাঁক নেই, আর দরজা আলাদা: বুক করেই নিজের পাতায় ঢোকা, বা পরপর দুইটা সময় ধরা — সত্যিকারের গ্রাহকের কাজ আটকায় না।
 */
final class PhoneCodeGate
{
    public const PER_HOUR = 5;

    public const PER_DAY = 20;

    /** এই দরজা থেকে এই নম্বরে এখন কোড পাঠানো যায় কি না — হ্যাঁ হলে গোনাও হয়ে গেল */
    public function mayText(string $door, string $phone): bool
    {
        $base = 'beauty-code-text:'.$door.':'.CompanyContext::id().':'.hash('sha256', DuplicateGuard::normalisePhone($phone));

        Cache::add($base.':hour', 0, 3600);
        Cache::add($base.':day', 0, 86400);
        $hour = (int) Cache::increment($base.':hour');
        $day = (int) Cache::increment($base.':day');

        return $hour <= self::PER_HOUR && $day <= self::PER_DAY;
    }
}
