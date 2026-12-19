<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PicksADemoCompany;
use App\Core\Services\SettingsService;
use App\Modules\Service\Demo\ServiceDemoSeeder;
use Illuminate\Console\Command;

/**
 * A sample repair shop in a DEMO company ([[ServiceDemoSeeder]]) - for the owner's demo (CO, 20 Dec 2026).
 * Guards: [[PicksADemoCompany]]; and the company must already run Service Management (the switch is never flipped here).
 */
final class ServiceDemo extends Command
{
    use PicksADemoCompany;

    protected $signature = 'service:demo {company : the demo company code} {--demo : confirm this is a demo company} {--user= : user id the jobs are handled as}';

    protected $description = 'Fill a DEMO company with a sample repair shop: technicians, a price list, loaners, machines, a draft contract, an estimate and 8 job cards in every state';

    public function handle(ServiceDemoSeeder $seeder, SettingsService $settings): int
    {
        $result = $this->inDemoCompany(function ($company, $user) use ($seeder, $settings): ?array {
            if (! (bool) $settings->get('service.enabled')) {
                $this->error('Refused: Service Management is off for '.$company->code.' - switch it on first, then run this again.');

                return null;
            }

            return $seeder->run($company, $user);
        });
        if ($result === null) {
            return self::FAILURE;
        }
        if (! $result['done']) {
            $this->info('Nothing done: the sample repair shop is already there.');

            return self::SUCCESS;
        }
        $this->table(['what', 'rows'], collect($result['made'])->map(fn (int $n, string $k) => [$k, $n])->values()->all());
        if ($result['short'] > 0) {
            $this->warn(sprintf('%d job(s) stopped earlier than planned (a signature this company asks for, or a counter rule) - they show that state.', $result['short']));
        }

        return self::SUCCESS;
    }
}
