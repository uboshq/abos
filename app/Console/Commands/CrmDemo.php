<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PicksADemoCompany;
use App\Modules\Crm\Demo\CrmDemoSeeder;
use App\Modules\Crm\Support\ModulesOn;
use Illuminate\Console\Command;

/**
 * A sample CRM in a DEMO company ([[CrmDemoSeeder]]) - for the owner's demo (CO, 20 Dec 2026).
 * Guards: [[PicksADemoCompany]]; and the company must already run CRM (the switch is never flipped here).
 */
final class CrmDemo extends Command
{
    use PicksADemoCompany;

    protected $signature = 'crm:demo {company : the demo company code} {--demo : confirm this is a demo company} {--user= : user id the work is owned by}';

    protected $description = 'Fill a DEMO company with a sample CRM: leads, deals in every stage, activities, tickets, help articles, a segment, a campaign draft, a social post draft, an event and a web form - nothing is sent';

    public function handle(CrmDemoSeeder $seeder, ModulesOn $modules): int
    {
        $result = $this->inDemoCompany(function ($company, $user) use ($seeder, $modules): ?array {
            if (! $modules->on('crm')) {
                $this->error('Refused: CRM is off for '.$company->code.' - switch it on first, then run this again.');

                return null;
            }

            return $seeder->run($company, $user);
        });
        if ($result === null) {
            return self::FAILURE;
        }
        if (! $result['done']) {
            $this->info('Nothing done: the sample CRM is already there.');

            return self::SUCCESS;
        }
        $this->table(['what', 'rows'], collect($result['made'])->map(fn (int $n, string $k) => [$k, $n])->values()->all());
        if ($result['short'] > 0) {
            $this->warn(sprintf('%d step(s) left out (a rule or a signature this company asks for) - the rest is in.', $result['short']));
        }

        return self::SUCCESS;
    }
}
