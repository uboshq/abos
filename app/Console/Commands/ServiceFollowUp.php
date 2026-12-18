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
 * ⭐ সার্ভিসের ফাঁক ৭০ — মেরামত করে হাতে দেওয়ার কিছুদিন পরে গ্রাহককে একবার "একবার দেখিয়ে নিন" SMS
 *   (ServiceM8/mHelpDesk-এর recurring service reminder: ব্যাটারি, পরিষ্কার, ফ্যান — ফেরত আসা গ্রাহক)।
 *
 * ⓘ সেটিং `service.followup_days` (ডিফল্ট ০ = বন্ধ); `service.followup_types` — কোন যন্ত্রের ধরনে (কমায়; খালি = সব)।
 *   ⛔ "বার্তা নয়" বলা খাতার গ্রাহক বাদ (দাগ পড়ে, SMS নয়)। কেবল "সারানো" ফলের কাজ, প্রতি কাজে একবার (`followup_sent_at`)। ⛔ গ্রাহক এর মধ্যে আবার এসে থাকলে (একই ফোনে পরের কাজ) নয়।
 *   ⓘ পুরনো কাজের ঢল নয়: দিন পেরোনোর পরে বড়জোর ৩০ দিনের মধ্যের কাজ।
 */
final class ServiceFollowUp extends Command
{
    protected $signature = 'service:follow-up';

    protected $description = 'Text customers once, some days after a repair, to bring the device for a check-up';

    public function handle(): int
    {
        $sent = 0;
        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$sent): void {
                $settings = app(SettingsService::class);
                $days = (int) $settings->get('service.followup_days', 0);
                if (! (bool) $settings->get('service.enabled', false) || $days <= 0) {
                    return;
                }
                $types = array_values(array_filter(array_map('trim', explode(',', (string) $settings->get('service.followup_types', '')))));
                $due = Carbon::today()->subDays($days);
                $workflow = app(JobWorkflow::class);

                JobCard::query()->withoutGlobalScopes()->where('company_id', CompanyContext::id())
                    ->where('status', JobCard::DELIVERED)->where('outcome', JobCard::REPAIRED)
                    ->whereNull('deleted_at')->whereNull('followup_sent_at')->whereNotNull('delivered_at')
                    ->where('delivered_at', '<', $due->copy()->addDay())
                    ->where('delivered_at', '>=', $due->copy()->subDays(30))
                    ->when($types !== [], fn ($q) => $q->whereIn('device_type', $types))
                    ->orderBy('id')
                    ->chunkById(200, function ($jobs) use ($workflow, $days, &$sent): void {
                        foreach ($jobs as $job) {
                            // ⓘ এর মধ্যে আবার এসেছেন — মনে করানোর দরকার নেই, কেবল দাগ
                            $back = JobCard::query()->withoutGlobalScopes()->where('company_id', $job->company_id)->whereNull('deleted_at')
                                ->where('customer_phone', $job->customer_phone)->where('id', '>', $job->id)->exists();
                            // ⛔ প্রচারের ধাঁচের বার্তা — খাতার গ্রাহক "বার্তা নয়" বললে SMS নয় (ReviewAsk-এর মতো; CO)
                            $optedOut = $job->customer_id !== null && \App\Models\PartyMessageOptout::covers('customer', (int) $job->customer_id);
                            if (! $back && ! $optedOut) {
                                $workflow->text($job, 'service::sms.follow_up', ['days' => (string) $days]);
                                $sent++;
                            }
                            $job->forceFill(['followup_sent_at' => now()])->save();
                        }
                    });
            });
        }

        $this->info("followed up: {$sent}");

        return self::SUCCESS;
    }
}
