<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\SellersOwed;
use App\Modules\Sales\Models\TradeIn;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * পুরনো পণ্যের বিক্রেতার রাখা টাকা — হয়ে যাওয়া কেনা, টাকার পথ "পাওনা হিসেবে রাখা" ([[SellersOwed]])।
 *
 * ⓘ পরে শোধ হলে কেনার কাগজে কিছু লেখা হয় না, শোধটা মানুষটার খাতায় বসে; তাই এখানে কেনার মোট, আর কতটা এখনো বাকি তা খাতার
 * জেরই বলে ([[\App\Modules\Accounts\Services\PartyAdvances]] দুটোর ছোটটা নেয়)।
 */
final class SalesSellersOwed implements SellersOwed
{
    public function kept(int $companyId, string $asOf, Closure $branches): array
    {
        return DB::table('sal_trade_ins')
            ->where('sal_trade_ins.company_id', $companyId)
            ->whereNull('sal_trade_ins.deleted_at')
            ->where('sal_trade_ins.kind', TradeIn::KIND_BUY_BACK)
            ->where('sal_trade_ins.status', TradeIn::DONE)
            ->where('sal_trade_ins.pay_by', 'credit')
            ->where('sal_trade_ins.trx_date', '<=', $asOf)
            ->tap(function ($q) use ($branches): void {
                $branches($q, 'sal_trade_ins.branch_id');
            })
            ->groupBy('sal_trade_ins.customer_id')
            ->selectRaw('sal_trade_ins.customer_id as customer_id, SUM(sal_trade_ins.price) as kept')
            ->pluck('kept', 'customer_id')
            ->map(fn ($kept) => (string) $kept)
            ->all();
    }
}
