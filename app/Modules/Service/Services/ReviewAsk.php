<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\PartyMessages;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\PartyMessageOptout;
use App\Models\SmsOutbox;
use App\Modules\Service\Models\JobCard;

/**
 * ⭐ সার্ভিসের ফাঁক ৪৭ (১৯ ডিসেম্বর ২০২৬) — মতামত দেওয়ার পরে দোকানের অনলাইন রিভিউর লিংক (Google/Facebook) SMS-এ।
 * ⓘ সেটিং `service.review_url` খালি = বন্ধ। ⛔ Google-এর নিয়মে কেবল খুশি গ্রাহককে বেছে রিভিউ চাওয়া ("review gating") নিষেধ,
 *   তাই ডিফল্ট সবাইকে (`service.review_min_score` = ১); দোকান চাইলে সংখ্যা বাড়াতে পারে — দায় তাদের।
 * ⓘ প্রতি কাজে একবারই (মতামত একবারই নেওয়া হয়)।
 */
final class ReviewAsk
{
    public function __construct(private readonly SettingsService $settings, private readonly SmsOutboxService $sms) {}

    /** @return string|null রিভিউর ঠিকানা, যদি এই নম্বরে চাওয়া হয় */
    public function linkFor(JobCard $job): ?string
    {
        $url = trim((string) $this->settings->get('service.review_url', ''));
        if ($url === '' || ! preg_match('#^https://[^\s]+$#i', $url) || $job->csat_score === null) {
            return null;
        }

        // ⓘ abos-64 — ১–৫ এর বাইরে বসালে কাউকেই বলা হতো না
        return (int) $job->csat_score >= min(5, max(1, (int) $this->settings->get('service.review_min_score', 1))) ? $url : null;
    }

    public function heard(JobCard $job): void
    {
        $url = $this->linkFor($job);
        $phone = PartyMessages::phone($job->customer_phone);
        // ⛔ abos-64 — রিভিউ চাওয়া প্রচারের ধাঁচের বার্তা: খাতার গ্রাহক "বার্তা নয়" বললে SMS নয় (পাতায় লিংক থাকে)
        $optedOut = $job->customer_id !== null && PartyMessageOptout::covers('customer', (int) $job->customer_id);
        if ($url === null || $phone === null || $optedOut || ! $this->sms->hasPhone()) {
            return;
        }
        $company = (string) Company::query()->find(CompanyContext::id())?->name();
        $this->sms->queue($phone, app(\App\Modules\Service\Services\SmsTemplates::class)->render('review_ask', ['company' => $company, 'name' => (string) $job->customer_name, 'link' => $url], $job->smsLocale()), SmsOutbox::PARTY);
    }
}
