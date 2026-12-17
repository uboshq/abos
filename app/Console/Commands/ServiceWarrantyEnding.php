<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Models\JobCard;
use App\Modules\Service\Services\JobWorkflow;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

/**
 * ⭐ সার্ভিসের ফাঁক ১৬ (১৯ ডিসেম্বর ২০২৬) — মেরামতের ওয়ারেন্টি শেষের কয়েক দিন আগে গ্রাহককে একবার SMS
 *   (RepairDesk-এর "warranty expiry reminder": সমস্যা থাকলে এখনই আনুন, বিনা খরচে)।
 *
 * ⓘ সেটিং `service.warranty_remind_days` (ডিফল্ট ০ = বন্ধ — SMS-এর খরচ দোকান নিজে চালু করে)। প্রতি কাজে একবারই
 *   (`warranty_reminded_at`)। হাতে দেওয়া কাজ আর ওয়ারেন্টি এখনো চলছে — শেষ হয়ে গেলে আর নয়। সার্ভিস বন্ধ কোম্পানিতে কিছুই নয়।
 */
final class ServiceWarrantyEnding extends Command
{
    protected $signature = 'service:warranty-ending';

    protected $description = 'Tell customers once, a few days before their repair warranty ends';

    public function handle(): int
    {
        $sent = 0;

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$sent): void {
                $settings = app(SettingsService::class);
                $days = (int) $settings->get('service.warranty_remind_days', 0);
                if (! (bool) $settings->get('service.enabled', false) || $days <= 0) {
                    return;
                }

                $workflow = app(JobWorkflow::class);
                $today = Carbon::today();

                JobCard::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
                    ->where('status', JobCard::DELIVERED)->whereNull('deleted_at')->whereNull('warranty_reminded_at')
                    ->whereNotNull('repair_warranty_to')
                    ->whereDate('repair_warranty_to', '>=', $today->toDateString())
                    ->whereDate('repair_warranty_to', '<=', $today->copy()->addDays($days)->toDateString())
                    ->orderBy('id')
                    ->chunkById(200, function ($jobs) use ($workflow, &$sent): void {
                        foreach ($jobs as $job) {
                            $workflow->text($job, 'service::sms.warranty_ending', ['date' => $job->repair_warranty_to->format('d/m/Y')]);
                            $job->forceFill(['warranty_reminded_at' => now()])->save();
                            $sent++;
                        }
                    });
            });
        }

        $this->info("reminded: {$sent}");

        return self::SUCCESS;
    }
}
