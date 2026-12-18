<?php

declare(strict_types=1);

namespace App\Core\Contracts;

/**
 * ক্রেতার নিজের মুখে বলা "হ্যাঁ/না" সম্মতির খাতায় লেখা — চ্যানেল ধরে (sms, email)। ডিজিটাল কমার্স D6 কনসেন্ট (30 Dec 2026)।
 *
 * ⓘ খাতা CRM-এর (শাখাপিছু, প্রতিটা কথা নতুন সারি — ConsentRegister::record())। CRM না থাকলে কোরের খালি বাস্তবায়ন
 *    ([[\App\Core\Services\NoConsentRecorder]]): canRecord() = false — তখন দোকান হ্যাঁ/না-র ঘরই দেখায় না (মিথ্যা প্রতিশ্রুতি নয়)।
 * ⓘ পড়া [[CustomerConsent]]-এ; এটা কেবল লেখা।
 */
interface ConsentRecorder
{
    public function canRecord(): bool;

    /** @param string $proof কোথায় বলেছিলেন (যেমন "web checkout SHOP1") */
    /** ⓘ $byStaff — কর্মী গ্রাহকের মুখের কথা লিখলেন (কাউন্টার): লেখক সেই কর্মী, উৎস "হাতে লেখা" */
    public function record(int $customerId, string $channel, bool $yes, string $proof, bool $byStaff = false): void;
}
