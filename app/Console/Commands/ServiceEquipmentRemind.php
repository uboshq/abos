<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\PartyMessages;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\PartyMessageOptout;
use App\Models\SmsOutbox;
use App\Modules\Service\Models\Equipment;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * ⭐ সার্ভিসের ফাঁক ২৭৩ — বসানো যন্ত্রের মালিককে সার্ভিসের দিনের আগে SMS (ServiceTitan-এর "maintenance reminder"):
 *   `service.equipment.customer_remind_days` (৭) দিনের মধ্যে সার্ভিস বাকি এমন চালু যন্ত্র, ফোন থাকলে; প্রতিটা বাকির দিনের জন্য একবার
 *   (`reminded_for`); গ্রাহক বার্তা বন্ধ রাখলে নয়। ⓘ কোম্পানির সুইচ `service.equipment.customer_sms` (ডিফল্ট বন্ধ)।
 */
final class ServiceEquipmentRemind extends Command
{
    protected $signature = 'service:equipment-remind';

    protected $description = 'Text equipment owners before their next maintenance date, once per due date (company switch, off by default)';

    public function handle(SmsOutboxService $sms): int
    {
        $sent = 0;
        foreach (Company::query()->where('is_active', true)->get(['id', 'name']) as $company) {
            CompanyContext::forCompany((int) $company->id, function () use ($company, $sms, &$sent): void {
                $settings = app(SettingsService::class);
                if (! (bool) $settings->get('service.enabled', false) || ! (bool) $settings->get('service.equipment.customer_sms', false) || ! $sms->hasPhone()) {
                    return;
                }
                $days = max(0, (int) $settings->get('service.equipment.customer_remind_days', 7));
                Equipment::query()->where('is_active', true)->whereNotNull('next_service_on')->whereNotNull('customer_phone')
                    ->whereDate('next_service_on', '>=', Carbon::today())->whereDate('next_service_on', '<=', Carbon::today()->addDays($days))
                    ->where(fn ($q) => $q->whereNull('reminded_for')->orWhereColumn('reminded_for', '!=', 'next_service_on'))
                    ->chunkById(200, function ($items) use ($company, $sms, &$sent): void {
                        foreach ($items as $e) {
                            $phone = PartyMessages::phone($e->customer_phone);
                            if ($phone === null || ($e->customer_id !== null && PartyMessageOptout::covers('customer', (int) $e->customer_id))) {
                                continue;
                            }
                            $sms->queue($phone, (string) __('service::notify.equipment_remind_sms', ['company' => (string) $company->name,
                                'equipment' => trim($e->name.' '.$e->brand.' '.$e->model), 'date' => $e->next_service_on->format('d/m/Y')]), SmsOutbox::PARTY);
                            $e->forceFill(['reminded_for' => $e->next_service_on])->save();
                            $sent++;
                        }
                    });
            });
        }
        $this->info("sent={$sent}");

        return self::SUCCESS;
    }
}
