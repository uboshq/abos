<?php

declare(strict_types=1);

namespace App\Modules\Crm\Demo;

use Database\Seeders\DemoBusiness\DemoRun;
use Database\Seeders\DemoBusiness\Steps\DemoStep;
use App\Modules\Crm\Support\ModulesOn;

/**
 * ⭐ The CRM side of a demo business (CO, 20 Dec 2026) - e.g. `database/demo/ecommerce.php` 'extras': leads in every state, deals
 *   at every stage, contacts, activities, tickets, knowledge articles, canned replies, a segment, campaign and post drafts, an
 *   event and a web form.
 * ⓘ Same path as crm:demo ([[CrmDemoSeeder]]): phones 010, campaigns and posts stay drafts, nothing is sent; a second run adds
 *   nothing (the seeder's MARK).
 */
final class CrmDemoStep implements DemoStep
{
    public function run(DemoRun $run): void
    {
        if (! app(ModulesOn::class)->on('crm')) {
            $run->note('crm skipped: CRM is off for this company');

            return;
        }

        $result = app(CrmDemoSeeder::class)->run($run->company, $run->user);
        foreach ((array) $result['made'] as $what => $n) {
            $run->count('crm '.$what, (int) $n);
        }
        if ((int) $result['short'] > 0) {
            $run->note(sprintf('crm: %d step(s) left out (a rule or a signature this company asks for)', (int) $result['short']));
        }
    }
}
