<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Promotion\Services\MemberTiers;
use Illuminate\Console\Command;

/**
 * ⭐ সদস্যপদের স্তর রোজ রাতে আবার মাপা — গত ১২ মাসের কেনাকাটা ধরে নিজে ওঠানামা ([[MemberTiers::recalculate()]]);
 *   হাতে বসানো স্তর ছোঁয় না।
 */
final class MemberTiersRecalc extends Command
{
    protected $signature = 'promotion:member-tiers';

    protected $description = 'Move every customer to the membership tier their last 12 months of buying reaches (manual tiers stay)';

    public function handle(): int
    {
        $moved = 0;

        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$moved): void {
                $moved += app(MemberTiers::class)->recalculate();
            });
        }

        $this->info("moved: {$moved}");

        return self::SUCCESS;
    }
}
