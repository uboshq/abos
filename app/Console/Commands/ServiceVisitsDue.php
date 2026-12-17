<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\PartyMessages;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Service\Models\ContractVisit;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * ⭐ সার্ভিস S6 — চুক্তির রক্ষণাবেক্ষণের তারিখের ৩ দিন আগে গ্রাহককে মনে করানো (একবারই; `reminded_at`)।
 * ⓘ সার্ভিস বন্ধ বা SMS বন্ধ কোম্পানিতে কিছুই করে না।
 */
final class ServiceVisitsDue extends Command
{
    protected $signature = 'service:visits-due';

    protected $description = 'Remind contract customers three days before a maintenance visit is due';

    public function handle(): int
    {
        $sent = 0;

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$sent): void {
                $settings = app(SettingsService::class);
                $sms = app(SmsOutboxService::class);
                if (! (bool) $settings->get('service.enabled', false) || ! (bool) $settings->get('service.sms.visit_reminder', true) || ! $sms->hasPhone()) {
                    return;
                }
                $company = (string) Company::query()->find(CompanyContext::id())?->name();

                ContractVisit::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
                    ->where('state', ContractVisit::DUE)->whereNull('reminded_at')
                    ->whereDate('due_on', '>=', today())->whereDate('due_on', '<=', today()->addDays(3))
                    ->with(['contract' => fn ($q) => $q->withoutGlobalScopes()->with(['customer' => fn ($c) => $c->withoutGlobalScopes()])])
                    ->orderBy('id')->chunkById(200, function ($visits) use ($sms, $company, &$sent): void {
                        foreach ($visits as $visit) {
                            $phone = PartyMessages::phone($visit->contract?->customer?->phone);
                            if ($phone === null || $visit->contract?->status !== 'active') {
                                continue;
                            }
                            $sms->queue($phone, app(\App\Modules\Service\Services\SmsTemplates::class)->render('visit_due', [
                                'company' => $company, 'no' => $visit->contract->document_no, 'date' => $visit->due_on->format('d/m/Y'),
                            ]), SmsOutbox::PARTY);
                            $visit->forceFill(['reminded_at' => Carbon::now()])->save();
                            $sent++;
                        }
                    });
            });
        }

        $this->info("reminded: {$sent}");

        return self::SUCCESS;
    }
}
