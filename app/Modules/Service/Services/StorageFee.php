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
        if (! $this->on() || $job->status !== JobCard::READY || $job->stage_since === null) {
            return ['days' => 0, 'amount' => '0.0000'];
        }
        $days = max(0, (int) $job->stage_since->diffInDays($now ?? Carbon::now()) - $this->freeDays());
        $amount = bcmul($this->perDay(), (string) $days, 4);
        $cap = (string) $this->settings->get('service.storage_fee_cap', 0);
        if (is_numeric($cap) && bccomp($cap, '0', 4) > 0 && bccomp($amount, $cap, 4) > 0) {
            $amount = bcadd($cap, '0', 4);
        }

        return ['days' => $days, 'amount' => $amount];
    }

    /** গ্রাহককে আগাম জানানোর লেখা (স্লিপ আর SMS-এ) — বন্ধ থাকলে null */
    public function notice(?string $locale = null): ?string
    {
        if (! $this->on()) {
            return null;
        }

        return (string) __('service::message.storage_notice', ['free' => (string) $this->freeDays(), 'rate' => Money::format($this->perDay())], $locale);
    }
}
