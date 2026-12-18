<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\DataScope;
use App\Core\Services\NotificationService;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Services\KpiExtras;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Auth;
use Throwable;

/**
 * ⭐ সার্ভিসের ফাঁক ২২৮ — প্রতি সোমবার সকালে আগের সপ্তাহের KPI-র এক লাইন, সার্ভিসের রিপোর্ট দেখার অধিকার যাঁদের।
 *   ⓘ কোম্পানির সুইচ `service.kpi.weekly_notice` (ডিফল্ট বন্ধ), সার্ভিস চালু থাকলে। ⓘ প্রত্যেকের হিসাব তাঁর নিজের দেখার শাখায় —
 *   তাঁর হয়েই পড়া (Auth::setUser + DataScope forget, [[CopilotMorning]]-এর একই পথ)। একই সপ্তাহে দুবার নয় (খবরের চাবি)।
 */
final class ServiceKpiWeekly extends Command
{
    protected $signature = 'service:kpi-weekly';

    protected $description = 'Send the previous week\'s service KPIs to those who may see service reports (company switch, off by default)';

    public function handle(NotificationService $notify): int
    {
        $told = 0;
        $from = now()->subWeek()->startOfWeek();
        $to = $from->copy()->endOfWeek();
        try {
            foreach (Company::query()->where('is_active', true)->pluck('id') as $companyId) {
                CompanyContext::forCompany((int) $companyId, function () use ($companyId, $notify, $from, $to, &$told): void {
                    $settings = app(SettingsService::class);
                    if (! (bool) $settings->get('service.enabled', false) || ! (bool) $settings->get('service.kpi.weekly_notice', false)) {
                        return;
                    }
                    $users = User::query()->where('is_active', true)->whereHas('companies', fn ($q) => $q->whereKey($companyId))->get()
                        ->filter(fn (User $u): bool => $u->can('service.report.view'));
                    foreach ($users as $user) {
                        try {
                            // ⓘ রিভিউ (abos-64): একাধিক কোম্পানির মানুষের বাছা শাখা অন্য কোম্পানির হলে দেখার শাখা সেটাই ধরত, আর
                            //   এই কোম্পানির হিসাব খালি আসত — শুধু এই পড়ার জন্য (সংরক্ষণ নয়) বাছাটা তুলে তাঁর নাগালের সব শাখা
                            if ($user->current_branch_id !== null
                                && ! \App\Models\Branch::query()->whereKey($user->current_branch_id)->where('company_id', $companyId)->exists()) {
                                $user->setAttribute('current_branch_id', null);
                            }
                            Auth::setUser($user);
                            app(DataScope::class)->forget();
                            $notify->send($user, 'service.kpi_weekly',
                                (string) __('service::kpix.weekly_title', ['from' => $from->format('d/m'), 'to' => $to->format('d/m')]),
                                app(KpiExtras::class)->weeklyLine($from, $to),
                                route('service.report.kpi', ['from' => $from->toDateString(), 'to' => $to->toDateString()]),
                                // ⓘ তাঁর হয়ে পড়া হলো (Auth::setUser) — কর্তা = প্রাপক, তাই evenToSelf, নইলে "নিজের কাজের খবর নিজে নয়" নিয়মে খবর আটকে যেত
                                evenToSelf: true, key: 'service:kpi_weekly:'.$user->id.':'.$from->toDateString());
                            $told++;
                        } catch (Throwable $e) {
                            report($e);
                        }
                    }
                });
            }
        } finally {
            // ⓘ রিভিউ (abos-64): শেষ প্রাপকের পরিচয় আর তাঁর দেখার শাখা প্রসেসে পড়ে থাকে না
            Auth::forgetUser();
            app(DataScope::class)->forget();
        }
        $this->info("told={$told}");

        return self::SUCCESS;
    }
}
