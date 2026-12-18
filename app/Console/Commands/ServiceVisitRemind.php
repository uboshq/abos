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
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\JobCard;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * ⭐ সার্ভিসের ফাঁক ৩১৭ — ভিজিটের আগের দিন গ্রাহককে SMS (ServiceTitan-এর "appointment reminder"): কালকের ঠিক করা ভিজিট,
 *   পৌঁছানোর ফালিসহ (ফাঁক ২৬৯) বা সময়; ভিজিটের ফোন, না থাকলে কাজের ফোন; প্রতিটা ভিজিটের দিনের জন্য একবার (`reminded_for`,
 *   সরালে নতুন দিনে আবার); গ্রাহক বার্তা বন্ধ রাখলে নয়। ⓘ কোম্পানির সুইচ `service.field.visit_reminder_sms` (ডিফল্ট বন্ধ)।
 */
final class ServiceVisitRemind extends Command
{
    protected $signature = 'service:visit-remind';

    protected $description = 'Text customers the evening before a planned field visit, once per visit date (company switch, off by default)';

    public function handle(SmsOutboxService $sms): int
    {
        $sent = 0;
        $tomorrow = Carbon::tomorrow();
        foreach (Company::query()->where('is_active', true)->get(['id', 'name']) as $company) {
            CompanyContext::forCompany((int) $company->id, function () use ($company, $sms, $tomorrow, &$sent): void {
                $settings = app(SettingsService::class);
                if (! (bool) $settings->get('service.enabled', false) || ! (bool) $settings->get('service.field.visit_reminder_sms', false) || ! $sms->hasPhone()) {
                    return;
                }
                FieldVisit::query()->withoutGlobalScopes()->where('company_id', $company->id)->where('state', FieldVisit::PLANNED)
                    ->whereBetween('scheduled_at', [$tomorrow, $tomorrow->copy()->endOfDay()])
                    ->where(fn ($q) => $q->whereNull('reminded_for')->orWhereDate('reminded_for', '!=', $tomorrow->toDateString()))
                    ->chunkById(200, function ($visits) use ($company, $sms, $tomorrow, &$sent): void {
                        foreach ($visits as $v) {
                            $job = JobCard::query()->withoutGlobalScopes()->find((int) $v->job_card_id);
                            $phone = PartyMessages::phone((string) ($v->contact_phone ?: $job?->customer_phone));
                            if ($phone === null || ($job?->customer_id !== null && PartyMessageOptout::covers('customer', (int) $job->customer_id))) {
                                continue;
                            }
                            $sms->queue($phone, (string) __('service::notify.visit_remind_sms', ['company' => (string) $company->name,
                                'date' => $v->scheduled_at->format('d/m/Y'), 'time' => $v->arrivalWindow() ?? $v->scheduled_at->format('H:i')]), SmsOutbox::PARTY);
                            $v->forceFill(['reminded_for' => $tomorrow->toDateString()])->save();
                            $sent++;
                        }
                    });
            });
        }
        $this->info("sent={$sent}");

        return self::SUCCESS;
    }
}
