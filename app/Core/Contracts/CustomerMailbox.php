<?php

declare(strict_types=1);

namespace App\Core\Contracts;

use App\Models\User;

/**
 * গ্রাহককে মেইলে উত্তর, অন্য মডিউলের চোখে। মেইল পাঠানোর দরজা একটাই: Mail মডিউলের MailSender ([[MailCustomerMailbox]])।
 *
 * ⓘ CRM-এর ইনবক্স এখান দিয়ে মেইলের কথোপকথনে উত্তর দেয়, Mail-এর ক্লাস সরাসরি ডাকে না — তাই Mail বন্ধ থাকলেও CRM চলে,
 *   আর তখন মেইলের উত্তরের ঘর বন্ধ থাকে ([[NoCustomerMailbox]]: পাঠানো যায় না, মিথ্যা "পাঠানো হল" নয়)।
 * ⛔ কর্মী নিজের, বা যে দলের মেইলবক্সে তাঁর পাঠানোর অধিকার আছে, কেবল সেখান থেকেই পাঠান — নিয়ম Mail-এর ([[MailAccess::canSendFrom()]])।
 */
interface CustomerMailbox
{
    /** এই কর্মী কি এখন কোনো মেইলবক্স থেকে পাঠাতে পারেন */
    public function canSend(User $user): bool;

    /**
     * একজনকে সাদা লেখায় মেইল — পাঠানো মেইলের Message-ID ফেরে।
     *
     * ⭐ $tracking (CRM দ্বিতীয় ফাঁক ৪ — রেকর্ড থেকে ১:১ মেইল): sendPromotion-এর একই আকার — খোলার ছবি আর লিংকের ঘুরপথ; খালি = কিছু নয়।
     *
     * @param  array{open?: string, links?: array<string, string>}  $tracking
     *
     * @throws \LogicException পাঠানো না গেলে, কারণসহ
     */
    public function send(User $user, string $to, string $subject, string $text, array $tracking = [], ?string $fromBox = null): string;

    /**
     * ⭐ CRM ষষ্ঠ তালিকা ৪২ — শাখার প্রেরক: $fromBox (বাক্সের public_id) দিলে সেখান থেকে, যদি কর্মীর সেখান থেকে পাঠানোর অধিকার থাকে;
     *   নইলে আগের মতো কর্মীর নিজের বাক্স। কোম্পানির ভাগের বাক্সগুলো — public_id → নাম।
     *
     * @return array<string, string>
     */
    public function sharedBoxes(): array;

    /** ⭐ ৪২ — এই ঠিকানা মেইলে বন্ধ করেছেন কি না (বন্ধের খাতা Mail-এর) */
    public function stopped(string $to): bool;

    /** কোম্পানির নিজে-পাঠানোর মেইলবক্স ঠিক করা আর চালু কি না — প্রচারণার মেইল সেখান থেকেই যায় */
    public function canSendPromotions(): bool;

    /**
     * প্রচারণার মেইল — কোম্পানির নিজে-পাঠানোর বাক্স থেকে, নিচে "বন্ধ করুন" লিংক আর এক-ক্লিকে বন্ধের header (RFC 8058)।
     * ⛔ যিনি মেইলে প্রচারণা বন্ধ করেছেন তাঁকে যায় না — তখন null।
     *
     * @param  string  $source  কোন প্রচারণা (বন্ধের খাতায় লেখা থাকে)
     * @param  array{open?: string, links?: array<string, string>}  $tracking  খোলা-ক্লিক মাপা (CRM): `open` = ১×১ ছবির ঠিকানা;
     *                                                                         `links` = আসল লিংক → ঘুরপথ (দেখানো লেখা আসলটাই)। খালি = কিছু নয়।
     *
     * @throws \LogicException পাঠানো না গেলে, কারণসহ
     */
    public function sendPromotion(string $to, string $subject, string $text, string $source, array $tracking = []): ?string;
}
