<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\NotificationService;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\Tool;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * ⭐ সার্ভিসের ফাঁক ৩২২ — যন্ত্রের ক্যালিব্রেশন বাকি: সোমবার সকালে টেকনিশিয়ান-ব্যবস্থাপকদের খবর — কয়টা চালু যন্ত্রের ক্যালিব্রেশন
 *   পেরিয়ে গেছে বা ৩০ দিনের মধ্যে (ISO 17025 / ব্র্যান্ড সার্ভিস সেন্টারের নিয়ম); লিংক যন্ত্রের তালিকার "ক্যালিব্রেশন বাকি" ছাঁকনিতে (ফাঁক ৩২১)।
 *   ⓘ কোম্পানির সুইচ `service.tool.calibration_notice` (ডিফল্ট বন্ধ); একই দিনে দুবার নয়।
 */
final class ServiceToolCalibration extends Command
{
    protected $signature = 'service:tool-calibration';

    protected $description = 'Tell technician managers which shop tools are due for calibration (company switch, off by default)';

    public function handle(NotificationService $notify): int
    {
        $told = 0;
        foreach (Company::query()->where('is_active', true)->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($companyId, $notify, &$told): void {
                $settings = app(SettingsService::class);
                if (! (bool) $settings->get('service.enabled', false) || ! (bool) $settings->get('service.tool.calibration_notice', false)) {
                    return;
                }
                $tools = Tool::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('is_active', true)
                    ->whereNotNull('calibration_due')->whereDate('calibration_due', '<=', Carbon::today()->addDays(30))->get(['id', 'calibration_due']);
                if ($tools->isEmpty()) {
                    return;
                }
                $late = $tools->filter(fn (Tool $t): bool => $t->calibration_due->lt(Carbon::today()))->count();
                $users = User::query()->where('is_active', true)->whereHas('companies', fn ($q) => $q->whereKey($companyId))->get()
                    ->filter(fn (User $u): bool => $u->can('service.technician.manage'));
                foreach ($users as $user) {
                    try {
                        $notify->send($user, 'service.tool_calibration',
                            (string) __('service::notify.tool_calibration_title', ['n' => $tools->count()]),
                            (string) __('service::notify.tool_calibration_body', ['n' => $tools->count(), 'late' => $late]),
                            route('service.tool.index', ['calibration' => 1]),
                            key: 'service:tool_calibration:'.$user->id.':'.Carbon::today()->toDateString());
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
