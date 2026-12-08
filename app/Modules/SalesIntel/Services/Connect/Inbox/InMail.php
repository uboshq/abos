<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect\Inbox;

/**
 * ইনবক্সের একটা মেইল — যতটুকু বিক্রয়ের ফাইল নিতে লাগে ([[MailedSales]])।
 *
 * ⓘ `automatic` = যন্ত্রের পাঠানো (Auto-Submitted, ছুটির উত্তর, ফেরত-মেইল, তালিকার মেইল) — এর উত্তর দেওয়া হয় না, নইলে দুই
 *   যন্ত্র একে অন্যকে চিরকাল উত্তর দিত।
 */
final readonly class InMail
{
    /**
     * @param  list<string>  $to  To আর Cc-র সব ঠিকানা, ছোট হাতের
     * @param  list<array{name: string, bytes: string}>  $files
     */
    public function __construct(
        public string $id,
        public string $messageId,
        public string $from,
        public array $to,
        public string $subject,
        public bool $automatic,
        public array $files,
    ) {}
}
