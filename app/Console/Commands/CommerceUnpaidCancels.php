<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Module\ModuleRegistry;
use App\Core\Services\MenuSwitches;
use App\Core\Services\SettingsService;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Commerce\Services\UnpaidOrderCancels;
use Illuminate\Console\Command;

/**
 * ⭐ গ্যাপ ৩০ — টাকা না আসা আগাম-টাকার অর্ডার দোকানের ঠিক করা ঘণ্টা পরে নিজে বাতিল ([[UnpaidOrderCancels::runDue()]]);
 *    কমার্স বন্ধ কোম্পানি আর সুইচ বন্ধ দোকান বাদ। ⓘ দুবার চললেও একবারই — অর্ডারের সারিতে তালা আর ধাপ আবার দেখা।
 */
final class CommerceUnpaidCancels extends Command
{
    protected $signature = 'commerce:unpaid-cancels';

    protected $description = 'Cancel paid-ahead web orders whose money never came, after the hours each shop set (off unless a shop turns it on)';

    public function handle(ModuleRegistry $modules, MenuSwitches $switches): int
    {
        $cancelled = 0;
        $skipped = 0;
        $reminded = 0;
        $texted = 0;
        $module = $modules->get('commerce');

        if ($module === null) {
            return self::SUCCESS;
        }

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($switches, $module, &$cancelled, &$skipped, &$reminded, &$texted): void {
                if (! $switches->moduleIsOn(app(SettingsService::class), $module)) {
                    return;
                }

                // ⭐ গ্যাপ ৪৩ — আগে মনে করানো (অর্ধেক সময়ে), তারপর বাতিল
                [$r, $t] = app(UnpaidOrderCancels::class)->remindDue();
                $reminded += $r;
                $texted += $t;
                [$c, $s] = app(UnpaidOrderCancels::class)->runDue();
                $cancelled += $c;
                $skipped += $s;
            });
        }

        $this->info("reminded: {$reminded} (texted {$texted}), cancelled: {$cancelled}, skipped: {$skipped}");

        return self::SUCCESS;
    }
}
