<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Core\Support\CompanyContext;
use App\Models\Company;
use App\Modules\Pos\Services\GiftCardService;
use Illuminate\Console\Command;

/**
 * ⭐ মেয়াদ পেরোনো গিফট কার্ডের বাকি টাকা প্রতি রাতে আয়ে (IFRS 15 B44–B47; গভীর অডিট, ২১ ডিসেম্বর ২০২৬) — আগে কেবল কেউ
 *   কার্ডের পাতায় বোতাম চাপলে হত, তাই মাসের পর মাস দায় ফুলে থাকত। ⓘ একই পথ ([[GiftCardService::breakage()]]): প্রতি কার্ডে এক
 *   ভাউচার (ডেবিট ২১৫১ / ক্রেডিট ৪৩০০), কার্ড বন্ধ — বন্ধ কার্ড আর ধরা হয় না, তাই দুবার চললেও একবারই।
 * ⓘ মেয়াদ না দেওয়া কার্ড (সেটিং ০) কখনো ধরা পড়ে না।
 */
final class PosGiftBreakage extends Command
{
    protected $signature = 'pos:gift-breakage';

    protected $description = 'Move what is left on expired gift cards to other income (one voucher per card, the card closes)';

    public function handle(GiftCardService $cards): int
    {
        $count = 0;
        foreach (Company::query()->pluck('id') as $companyId) {
            CompanyContext::forCompany((int) $companyId, function () use ($cards, &$count, $companyId): void {
                try {
                    $count += $cards->breakage()['count'];
                } catch (\Throwable $e) {
                    // ⓘ এক কোম্পানির ভুল (খাতা বসানো নেই …) বাকিদের থামায় না
                    report($e);
                    $this->warn("company {$companyId}: ".$e->getMessage());
                }
            });
        }
        $this->info("closed: {$count}");

        return self::SUCCESS;
    }
}
