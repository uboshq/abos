<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * গ্রাহককে বিপণনের খবর পাঠানো যায় কি — চ্যানেল ধরে (sms, email)। ডিজিটাল কমার্স D5জ (25 Dec 2026)।
 *
 * ⓘ সম্মতির খাতা CRM-এর (শাখাপিছু সম্মতি)। CRM না থাকলে কোরের খালি বাস্তবায়ন ([[\App\Core\Services\NoCustomerConsent]]) — null, মানে "জানা নেই":
 *    তখন যে পাঠায় সে নিজের জায়গায় নেওয়া স্পষ্ট সম্মতি দেখে (যেমন কার্টের "মনে করিয়ে দিন" ঘর)।
 * ⛔ false মানে না — কোনো অবস্থাতেই পাঠানো নয়।
 */
interface CustomerConsent
{
    /** @return bool|null true = রাজি, false = না, null = জানা নেই */
    public function allows(int $customerId, string $channel): ?bool;
}
