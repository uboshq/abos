<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ⭐ CRM তৃতীয় ফাঁক ১৯ — লিড আর গ্রাহকের রেকর্ড যাচাইয়ের নিয়ম (SF Validation Rules): কোম্পানি নিজে বসায়, যেমন
 * "লিডে ফোন বা ইমেইলের একটা লাগবেই", "উৎস 'রেফারেল' হলে নোট লাগবে"।
 *
 * ⓘ লিড বিক্রয়ের, গ্রাহক গ্রাহক-মডিউলের — তারা সেভের আগে জিজ্ঞেস করে; নিয়ম রাখে CRM ([[RecordRuleBook]])।
 *   CRM বন্ধ থাকলে [[NoRecordRules]] — কোনো বাড়তি নিয়ম নেই। ⓘ ওয়েব-ফর্ম, বুকিং আর ইভেন্টের মতো বাইরের লিডে চলে না।
 */
interface RecordRules
{
    /**
     * ভাঙলে ValidationException (ঘরের নাম => নিয়মের বার্তা)।
     *
     * @param  string  $object  lead | customer
     * @param  array<string, mixed>  $values  সেভের পরে রেকর্ড যেমন দাঁড়াবে
     */
    public function check(string $object, array $values, ?int $branchId): void;
}
