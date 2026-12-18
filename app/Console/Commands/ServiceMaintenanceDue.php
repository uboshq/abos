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
 * ⭐ সার্ভিসের ফাঁক ১১৯ (১৯ ডিসেম্বর ২০২৬) — চুক্তি ছাড়া রক্ষণাবেক্ষণের মনে করানো (RepairShopr/ServiceTitan "service due"):
 *   যন্ত্রের ধরন ধরে হাতে দেওয়ার N মাস পরে গ্রাহককে একবার SMS — "পরিষ্কার/চেকআপের সময় হলো"।
 *
 * ⓘ সেটিং `service.maintenance_months.{ধরন}` (ডিফল্ট ০ = বন্ধ)। প্রতি কাজে একবারই (`maintenance_reminded_at`)।
 * ⓘ কেবল ৭ দিনের জানালা — সেটিং চালু করলে বছরের পুরোনো সব কাজে একসাথে SMS যায় না।
 * ⛔ বাদ: চুক্তির কাজ (চুক্তির নিজের সফর আছে); সরবরাহকারীর কাছে ফেরতের (RMA) কাজ — যন্ত্রটা গ্রাহকের নয়; একই ফোনে পরে আবার কাজ এসেছে
 *   (গ্রাহক তো এসেই গেছেন); একই ফোনে এই দিনে একটার বেশি SMS নয়। সার্ভিস বন্ধ কোম্পানিতে কিছুই নয়।
 */
final class ServiceMaintenanceDue extends Command
{
    protected $signature = 'service:maintenance-due';

    protected $description = 'Remind customers once, some months after delivery, that their device is due a checkup';

    public function handle(SmsOutboxService $sms): int
    {
        $sent = 0;

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$sent, $sms): void {
                $settings = app(SettingsService::class);
                if (! (bool) $settings->get('service.enabled', false) || ! $sms->hasPhone()) {
                    return;
                }
                $company = (string) Company::query()->find(CompanyContext::id())?->name();
                $phonesToday = [];

                foreach (JobCard::DEVICE_TYPES as $type) {
                    $months = (int) $settings->get('service.maintenance_months.'.$type, 0);
                    if ($months <= 0) {
                        continue;
                    }
                    $due = Carbon::today()->subMonthsNoOverflow($months);

                    JobCard::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
                        ->where('status', JobCard::DELIVERED)->where('device_type', $type)
                        ->whereNull('maintenance_reminded_at')->whereNull('contract_id')
                        ->where('intake_kind', '!=', JobCard::OWN_RMA)
                        ->whereDate('delivered_at', '<=', $due->toDateString())
                        ->whereDate('delivered_at', '>', $due->copy()->subDays(7)->toDateString())
                        ->orderBy('id')
                        ->chunkById(200, function ($jobs) use ($sms, $company, &$sent, &$phonesToday): void {
                            foreach ($jobs as $job) {
                                $phone = PartyMessages::phone($job->customer_phone);
                                $cameBack = $phone !== null && JobCard::query()->withoutGlobalScopes()->where('company_id', $job->company_id)
                                    ->where('customer_phone', $job->customer_phone)->where('received_at', '>', $job->delivered_at)->exists();
                                // ⭐ সার্ভিসের ফাঁক ২৫৫ — গ্রাহক বার্তা বন্ধ করে থাকলে এই মনে-করানো SMS নয় ([[PartyMessageOptout]])
                                $optedOut = $job->customer_id !== null && \App\Models\PartyMessageOptout::covers('customer', (int) $job->customer_id);
                                if ($phone !== null && ! $cameBack && ! $optedOut && ! isset($phonesToday[$phone])) {
                                    $sms->queue($phone, (string) __('service::sms.maintenance_due', [
                                        'company' => $company, 'device' => $job->deviceName(),
                                    ]), SmsOutbox::PARTY);
                                    $phonesToday[$phone] = true;
                                    $sent++;
                                }
                                $job->forceFill(['maintenance_reminded_at' => now()])->saveQuietly();
                            }
                        });
                }
            });
        }

        $this->info("reminded: {$sent}");

        return self::SUCCESS;
    }
}
