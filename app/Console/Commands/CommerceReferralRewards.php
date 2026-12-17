<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Commerce\Services\Referrals;
use Illuminate\Console\Command;

/**
 * ⭐ D5ছ — রেফারালের পুরস্কার: প্রথম অর্ডার পৌঁছে ফেরতের দিন পেরোলে যিনি আনলেন তাঁর নামে স্টোর ক্রেডিট ([[Referrals::settleDue()]]);
 *    কমার্স বন্ধ কোম্পানি বাদ। ⓘ দুবার চললেও একবারই — সারির তালা আর অবস্থা।
 */
final class CommerceReferralRewards extends Command
{
    protected $signature = 'commerce:referral-rewards';

    protected $description = 'Give the referral reward (store credit) once a referred buyer\'s first web order is delivered and past its return days (commerce on only)';

    public function handle(ModuleRegistry $modules, MenuSwitches $switches): int
    {
        $rewarded = 0;
        $voided = 0;
        $module = $modules->get('commerce');

        if ($module === null) {
            return self::SUCCESS;
        }

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($switches, $module, &$rewarded, &$voided): void {
                if (! $switches->moduleIsOn(app(SettingsService::class), $module)) {
                    return;
                }

                [$p, $f] = app(Referrals::class)->settleDue();
                $rewarded += $p;
                $voided += $f;
            });
        }

        $this->info("rewarded: {$rewarded}, void: {$voided}");

        return self::SUCCESS;
    }
}
