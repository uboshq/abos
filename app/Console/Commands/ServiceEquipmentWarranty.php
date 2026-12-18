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
 * ⭐ সার্ভিসের ফাঁক ২৯৮ — বসানো যন্ত্রের ওয়ারেন্টি শেষের আগে মালিককে SMS (Salesforce FSM-এর "warranty expiry → service contract offer"):
 *   ৩০ দিনের মধ্যে ওয়ারেন্টি শেষ, কোনো চালু চুক্তিতে নেই এমন চালু যন্ত্র, ফোন থাকলে; প্রতিটা শেষের দিনের জন্য একবার
 *   (`warranty_told_for`); গ্রাহক বার্তা বন্ধ রাখলে নয়। ⓘ কোম্পানির সুইচ `service.equipment.warranty_sms` (ডিফল্ট বন্ধ)।
 */
final class ServiceEquipmentWarranty extends Command
{
    protected $signature = 'service:equipment-warranty';

    protected $description = 'Text equipment owners once before the machine warranty ends, offering a service contract (company switch, off by default)';

    public function handle(SmsOutboxService $sms): int
    {
        $sent = 0;
        foreach (Company::query()->where('is_active', true)->get(['id', 'name']) as $company) {
            CompanyContext::forCompany((int) $company->id, function () use ($company, $sms, &$sent): void {
                $settings = app(SettingsService::class);
                if (! (bool) $settings->get('service.enabled', false) || ! (bool) $settings->get('service.equipment.warranty_sms', false) || ! $sms->hasPhone()) {
                    return;
                }
                Equipment::query()->with('contract')->where('is_active', true)->whereNotNull('warranty_until')->whereNotNull('customer_phone')
                    ->whereDate('warranty_until', '>=', Carbon::today())->whereDate('warranty_until', '<=', Carbon::today()->addDays(30))
                    ->where(fn ($q) => $q->whereNull('warranty_told_for')->orWhereColumn('warranty_told_for', '!=', 'warranty_until'))
                    ->chunkById(200, function ($items) use ($company, $sms, &$sent): void {
                        foreach ($items as $e) {
                            $phone = PartyMessages::phone($e->customer_phone);
                            if ($e->underContract() || $phone === null || ($e->customer_id !== null && PartyMessageOptout::covers('customer', (int) $e->customer_id))) {
                                continue;
                            }
                            $sms->queue($phone, (string) __('service::notify.equipment_warranty_sms', ['company' => (string) $company->name,
                                'equipment' => trim($e->name.' '.$e->brand.' '.$e->model), 'date' => $e->warranty_until->format('d/m/Y')]), SmsOutbox::PARTY);
                            $e->forceFill(['warranty_told_for' => $e->warranty_until])->save();
                            $sent++;
                        }
                    });
            });
        }
        $this->info("sent={$sent}");

        return self::SUCCESS;
    }
}
