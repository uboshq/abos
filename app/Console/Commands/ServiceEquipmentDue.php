<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Services\NotificationService;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Models\User;
use App\Modules\Service\Models\Equipment;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * ⭐ সার্ভিসের ফাঁক ২৩৭ — গ্রাহকের যন্ত্রের সার্ভিস বাকি ([[Equipment]]): প্রতিদিন সকালে মাঠের ব্যবস্থাপকদের এক খবর — কয়টা যন্ত্রের
 *   সার্ভিস `service.equipment.due_days` দিনের মধ্যে (বা পেরিয়ে গেছে), খাতার "বাকি" ছাঁকনিতে লিংক।
 *   ⓘ কোম্পানির সুইচ `service.equipment.due_notice` (ডিফল্ট বন্ধ), সার্ভিস চালু থাকলে; একই দিনে দুবার নয় (খবরের চাবি)।
 *   ⓘ যন্ত্রের খাতা কোম্পানির (শাখার নয়), তাই কারো হয়ে পড়া লাগে না।
 */
final class ServiceEquipmentDue extends Command
{
    protected $signature = 'service:equipment-due';

    protected $description = 'Tell field managers how many customer-site equipment services are due soon (company switch, off by default)';

    public function handle(NotificationService $notify): int
    {
        $told = 0;
        foreach (Company::query()->where('is_active', true)->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($companyId, $notify, &$told): void {
                $settings = app(SettingsService::class);
                if (! (bool) $settings->get('service.enabled', false) || ! (bool) $settings->get('service.equipment.due_notice', false)) {
                    return;
                }
                $days = max(0, (int) $settings->get('service.equipment.due_days', 14));
                $due = Equipment::query()->where('is_active', true)->whereNotNull('next_service_on')
                    ->whereDate('next_service_on', '<=', Carbon::today()->addDays($days))->count();
                if ($due === 0) {
                    return;
                }
                $overdue = Equipment::query()->where('is_active', true)->whereNotNull('next_service_on')
                    ->whereDate('next_service_on', '<', Carbon::today())->count();
                $users = User::query()->where('is_active', true)->whereHas('companies', fn ($q) => $q->whereKey($companyId))->get()
                    ->filter(fn (User $u): bool => $u->can('service.field.manage'));
                foreach ($users as $user) {
                    try {
                        $notify->send($user, 'service.equipment_due',
                            (string) __('service::notify.equipment_due_title', ['n' => $due]),
                            (string) __('service::notify.equipment_due_body', ['n' => $due, 'late' => $overdue, 'd' => $days]),
                            route('service.equipment.index', ['due' => 1]),
                            key: 'service:equipment_due:'.$user->id.':'.Carbon::today()->toDateString());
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
