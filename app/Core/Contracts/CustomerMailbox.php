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
     * @throws \LogicException পাঠানো না গেলে, কারণসহ
     */
    public function send(User $user, string $to, string $subject, string $text): string;
}
