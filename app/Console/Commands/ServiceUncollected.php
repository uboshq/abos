<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobWorkflow;
use Illuminate\Console\Command;

/**
 * ⭐ সার্ভিস S5 — প্রস্তুত যন্ত্র নিতে না এলে মনে করানো (পরিকল্পনার অংশ ৯; ডিফল্ট ৩০/৬০/৯০ দিন)।
 *
 * ⓘ প্রতিটা ধাপে একবারই: `reminded_days` মনে রাখে শেষ কোন দিনের SMS গেছে, তাই রোজ চললেও দ্বিতীয়বার যায় না।
 * ⓘ সার্ভিস বন্ধ কোম্পানিতে কিছুই করে না। ⛔ পড়ে থাকা যন্ত্রের সিদ্ধান্ত মানুষের — এখানে কেবল খবর।
 */
final class ServiceUncollected extends Command
{
    protected $signature = 'service:uncollected';

    protected $description = 'Remind customers whose repaired device is still waiting (30/60/90 days by default)';

    public function handle(): int
    {
        $sent = 0;

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$sent): void {
                $settings = app(SettingsService::class);
                if (! (bool) $settings->get('service.enabled', false)) {
                    return;
                }

                $days = collect(explode(',', (string) $settings->get('service.remind_days', '30,60,90')))
                    ->map(fn ($d) => (int) trim($d))->filter(fn ($d) => $d > 0)->unique()->sort()->values();
                if ($days->isEmpty()) {
                    return;
                }

                $workflow = app(JobWorkflow::class);

                JobCard::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
                    ->where('status', JobCard::READY)->whereNull('deleted_at')->whereNull('abandoned_at')
                    ->whereNotNull('stage_since')->where('stage_since', '<=', now()->subDays((int) $days->first()))
                    ->orderBy('id')
                    ->chunkById(200, function ($jobs) use ($days, $workflow, &$sent): void {
                        foreach ($jobs as $job) {
                            $waited = (int) $job->stage_since->diffInDays(now());
                            $due = $days->filter(fn ($d) => $d <= $waited)->last();
                            if ($due === null || $due <= (int) $job->reminded_days) {
                                continue;
                            }
                            // ⭐ ফাঁক ৫৫ — রাখার খরচ জমতে থাকলে সেটাও জানানো
                            $fee = app(\App\Modules\Service\Services\StorageFee::class)->forJob($job);
                            bccomp($fee['amount'], '0', 4) > 0
                                ? $workflow->text($job, 'service::sms.uncollected_fee', ['days' => (string) $waited, 'amount' => \App\Core\Support\Money::format($fee['amount'])])
                                : $workflow->text($job, 'service::sms.uncollected', ['days' => (string) $waited]);
                            $job->forceFill(['reminded_days' => $due])->save();
                            $sent++;
                        }
                    });
            });
        }

        $this->info("reminded: {$sent}");

        return self::SUCCESS;
    }
}
