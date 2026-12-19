<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PicksADemoCompany;
use App\Core\Services\SettingsService;
use App\Modules\Restaurant\Demo\RestaurantDemoSeeder;
use Illuminate\Console\Command;

/**
 * A sample restaurant in a DEMO company ([[RestaurantDemoSeeder]]) - for the owner's demo (CO, 19 Dec 2026).
 * Guards: [[PicksADemoCompany]]; and the company must already run the Restaurant (the switch is the owner's, never flipped here).
 */
final class RestaurantDemo extends Command
{
    use PicksADemoCompany;

    protected $signature = 'restaurant:demo {company : the demo company code} {--demo : confirm this is a demo company} {--user= : user id the orders are taken as}';

    protected $description = 'Fill a DEMO company with a sample restaurant: tables, menu cards, recipes, orders (two paid), bookings, wastage, machines, channels, guests, cookings and today\'s checks';

    public function handle(RestaurantDemoSeeder $seeder, SettingsService $settings): int
    {
        $result = $this->inDemoCompany(function ($company, $user) use ($seeder, $settings): ?array {
            if (! (bool) $settings->get('restaurant.enabled')) {
                $this->error('Refused: the Restaurant is off for '.$company->code.' - switch it on first (Settings), then run this again.');

                return null;
            }

            return $seeder->run($company, $user);
        });
        if ($result === null) {
            return self::FAILURE;
        }
        if (! $result['done']) {
            $this->info('Nothing done: the sample restaurant is already there.');

            return self::SUCCESS;
        }
        $this->info(sprintf('Sample restaurant ready: %d orders (%d paid), %d table bookings; %d more rows (machines, channels, guests, cookings, today\'s checks and booking).',
            $result['orders'], $result['paid'], $result['bookings'], $result['extras']));

        return self::SUCCESS;
    }
}
