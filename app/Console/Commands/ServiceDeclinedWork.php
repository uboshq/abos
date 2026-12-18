<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\PartyMessages;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Service\Models\JobCard;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * ⭐ সার্ভিসের ফাঁক ১২১ (১৯ ডিসেম্বর ২০২৬) — গ্রাহক "না" বলা কাজের কথা কয়েক দিন পরে একবার মনে করানো (Shopmonkey/Tekmetric declined work)।
 *
 * ⓘ সেটিং `service.declined_remind_days` (ডিফল্ট ০ = বন্ধ)। প্রতি কাজে একবারই (`declined_reminded_at`); ৭ দিনের জানালা।
 * ⛔ বাদ: গ্রাহক পরে আবার এসেছেন (নতুন কাজ বা ইতিমধ্যে এস্টিমেট বানানো); একই ফোনে এক দিনে একটার বেশি নয়। সার্ভিস বন্ধে কিছুই নয়।
 */
final class ServiceDeclinedWork extends Command
{
    protected $signature = 'service:declined-work';

    protected $description = 'Remind customers once about repair work they declined';

    public function handle(SmsOutboxService $sms): int
    {
        $sent = 0;

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$sent, $sms): void {
                $settings = app(SettingsService::class);
                $days = (int) $settings->get('service.declined_remind_days', 0);
                if (! (bool) $settings->get('service.enabled', false) || $days <= 0 || ! $sms->hasPhone()) {
                    return;
                }
                $company = (string) Company::query()->find(CompanyContext::id())?->name();
                $due = Carbon::today()->subDays($days);
                $phonesToday = [];

                JobCard::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
                    ->where('consent_state', 'declined')->whereNull('declined_reminded_at')->whereNull('declined_estimate_id')
                    ->whereDate('consent_at', '<=', $due->toDateString())
                    ->whereDate('consent_at', '>', $due->copy()->subDays(7)->toDateString())
                    ->orderBy('id')
                    ->chunkById(200, function ($jobs) use ($sms, $company, &$sent, &$phonesToday): void {
                        foreach ($jobs as $job) {
                            $phone = PartyMessages::phone($job->customer_phone);
                            $cameBack = $phone !== null && JobCard::query()->withoutGlobalScopes()->where('company_id', $job->company_id)
                                ->where('customer_phone', $job->customer_phone)->where('received_at', '>', $job->consent_at)->exists();
                            // ⭐ সার্ভিসের ফাঁক ২৫৫ — গ্রাহক বার্তা বন্ধ করে থাকলে এই মনে-করানো SMS নয় ([[PartyMessageOptout]])
                            $optedOut = $job->customer_id !== null && \App\Models\PartyMessageOptout::covers('customer', (int) $job->customer_id);
                            if ($phone !== null && ! $cameBack && ! $optedOut && ! isset($phonesToday[$phone])) {
                                $sms->queue($phone, (string) __('service::sms.declined_work', [
                                    'company' => $company, 'device' => $job->deviceName(), 'no' => $job->document_no,
                                ]), SmsOutbox::PARTY);
                                $phonesToday[$phone] = true;
                                $sent++;
                            }
                            $job->forceFill(['declined_reminded_at' => now()])->saveQuietly();
                        }
                    });
            });
        }

        $this->info("reminded: {$sent}");

        return self::SUCCESS;
    }
}
