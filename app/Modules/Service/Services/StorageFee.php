<?php

declare(strict_types=1);

namespace App\Modules\Service\Services;

use App\Core\Services\SettingsService;
use App\Core\Support\Money;
use App\Modules\Service\Models\JobCard;
use Illuminate\Support\Carbon;

/**
 * ⭐ সার্ভিসের ফাঁক ৫৫ (মালিকের "হ্যাঁ", ১৯ ডিসেম্বর ২০২৬) — প্রস্তুত যন্ত্র নিতে না এলে রাখার খরচ।
 *
 * ⓘ নিয়ম: প্রস্তুত হওয়ার `service.storage_free_days` দিন (ডিফল্ট ৩০) পর্যন্ত বিনা খরচে; তারপর প্রতি দিনে
 *   `service.storage_fee_per_day` টাকা; `service.storage_fee_cap` > ০ হলে তার বেশি নয়। দিনের দাম ০ = বন্ধ (ডিফল্ট বন্ধ)।
 * ⓘ গ্রাহক আগেই জানেন: জমার স্লিপে, "প্রস্তুত" SMS-এর সাথে, আর নিতে না আসার মনে করানো SMS-এ জমা খরচসহ।
 * ⓘ বিল হলে খরচ সেদিনের হিসাবে বিলে বসে যায় ([[JobBilling::linesFor()]]); পরে আর বাড়ে না।
 */
final class StorageFee
{
    public function __construct(private readonly SettingsService $settings) {}

    public function on(): bool
    {
        return bccomp($this->perDay(), '0', 4) > 0;
    }

    public function perDay(): string
    {
        $v = (string) $this->settings->get('service.storage_fee_per_day', 0);

        return is_numeric($v) && bccomp($v, '0', 4) > 0 ? bcadd($v, '0', 4) : '0.0000';
    }

    public function freeDays(): int
    {
        return max(0, (int) $this->settings->get('service.storage_free_days', 30));
    }

    /** @return array{days: int, amount: string} যত দিনের খরচ আর মোট টাকা (খরচ না থাকলে ০) */
    public function forJob(JobCard $job, ?Carbon $now = null): array
    {
        // ⓘ গ্রাহককে জানানো হয়নি (স্লিপে বা "প্রস্তুত" SMS-এ) = খরচ নয়; দর জানানোর দিনেরটা (abos-64-এর রিভিউ)
        $rate = $job->storage_rate === null ? '0' : (string) $job->storage_rate;
        // ⓘ বিল হয়ে গেলে বিলের দিনেই থেমে যায় — হাতে দেওয়ার পরেও কাজের পাতা আর ট্র্যাক পাতা বিলের অঙ্কই দেখায়
        $billed = $job->sales_invoice_id !== null && $job->billed_at !== null && $job->invoice?->status !== \App\Core\Support\DocumentStatus::CANCELLED;
        if (! $this->on() || $job->stage_since === null || $job->storage_noticed_at === null || bccomp($rate, '0', 4) <= 0
            || ($job->status !== JobCard::READY && ! ($billed && $job->status === JobCard::DELIVERED))) {
            return ['days' => 0, 'amount' => '0.0000'];
        }
        if ($billed) {
            $now = $job->billed_at;
        }
        $from = $job->stage_since->gt($job->storage_noticed_at) ? $job->stage_since : $job->storage_noticed_at;
        // ⓘ বিনা খরচের দিনও জানানোর দিনেরটা (পরে কমালে পুরনো গ্রাহক আগে খরচ গুনতেন না)
        $free = $job->storage_free_days === null ? $this->freeDays() : (int) $job->storage_free_days;
        $days = max(0, (int) $from->diffInDays($now ?? Carbon::now()) - $free);
        $amount = bcmul($rate, (string) $days, 4);
        $cap = (string) $this->settings->get('service.storage_fee_cap', 0);
        if (is_numeric($cap) && bccomp($cap, '0', 4) > 0 && bccomp($amount, $cap, 4) > 0) {
            $amount = bcadd($cap, '0', 4);
        }

        return ['days' => $days, 'amount' => $amount];
    }

    /** ⓘ গ্রাহককে জানানো হলো — প্রথমবারের দিন আর দর থাকে (পরে দর বাড়লেও এই কাজে পুরনো দর) */
    public function noted(JobCard $job): void
    {
        if (! $this->on() || $job->storage_noticed_at !== null) {
            return;
        }
        $job->forceFill(['storage_noticed_at' => Carbon::now(), 'storage_rate' => $this->perDay(), 'storage_free_days' => $this->freeDays()])->save();
    }

    /** গ্রাহককে আগাম জানানোর লেখা (স্লিপ আর SMS-এ) — বন্ধ থাকলে null */
    public function notice(?string $locale = null, ?JobCard $job = null): ?string
    {
        // ⓘ আগে জানানো কাজে সেদিনের দর আর দিন (স্লিপ আবার ছাপলেও একই কথা)
        if ($job !== null && $job->storage_noticed_at !== null && $job->storage_rate !== null) {
            return (string) __('service::message.storage_notice', ['free' => (string) ($job->storage_free_days ?? $this->freeDays()),
                'rate' => Money::format((string) $job->storage_rate)], $locale);
        }
        if (! $this->on()) {
            return null;
        }

        return (string) __('service::message.storage_notice', ['free' => (string) $this->freeDays(), 'rate' => Money::format($this->perDay())], $locale);
    }
}
