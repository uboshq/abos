<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Engines\Prepaid\Contracts\PrepaidStore;
use App\Core\Engines\Prepaid\PrepaidEngine;
use App\Core\Support\CompanyContext;
use App\Models\Company;
use Illuminate\Console\Command;

/**
 * ⭐ আগাম-ইঞ্জিনের রাতের ঘড়ি — আগে সদস্যপদের দিনের আয়, তারপর মেয়াদ পেরোনোর breakage ([[PrepaidEngine]])।
 * ⓘ কোনো মডিউল দোকান না দিলে (bindings) কিছুই করে না; প্রতিটা কাজ দিনে একবার (চাবি), তাই দুবার চললেও ক্ষতি নেই।
 */
final class PrepaidNightly extends Command
{
    protected $signature = 'prepaid:nightly';

    protected $description = 'Prepaid engine: release membership revenue for the days gone, then close expired prepaid items (breakage by setting)';

    public function handle(): int
    {
        if (! app()->bound(PrepaidStore::class)) {
            $this->info('no prepaid store bound');

            return self::SUCCESS;
        }

        [$accrued, $closed, $failed] = [0, 0, 0];
        foreach (Company::query()->pluck('id') as $companyId) {
            // ⓘ এক কোম্পানির ভুলে বাকিরা থামে না (abos-64-এর review ৬) — ভুল report()-এ, পরের কোম্পানি চলে
            try {
                CompanyContext::forCompany((int) $companyId, function () use (&$accrued, &$closed): void {
                    $engine = app(PrepaidEngine::class);
                    $accrued += $engine->accrue();
                    $closed += $engine->expire();
                });
            } catch (\Throwable $e) {
                report($e);
                $failed++;
            }
        }
        $this->info("accrued: {$accrued}, closed: {$closed}, failed companies: {$failed}");

        return self::SUCCESS;
    }
}
