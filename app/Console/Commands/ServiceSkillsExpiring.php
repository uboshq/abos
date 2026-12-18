<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\NotificationService;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\Technician;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * ⭐ সার্ভিসের ফাঁক ২৬৮ — দক্ষতার সনদ শেষ হচ্ছে: সোমবার সকালে টেকনিশিয়ান-ব্যবস্থাপকদের খবর — কয়জনের কোনো সনদ ৩০ দিনের মধ্যে শেষ
 *   বা গত ৭ দিনে শেষ হয়েছে; লিংক দক্ষতার ছকে। ⓘ কোম্পানির সুইচ `service.skills.expiry_notice` (ডিফল্ট বন্ধ); একই দিনে দুবার নয়।
 */
final class ServiceSkillsExpiring extends Command
{
    protected $signature = 'service:skills-expiring';

    protected $description = 'Tell technician managers whose skill certificates end soon (company switch, off by default)';

    public function handle(NotificationService $notify): int
    {
        $told = 0;
        foreach (Company::query()->where('is_active', true)->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($companyId, $notify, &$told): void {
                $settings = app(SettingsService::class);
                if (! (bool) $settings->get('service.enabled', false) || ! (bool) $settings->get('service.skills.expiry_notice', false)) {
                    return;
                }
                $from = Carbon::today()->subDays(7);
                $to = Carbon::today()->addDays(30);
                $old = Technician::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('is_active', true)->get()
                    ->filter(fn (Technician $t) => collect($t->skills ?? [])->contains(fn (string $s) => ($u = $t->skillUntil($s)) !== null && $u->between($from, $to)))
                    ->count();
                if ($old === 0) {
                    return;
                }
                $users = User::query()->where('is_active', true)->whereHas('companies', fn ($q) => $q->whereKey($companyId))->get()
                    ->filter(fn (User $u): bool => $u->can('service.technician.manage'));
                foreach ($users as $user) {
                    try {
                        $notify->send($user, 'service.skills_expiring',
                            (string) __('service::notify.skills_title', ['n' => $old]),
                            (string) __('service::notify.skills_body', ['n' => $old]),
                            route('service.report.skills'),
                            key: 'service:skills_expiring:'.$user->id.':'.Carbon::today()->toDateString());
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
