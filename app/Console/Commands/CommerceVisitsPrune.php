<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Modules\Commerce\Services\ShopReports;
use Illuminate\Console\Command;

/**
 * ⭐ D6ঙ — ৯০ দিনের পুরোনো দোকান-ভিজিট মোছা ([[ShopReports::prune()]])।
 */
final class CommerceVisitsPrune extends Command
{
    protected $signature = 'commerce:visits-prune';

    protected $description = 'Delete web shop visit marks older than 90 days';

    public function handle(ShopReports $reports): int
    {
        $this->info('deleted: '.$reports->prune());

        return self::SUCCESS;
    }
}
