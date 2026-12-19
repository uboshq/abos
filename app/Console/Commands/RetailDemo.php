<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\PicksADemoCompany;
use App\Modules\Accounts\Models\CashTill;
use App\Modules\Pos\Demo\RetailDemoSeeder;
use Illuminate\Console\Command;

/**
 * Sample retail rows in a DEMO company ([[RetailDemoSeeder]]) - for the owner's demo walk (CO, 20 Dec 2026: the screen audit of
 * 19 Dec found about twenty retail pages empty). Guards: [[PicksADemoCompany]]. The counter part (a shift, three bills, a held bill,
 * the close) runs only with --till and an explicit --user, and the shift it opens is always closed again. Safe to run twice.
 */
final class RetailDemo extends Command
{
    use PicksADemoCompany;

    protected $signature = 'retail:demo {company : the demo company code} {--demo : confirm this is a demo company}
        {--user= : user id the work is done as (required with --till)} {--till= : cash till id for the counter part (shift, bills, close)}';

    protected $description = 'Fill a DEMO company\'s retail pages: draft offers for each offer page, EMI plans, member tiers, and with --till a closed shift with three bills, a held bill and feedback';

    public function handle(RetailDemoSeeder $seeder): int
    {
        if ($this->option('till') !== null && $this->option('user') === null) {
            $this->error('Refused: --till needs an explicit --user (the cashier the shift is opened for).');

            return self::FAILURE;
        }

        $result = $this->inDemoCompany(function ($company, $user) use ($seeder): ?array {
            $till = null;
            if ($this->option('till') !== null) {
                $till = CashTill::query()->whereKey((int) $this->option('till'))->first();
                if ($till === null) {
                    $this->error('No cash till '.$this->option('till').' in '.$company->code.'.');

                    return null;
                }
            }

            return $seeder->run($company, $user, $till);
        });
        if ($result === null) {
            return self::FAILURE;
        }

        $this->table(['List', 'Rows added'], array_map(fn (string $list, int $n) => [$list, $n], array_keys($result), $result));
        foreach ($seeder->notes() as $note) {
            $this->warn($note);
        }
        if (array_sum($result) === 0) {
            $this->info('Nothing added: the sample rows are already there.');
        }

        return self::SUCCESS;
    }
}
