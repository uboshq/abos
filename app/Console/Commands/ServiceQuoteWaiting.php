<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Models\Company;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobWorkflow;
use Illuminate\Console\Command;

/**
 * ⭐ সার্ভিসের ফাঁক ১৭ (১৯ ডিসেম্বর ২০২৬) — কোটেশন পাঠানোর `service.quote_remind_hours` ঘণ্টা পরেও সম্মতি না এলে গ্রাহককে একবার SMS,
 *   অবস্থা-পাতার লিংকসহ (সেখানেই সই করে হ্যাঁ/না) — RepairDesk-এর "estimate follow-up"।
 *
 * ⓘ ডিফল্ট ২৪ ঘণ্টা; ০ = বন্ধ। প্রতি কোটেশনে একবারই: নতুন কোটেশন গেলে ধাপের সময় (`stage_since`) বদলায়, তাই আবার যায়।
 *   সার্ভিস বন্ধ কোম্পানিতে কিছুই নয়।
 */
final class ServiceQuoteWaiting extends Command
{
    protected $signature = 'service:quote-waiting';

    protected $description = 'Remind customers once when a repair quote has waited for their answer too long';

    public function handle(): int
    {
        $sent = 0;

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$sent): void {
                $settings = app(SettingsService::class);
                $hours = (int) $settings->get('service.quote_remind_hours', 24);
                if (! (bool) $settings->get('service.enabled', false) || $hours <= 0) {
                    return;
                }

                $workflow = app(JobWorkflow::class);

                JobCard::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
                    ->where('status', JobCard::AWAITING_CONSENT)->whereNull('deleted_at')
                    ->whereNotNull('stage_since')->where('stage_since', '<=', now()->subHours($hours))
                    ->where(fn ($q) => $q->whereNull('consent_reminded_at')->orWhereColumn('consent_reminded_at', '<', 'stage_since'))
                    ->orderBy('id')
                    ->chunkById(200, function ($jobs) use ($workflow, &$sent): void {
                        foreach ($jobs as $job) {
                            $workflow->text($job, 'service::sms.quote_waiting', ['total' => Money::format((string) $job->quote_total)]);
                            $job->forceFill(['consent_reminded_at' => now()])->save();
                            $sent++;
                        }
                    });
            });
        }

        $this->info("reminded: {$sent}");

        return self::SUCCESS;
    }
}
