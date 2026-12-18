<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\NotificationService;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\JobCard;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * ⭐ সার্ভিসের ফাঁক ২৫৭ — পুরনো খোলা কাজের সকালের খবর: `service.aging.notice_days` দিনের বেশি খোলা কাজ কয়টা (কোম্পানির সব শাখা),
 *   সার্ভিসের রিপোর্ট দেখার অধিকার যাঁদের; লিংক খোলা কাজের বয়সের রিপোর্টে ([[OpsReports::aging()]])।
 *   ⓘ কোম্পানির সুইচ `service.aging.notice` (ডিফল্ট বন্ধ); একই দিনে দুবার নয় (খবরের চাবি); শূন্য হলে খবর নেই।
 */
final class ServiceAgingNotice extends Command
{
    protected $signature = 'service:aging-notice';

    protected $description = 'Tell service report readers how many open jobs are older than the set number of days (company switch, off by default)';

    public function handle(NotificationService $notify): int
    {
        $told = 0;
        foreach (Company::query()->where('is_active', true)->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($companyId, $notify, &$told): void {
                $settings = app(SettingsService::class);
                if (! (bool) $settings->get('service.enabled', false) || ! (bool) $settings->get('service.aging.notice', false)) {
                    return;
                }
                $days = max(1, (int) $settings->get('service.aging.notice_days', 14));
                $old = JobCard::acrossBranches()->whereIn('status', JobCard::OPEN_STATES)->where('received_at', '<', Carbon::today()->subDays($days))->count();
                if ($old === 0) {
                    return;
                }
                $users = User::query()->where('is_active', true)->whereHas('companies', fn ($q) => $q->whereKey($companyId))->get()
                    ->filter(fn (User $u): bool => $u->can('service.report.view'));
                foreach ($users as $user) {
                    try {
                        $notify->send($user, 'service.aging_notice',
                            (string) __('service::notify.aging_title', ['n' => $old]),
                            (string) __('service::notify.aging_body', ['n' => $old, 'd' => $days]),
                            route('service.report.aging'),
                            key: 'service:aging_notice:'.$user->id.':'.Carbon::today()->toDateString());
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
