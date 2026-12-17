<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Service\Models\Booking;
use App\Modules\Service\Services\BookingDesk;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * ⭐ সার্ভিসের ফাঁক ৪১ — অনলাইন অনুরোধের আগের দিন গ্রাহককে মনে করানো (দিন, বেলা আর বদল/বাতিলের লিংক); একবারই।
 * ⓘ কেবল খোলা ("নতুন") অনুরোধ — বাতিল, না-করা বা জবে ওঠা নয়। সার্ভিস বা SMS বন্ধ কোম্পানিতে কিছুই করে না।
 */
final class ServiceBookingRemind extends Command
{
    protected $signature = 'service:booking-remind';

    protected $description = 'Remind customers the day before their online repair request date';

    public function handle(): int
    {
        $sent = 0;

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$sent): void {
                $settings = app(SettingsService::class);
                $sms = app(SmsOutboxService::class);
                if (! (bool) $settings->get('service.enabled', false) || ! (bool) $settings->get('service.sms.booking_reminder', true) || ! $sms->hasPhone()) {
                    return;
                }
                $company = (string) Company::query()->find(CompanyContext::id())?->name();
                $desk = app(BookingDesk::class);

                Booking::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
                    ->where('state', Booking::NEW)->whereNull('reminded_at')->whereDate('preferred_on', today()->addDay())
                    ->orderBy('id')->chunkById(200, function ($bookings) use ($sms, $company, $desk, &$sent): void {
                        foreach ($bookings as $b) {
                            $sms->queue($b->phone, app(\App\Modules\Service\Services\SmsTemplates::class)->render('booking_tomorrow', [
                                'company' => $company, 'name' => $b->name,
                                'slot' => $b->preferred_slot ? __('service::field.slot_is.'.$b->preferred_slot) : '',
                                'link' => $b->manage_token ? $desk->manageUrl($b) : '',
                            ], $b->sms_locale), SmsOutbox::PARTY); // ⓘ বুকিংয়ের ভাষায় (abos-64)
                            $b->forceFill(['reminded_at' => Carbon::now()])->save();
                            $sent++;
                        }
                    });
            });
        }

        $this->info("reminded: {$sent}");

        return self::SUCCESS;
    }
}
