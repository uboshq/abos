<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Beauty\Services\MembershipRenewals;
use App\Modules\Beauty\Support\OtherModules;
use Illuminate\Console\Command;

/**
 * ⭐ সদস্যপদের নবায়নের ঘড়ি — দিনে একবার, প্রতিটা কোম্পানিতে যেখানে বিউটি চালু ([[MembershipRenewals::run()]]):
 *   grace পেরোনো চাওয়া বন্ধ, তারপর (`beauty.renewal.on` চালু থাকলে) মেয়াদ সামনে এমনদের পে-লিংকসহ SMS।
 * ⓘ এক মেয়াদে একবার (ইউনিক চাবি), তাই দুবার চললেও ক্ষতি নেই।
 */
final class BeautyRenewals extends Command
{
    protected $signature = 'beauty:renewals';

    protected $description = 'Beauty: ask members to renew a few days before the end (pay link by SMS, only when the company turned it on); close asks past the grace days';

    public function handle(): int
    {
        $tally = ['asked' => 0, 'lapsed' => 0];
        foreach (Company::query()->where('is_active', true)->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$tally): void {
                if (! OtherModules::on('beauty')) {
                    return;
                }
                // ⭐ স্থগিতের দিন শেষ — আবার চালু (পরিকল্পনা §৭-১০; [[MembershipBenefits::thaw()]])
                app(\App\Modules\Beauty\Services\MembershipBenefits::class)->thaw(\Carbon\CarbonImmutable::today());
                foreach (app(MembershipRenewals::class)->run() as $k => $n) {
                    $tally[$k] += $n;
                }
            });
        }
        $this->info("asked: {$tally['asked']}, lapsed: {$tally['lapsed']}");

        return self::SUCCESS;
    }
}
