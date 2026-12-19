<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Promotion\Services\PointsLiability;
use App\Modules\Promotion\Services\PointsProgram;
use Illuminate\Console\Command;

/**
 * ⭐ রিওয়ার্ড পয়েন্টের দিনের কাজ — মেয়াদ ফুরানো পয়েন্ট বন্ধ, জন্মদিনের বোনাস, মেয়াদ ফুরোনোর আগাম SMS ([[PointsProgram::nightly()]];
 * CO/মালিক, ২০ ডিসেম্বর ২০২৬), আর শেষে পয়েন্টের দায় খাতায় মেলানো ([[PointsLiability::trueUp()]], সেটিং চালু থাকলে)। ⓘ সকালে চলে, যাতে SMS রাতে না যায়; বোনাস আর SMS কেবল প্রোগ্রাম চালু থাকলে, দিনে একবারই।
 */
final class PromotionPointsNightly extends Command
{
    protected $signature = 'promotion:points-nightly';

    protected $description = 'Points programme: close expired points, give birthday bonuses, SMS customers before their points expire, true up the points liability';

    public function handle(): int
    {
        $sum = ['expired' => 0, 'birthday' => 0, 'warned' => 0, 'trued' => 0];
        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use (&$sum): void {
                foreach (app(PointsProgram::class)->nightly() as $key => $count) {
                    $sum[$key] += $count;
                }
                // ⓘ এক কোম্পানির খাতা না মিললে বাকিগুলো থামে না — ভুলটা লগে, পরের রাতে আবার
                try {
                    $sum['trued'] += app(PointsLiability::class)->trueUp() !== null ? 1 : 0;
                } catch (\Throwable $e) {
                    report($e);
                }
            });
        }
        $this->info("expired: {$sum['expired']} · birthday: {$sum['birthday']} · warned: {$sum['warned']} · trued-up: {$sum['trued']}");

        return self::SUCCESS;
    }
}
