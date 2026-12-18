<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Crm\Models\Campaign;
use App\Modules\Crm\Services\Campaigns;
use App\Modules\Crm\Services\FollowUps;
use App\Modules\Crm\Services\Forecasts;
use App\Modules\Crm\Services\LeadChance;
use App\Modules\Crm\Services\ServiceContracts;
use App\Modules\Crm\Services\SlaWatch;
use App\Modules\Crm\Services\SocialPosts;
use App\Modules\Crm\Services\Surveys;
use App\Modules\Crm\Services\TicketRouting;
use App\Modules\Crm\Services\TierPlacement;
use App\Modules\Crm\Support\ModulesOn;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * ⭐ CRM-এর ঘড়ি — সময়ে চলা কাজ, প্রতিটা চালু কোম্পানিতে যেখানে CRM চালু (১৭ ডিসেম্বর ২০২৬)।
 *
 *   ঘন ঘন (৫ মিনিটে):  সময় হওয়া অনুমোদিত প্রচারণা পাঠানো ([[Campaigns::send()]]), অভিযোগের সময়-সীমা দেখা ([[SlaWatch]])
 *   দিনে একবার (--daily): পূর্বাভাসের রোজকার ছবি, ফলো-আপের দিনের কাজ, গ্রাহকের স্তর, সেবা-চুক্তির নবায়নের খবর, NPS, জরিপের মেয়াদ
 *
 * ⓘ আগে এগুলোর কোনোটাই কেউ ডাকত না — সেবা ছিল, ঘড়ি ছিল না; অনুমোদিত প্রচারণা "সময় হলে" কখনো যেত না।
 * ⛔ এক কোম্পানির ব্যর্থতা অন্যদের থামায় না — খাতায় লেখা হয় (report), বাকিরা চলে।
 */
final class CrmClock extends Command
{
    protected $signature = 'abos:crm-clock {--daily : দিনে একবারের কাজগুলো}';

    protected $description = 'CRM time-driven work: due campaigns and SLA watch; with --daily the forecast snapshot, follow-ups, tiers and contract renewals';

    public function handle(): int
    {
        $now = CarbonImmutable::now();
        $done = 0;

        foreach (Company::query()->where('is_active', true)->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($companyId, $now, &$done): void {
                if (! app(ModulesOn::class)->on('crm')) {
                    return;
                }

                foreach ($this->work((int) $companyId, $now) as $name => $job) {
                    try {
                        $done += (int) $job();
                    } catch (Throwable $e) {
                        report($e);
                        $this->warn("company {$companyId} · {$name}: ".$e->getMessage());
                    }
                }
            });
        }

        $this->info("crm clock: {$done}");

        return self::SUCCESS;
    }

    /** @return array<string, callable(): int> */
    private function work(int $companyId, CarbonImmutable $now): array
    {
        if ($this->option('daily')) {
            return [
                'forecast snapshot' => fn () => app(Forecasts::class)->snapshot($companyId, $now),
                'follow-ups' => fn () => app(FollowUps::class)->runDue($now->startOfDay()),
                'tiers' => fn () => app(TierPlacement::class)->placeAll($now->startOfDay()),
                'contract renewals' => fn () => (int) app(ServiceContracts::class)->dayWork($companyId, $now->startOfDay())['told'],
                'nps' => fn () => app(Surveys::class)->askNps($companyId, $now),
                'survey expiry' => fn () => app(Surveys::class)->expire($companyId, $now),
                /* ⓘ জেতা/হারা থেকে শেখা, তারপর খোলা লিডের সম্ভাবনা ([[LeadChance]]) */
                'lead chance' => fn () => app(LeadChance::class)->run($companyId, $now),
                /* ⛔ সময় পেরোনো কলের রেকর্ড সত্যিই মোছা ([[CallRecordings::expire()]]) */
                'call recordings' => fn () => app(\App\Modules\Crm\Services\CallRecordings::class)->expire($companyId, $now),
                /* ⭐ পড়ে থাকা বা পরের কাজহীন ডিলের খবর বিক্রয়কর্মীকে ([[DealAlerts]]) */
                'stale deals' => fn () => app(\App\Modules\Crm\Services\DealAlerts::class)->alert($companyId, $now),
                /* ⭐ গ্রাহকের স্বাস্থ্যের রাতের ছবি ([[CustomerHealth::run()]]) */
                'customer health' => fn () => app(\App\Modules\Crm\Services\CustomerHealth::class)->run($companyId, $now),
                /* ⭐ পঞ্চম ফাঁক ৩২ — আবার কেনার সময় হলে কর্মীর ফোনের কাজ, গ্রাহককে নিজে থেকে কিছু নয় ([[Repurchase::run()]]) */
                'repurchase' => fn () => app(\App\Modules\Crm\Services\Repurchase::class)->run($companyId, $now),
                /* ⭐ পঞ্চম ফাঁক ৩৯ — হারানো ডিলে আবার চেষ্টার কাজ বিক্রয়কর্মীকে ([[WinBack::run()]]) */
                'win back' => fn () => app(\App\Modules\Crm\Services\WinBack::class)->run($companyId, $now),
                /* ⭐ ১৮০ দিনের পুরনো পাতা-দেখা মোছা ([[SiteTracker::expire()]]) */
                'site visits' => fn () => app(\App\Modules\Crm\Services\SiteTracker::class)->expire($companyId, $now),
            ];
        }

        return [
            'campaigns' => fn () => $this->dueCampaigns($now),
            /* ⭐ চতুর্থ ফাঁক ২৩ — রাখা রিপোর্ট নিজে থেকে, সময় হলে */
            'report subscriptions' => fn () => app(\App\Modules\Crm\Services\ReportSubscriptions::class)->sendDue($companyId, $now),
            /* ⭐ চতুর্থ ফাঁক ২৭ — অপেক্ষায় থাকা নিয়ম: সময় হলে শর্ত আবার দেখে কাজ ([[Workflows::wake()]]) */
            'workflow waits' => fn () => app(\App\Modules\Crm\Services\Workflows::class)->wake($companyId, $now),
            'sla' => fn () => app(SlaWatch::class)->watch($companyId, $now),
            /* ⓘ অপেক্ষার টিকিট কারো হাতে — দক্ষদের অপেক্ষার মিনিট পেরোলেও এখানেই অন্যের কাছে যায় ([[TicketRouting]]) */
            'ticket routing' => fn () => app(TicketRouting::class)->route($companyId, $now),
            /* ⓘ CSAT সমাধানের কয়েক ঘণ্টা পরে — তাই পাঁচ মিনিটের ঘড়িতে; তৈরি লিংক সাথে সাথে SMS-এ */
            'csat' => fn () => app(Surveys::class)->askCsat($companyId, $now),
            'survey links' => fn () => app(Surveys::class)->send($companyId, $now),
            /* ⓘ ফেসবুক পেজ — জোড়া আর যাচাই না থাকলে কিছুই যায় না ([[SocialPosts::publishDue()]]) */
            'social posts' => fn () => app(SocialPosts::class)->publishDue($companyId, $now),
            /* ⓘ নিজের Google/Outlook ক্যালেন্ডারে দুই দিকে — কেবল যিনি নিজে জুড়েছেন ([[CalendarSync]]) */
            'calendar sync' => fn () => app(\App\Modules\Crm\Services\CalendarSync::class)->syncCompany($companyId, $now),
        ];
    }

    /** অনুমোদিত, সময় এসেছে (বা সময় বলা নেই) — আর মাঝপথে থামাগুলো আবার */
    private function dueCampaigns(CarbonImmutable $now): int
    {
        $n = 0;
        $due = Campaign::query()->withoutGlobalScope('user-branch')->whereIn('status', ['approved', 'sending'])
            ->where(fn ($q) => $q->whereNull('send_at')->orWhere('send_at', '<=', $now))
            ->orderBy('id')->get();

        foreach ($due as $campaign) {
            $n += app(Campaigns::class)->send($campaign, $now);
        }

        return $n;
    }
}
