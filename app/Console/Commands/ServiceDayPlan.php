<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\NotificationService;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Service\Models\FieldVisit;
use App\Modules\Service\Models\Technician;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * ⭐ সার্ভিসের ফাঁক ২৮২ — সকালের দিন-পরিকল্পনা (Zoho FSM / ServiceTitan-এর "daily dispatch summary"): প্রত্যেক চালু টেকনিশিয়ানকে
 *   আজ তার কয়টা ভিজিট আর প্রথমটা কখন, লিংক দিনের কাগজে। ⓘ কোম্পানির সুইচ `service.field.day_plan_notice` (ডিফল্ট বন্ধ); দিনে একবার।
 */
final class ServiceDayPlan extends Command
{
    protected $signature = 'service:day-plan';

    protected $description = 'Tell each technician this morning how many field visits they have today (company switch, off by default)';

    public function handle(NotificationService $notify): int
    {
        $told = 0;
        $today = Carbon::today();
        foreach (Company::query()->where('is_active', true)->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($companyId, $notify, $today, &$told): void {
                $settings = app(SettingsService::class);
                if (! (bool) $settings->get('service.enabled', false) || ! (bool) $settings->get('service.field.day_plan_notice', false)) {
                    return;
                }
                $visits = FieldVisit::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('state', FieldVisit::PLANNED)
                    ->whereBetween('scheduled_at', [$today, $today->copy()->endOfDay()])->orderBy('scheduled_at')
                    ->get(['id', 'technician_id', 'scheduled_at'])->groupBy('technician_id');
                if ($visits->isEmpty()) {
                    return;
                }
                $techs = Technician::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('is_active', true)
                    ->whereIn('id', $visits->keys()->all())->whereNotNull('user_id')->with('user')->get();
                foreach ($techs as $t) {
                    if ($t->user === null || ! $t->user->is_active) {
                        continue;
                    }
                    $mine = $visits->get($t->id);
                    try {
                        $notify->send($t->user, 'service.day_plan',
                            (string) __('service::notify.day_plan_title', ['n' => $mine->count(), 'time' => $mine->first()->scheduled_at->format('H:i')]),
                            null, route('service.field.day_sheet', ['date' => $today->toDateString()]),
                            key: 'service:day_plan:'.$t->id.':'.$today->toDateString());
                        $told++;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });
        }
        $this->info("told={$told}");

        return self::SUCCESS;
    }
}
