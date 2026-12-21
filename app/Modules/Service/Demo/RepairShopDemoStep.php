<?php

declare(strict_types=1);

namespace App\Modules\Service\Demo;

use Database\Seeders\DemoBusiness\DemoRun;
use Database\Seeders\DemoBusiness\Steps\DemoStep;
use App\Core\Services\SettingsService;

/**
 * ⭐ The repair side of the service-centre demo business (CO, 20 Dec 2026) - `database/demo/service.php` 'extras'. The common
 *   part (spare parts, suppliers, buying and selling, costs, day close) runs from the file; here the repair shop's own:
 *   technicians, a price list, loaners, machines, an estimate, a draft contract and job cards in every state.
 * ⓘ Same path as service:demo ([[ServiceDemoSeeder]]): every job through the service's own engine, phones 010, no SMS; a second
 *   run adds nothing (the seeder's MARK).
 */
final class RepairShopDemoStep implements DemoStep
{
    public function run(DemoRun $run): void
    {
        // ⓘ the kind "service_centre" switches Service on ([[\App\Core\Contracts\SetsUpABusinessKind]]); a file run without it says so
        if (! (bool) app(SettingsService::class)->get('service.enabled')) {
            $run->note('repair shop skipped: Service Management is off for this company');

            return;
        }

        $result = app(ServiceDemoSeeder::class)->run($run->company, $run->user);
        foreach ((array) $result['made'] as $what => $n) {
            $run->count('repair '.$what, (int) $n);
        }
        if ((int) $result['short'] > 0) {
            $run->note(sprintf('repair: %d job(s) stopped earlier than planned (a signature or a counter rule)', (int) $result['short']));
        }
    }
}
