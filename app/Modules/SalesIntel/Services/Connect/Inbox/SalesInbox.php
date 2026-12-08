<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect\Inbox;

/**
 * ⭐ বিক্রয়ের ইনবক্স (পরিকল্পনার গ-৭) — না-পড়া মেইল আনা, পড়া হলে চিহ্ন দেওয়া।
 * ⓘ আসলটা [[ImapSalesInbox]]; পরীক্ষায় নকল — পরীক্ষা কখনো আসল মেইল সার্ভারে যায় না।
 */
interface SalesInbox
{
    /** @return list<InMail> না-পড়া মেইল, পুরোনো আগে; বড়জোর `$limit`টা */
    public function unread(int $limit): array;

    /** কাজ শেষ — আর না-পড়া নয় (পরের টানায় আবার আসে না) */
    public function done(InMail $mail): void;
}
