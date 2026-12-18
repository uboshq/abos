<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Commerce\Services\CartReminders;
use Illuminate\Console\Command;

/**
 * ⭐ D5জ — ফেলে যাওয়া কার্টের মনে করানো: ক্রেতার সম্মতিতে, দিনে একবার, অর্ডার হলে থামে ([[CartReminders::runDue()]]);
 *    কমার্স বন্ধ কোম্পানি বাদ। ⓘ দুবার চললেও দিনে একবারই — সারির তালা আর last_reminded_on।
 */
final class CommerceCartReminders extends Command
{
    protected $signature = 'commerce:cart-reminders';

    protected $description = 'Remind web buyers once a day about a cart they left, only with their consent; stops when they order (commerce on only)';

    public function handle(ModuleRegistry $modules, MenuSwitches $switches): int
    {
        $sent = 0;
        $closed = 0;
        $module = $modules->get('commerce');

        if ($module === null) {
            return self::SUCCESS;
        }

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($switches, $module, &$sent, &$closed): void {
                if (! $switches->moduleIsOn(app(SettingsService::class), $module)) {
                    return;
                }

                [$s, $c] = app(CartReminders::class)->runDue();
                $sent += $s;
                $closed += $c;
            });
        }

        $this->info("sent: {$sent}, closed: {$closed}");

        return self::SUCCESS;
    }
}
