<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\PartyMessages;
use App\Core\Services\SettingsService;
use App\Core\Services\SmsOutboxService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\SmsOutbox;
use App\Modules\Service\Models\Contract;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * ⭐ সার্ভিসের ফাঁক ১০৩ (১৯ ডিসেম্বর ২০২৬) — চুক্তি শেষের কয়েক দিন আগে গ্রাহককে একবার SMS (নবায়নের কথা)।
 *
 * ⓘ সেটিং `service.contract_remind_days` (ডিফল্ট ০ = বন্ধ)। প্রতি চুক্তিতে একবারই (`renewal_reminded_at`); নবায়ন হয়ে গেলে
 *   (`renewed_by_id`) আর নয়। সার্ভিস বন্ধ কোম্পানিতে কিছুই নয়।
 */
final class ServiceContractsEnding extends Command
{
    protected $signature = 'service:contracts-ending';

    protected $description = 'Tell customers once, a few days before their service contract ends';

    public function handle(SmsOutboxService $sms): int
    {
        $sent = 0;

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$sent, $sms): void {
                $settings = app(SettingsService::class);
                $days = (int) $settings->get('service.contract_remind_days', 0);
                if (! (bool) $settings->get('service.enabled', false) || $days <= 0 || ! $sms->hasPhone()) {
                    return;
                }
                $company = (string) Company::query()->find(CompanyContext::id())?->name();
                $today = Carbon::today();

                Contract::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())->whereNull('deleted_at')
                    ->where('status', Contract::ACTIVE)->whereNull('renewal_reminded_at')->whereNull('renewed_by_id')
                    ->whereDate('ends_on', '>=', $today->toDateString())
                    ->whereDate('ends_on', '<=', $today->copy()->addDays($days)->toDateString())
                    ->with(['customer' => fn ($q) => $q->withoutGlobalScopes()])->orderBy('id')
                    ->chunkById(200, function ($contracts) use ($sms, $company, &$sent): void {
                        foreach ($contracts as $contract) {
                            $phone = PartyMessages::phone($contract->customer?->phone);
                            // ⭐ সার্ভিসের ফাঁক ২৫৫ — গ্রাহক বার্তা বন্ধ করে থাকলে এই মনে-করানো SMS নয় ([[PartyMessageOptout]])
                            if ($phone !== null && ! ($contract->customer_id !== null && \App\Models\PartyMessageOptout::covers('customer', (int) $contract->customer_id))) {
                                $sms->queue($phone, (string) __('service::sms.contract_ending', [
                                    'company' => $company, 'no' => $contract->document_no, 'date' => $contract->ends_on->format('d/m/Y'),
                                ]), SmsOutbox::PARTY);
                                $sent++;
                            }
                            $contract->forceFill(['renewal_reminded_at' => now()])->save();
                        }
                    });
            });
        }

        $this->info("reminded: {$sent}");

        return self::SUCCESS;
    }
}
