<?php

declare(strict_types=1);

namespace App\Modules\Accounts\Integrity;

use App\Core\Contracts\ChecksItsOwnBooks;
use App\Core\Integrity\IntegrityCheck;
use App\Core\Integrity\IntegrityFinding;
use App\Core\Support\CompanyContext;
use App\Core\Support\Money;
use App\Modules\Accounts\Services\StandardChart;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ মজুদের দাম = মজুদের খাতের জের — পুরো-সফটওয়্যার অডিট, ২১ ডিসেম্বর ২০২৬ (IAS 2: মজুদের দাম খাতায় যা, গুদামেও তা)।
 *
 * ⓘ খরচের স্তরে বাকি থাকা মালের দাম (পরিমাণ × একক খরচ, সব গুদাম, তাকে-না-তোলা মালসহ) আর ১১২০ মজুদ খাত ও তার
 * উপখাতের জের। আগে রাতের যাচাইয়ে এটা ছিল না — খাতা মিলত, পক্ষ মিলত, অথচ মজুদ আর খাতা আলাদা হলে কেউ জানত না।
 * ⛔ ডেমো DEM-এ ধরা পড়ল: ২২ সেপ্টেম্বরের এক বাল্ক বাতিলে মাল তাকে ফিরেছিল কিন্তু খরচের স্তরে নয় — ৳৮৬৯.৭৮ ফারাক।
 * ⓘ ১ টাকা পর্যন্ত গোলমেলে পয়সা ধরা হয় না (প্রতিটা স্তর ৪ ঘরে গোনা; UB-তে ০.০২)।
 */
final class StockValueChecks implements ChecksItsOwnBooks
{
    private const ROUNDING = '1.00';

    public static function checks(): array
    {
        return [self::stockAgreesWithTheLedger()];
    }

    public static function stockAgreesWithTheLedger(): IntegrityCheck
    {
        return new IntegrityCheck(
            key: 'accounts.stock_value_vs_ledger',
            label: __('accounts::integrity.stock_value'),
            question: __('accounts::integrity.stock_value_q'),
            whenBroken: __('accounts::integrity.stock_value_broken'),
            permission: 'accounts.report',
            run: function (): array {
                $company = CompanyContext::id();
                $chart = DB::table('accounts')->where('company_id', $company)->whereNull('deleted_at')->get(['id', 'parent_id', 'code']);
                $ids = $chart->where('code', StandardChart::INVENTORY)->pluck('id')->map(fn ($i) => (int) $i)->all();
                $queue = $ids;

                while ($queue !== []) {
                    $id = array_shift($queue);
                    foreach ($chart->where('parent_id', $id)->pluck('id') as $child) {
                        if (! in_array((int) $child, $ids, true)) {
                            $ids[] = (int) $child;
                            $queue[] = (int) $child;
                        }
                    }
                }

                $ledger = $ids === [] ? '0' : Money::of((string) DB::table('ledger_entries')->where('company_id', $company)
                    ->whereIn('account_id', $ids)->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) AS v')->value('v'));
                $layers = Money::of((string) DB::table('inv_cost_layers')->where('company_id', $company)
                    ->selectRaw('COALESCE(SUM(qty_remaining * unit_cost), 0) AS v')->value('v'));
                $diff = bcsub($ledger, $layers, 4);

                if (bccomp(ltrim($diff, '-'), self::ROUNDING, 4) <= 0) {
                    return [];
                }

                return [new IntegrityFinding(
                    what: StandardChart::INVENTORY.' — '.__('accounts::integrity.stock_value'),
                    detail: __('accounts::integrity.stock_value_detail', [
                        'stock' => Money::format($layers, 2),
                        'ledger' => Money::format($ledger, 2),
                        'diff' => Money::format($diff, 2),
                    ]),
                )];
            },
        );
    }
}
