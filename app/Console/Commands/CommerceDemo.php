<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PicksADemoCompany;
use App\Core\Services\SettingsService;
use App\Modules\Commerce\Demo\CommerceDemoSeeder;
use Illuminate\Console\Command;

/**
 * A sample online shop in a DEMO company ([[CommerceDemoSeeder]]) - for the owner's demo (CO, 19 Dec 2026).
 * Guards: [[PicksADemoCompany]]; and the company must already run Commerce (the switch is never flipped here).
 */
final class CommerceDemo extends Command
{
    use PicksADemoCompany;

    protected $signature = 'commerce:demo {company : the demo company code} {--demo : confirm this is a demo company} {--user= : user id the orders are handled as}';

    protected $description = 'Fill a DEMO company with a sample online shop: 20 listings, 10 orders in every state (one returned), rider parcels and a flash sale';

    public function handle(CommerceDemoSeeder $seeder, SettingsService $settings): int
    {
        $result = $this->inDemoCompany(function ($company, $user) use ($seeder, $settings): ?array {
            if (! (bool) $settings->get('commerce.enabled')) {
                $this->error('Refused: Commerce is off for '.$company->code.' - switch it on first, then run this again.');

                return null;
            }

            return $seeder->run($company, $user);
        });
        if ($result === null) {
            return self::FAILURE;
        }
        if (! $result['done']) {
            $this->info('Nothing done: the sample shop is already there.');

            return self::SUCCESS;
        }
        $this->info(sprintf('Sample shop ready: %d listings, %d orders, flash sale %s.', $result['listings'], $result['orders'], $result['flash']));
        if ($result['held'] > 0) {
            $this->warn(sprintf('%d order(s) wait for a signature this company asks for (challan, bill or return) - they stay "awaiting approval".', $result['held']));
        }

        return self::SUCCESS;
    }
}
