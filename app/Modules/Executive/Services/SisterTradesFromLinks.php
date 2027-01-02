<?php

declare(strict_types=1);

namespace App\Modules\Executive\Services;

use App\Core\Contracts\SisterTrades;
use App\Core\Support\DocumentStatus;
use App\Modules\Executive\Models\SisterLink;
use App\Modules\Sales\Metrics\SalesMetrics;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ দলের ভিতরের কেনাবেচা — [[SisterLink]]-এর জোড়া থেকে (IFRS 10.B86; ২ জানুয়ারি ২০২৭)।
 *
 * ── গুদামে পড়ে থাকা মালের লাভ ─────────────────────────────────────────────
 * ক্রেতা-কোম্পানির খরচের স্তরে ঐ সরবরাহকারীর যত মাল ঐ দিন বাকি (ঢোকা − ঐ দিন পর্যন্ত বেরোনো) × কেনা দর × বিক্রেতার মার্জিন।
 * মার্জিন = ঐ বোনকে করা সব বিলের (নিট − মালের খরচ) ÷ নিট, ঐ দিন পর্যন্ত। ⓘ লোকসানে বেচলে বাদ নেই: মালের দাম কমে গেছে ধরাই
 * নিরাপদ (IFRS 10.B86(গ))।
 *
 * ⓘ কোম্পানির প্রসঙ্গ বদলায় না — প্রতিটা কোয়েরিতে কোম্পানির আইডি লেখা; কোন কোম্পানি দেখা যায় তা ডাকনেওয়ালা আগে ঠিক করে।
 */
final class SisterTradesFromLinks implements SisterTrades
{
    public function links(array $companyIds): array
    {
        return SisterLink::acrossAllCompanies()
            ->whereIn('company_id', $companyIds ?: [0])->whereIn('sister_company_id', $companyIds ?: [0])
            ->whereColumn('sister_company_id', '<>', 'company_id')->orderBy('id')
            ->get(['company_id', 'party_type', 'party_id', 'sister_company_id'])
            ->map(fn (SisterLink $l): array => [
                'company' => (int) $l->company_id, 'party_type' => (string) $l->party_type, 'party_id' => (int) $l->party_id,
                'sister' => (int) $l->sister_company_id, 'sells' => $l->party_type === SisterLink::CUSTOMER,
            ])->values()->all();
    }

    public function unrealisedProfit(array $companyIds, string $on): string
    {
        $links = $this->links($companyIds);
        $sum = '0';

        foreach ($companyIds as $buyer) {
            foreach ($companyIds as $seller) {
                $ids = fn (int $company, int $sister, bool $sells): array => array_column(array_filter($links,
                    fn (array $l) => $l['company'] === $company && $l['sister'] === $sister && $l['sells'] === $sells), 'party_id');
                $asSupplier = $ids($buyer, $seller, false);
                $asCustomer = $ids($seller, $buyer, true);

                // ⓘ দুই পাশেই জোড়া লাগে: কোন মাল ওদের (সরবরাহকারী), আর ওরা কত লাভে বেচেছে (ক্রেতা)
                if ($buyer === $seller || $asSupplier === [] || $asCustomer === []) {
                    continue;
                }

                $held = $this->held($buyer, $asSupplier, $on);

                if (bccomp($held, '0', 4) > 0) {
                    $sum = bcadd($sum, $this->profitIn($held, $seller, $asCustomer, $on), 4);
                }
            }
        }

        return $sum;
    }

    /** @param  list<int>  $suppliers */
    private function held(int $buyer, array $suppliers, string $on): string
    {
        $used = DB::table('inv_cost_layer_uses')->where('company_id', $buyer)->where('trx_date', '<=', $on)
            ->groupBy('cost_layer_id')->selectRaw('cost_layer_id, SUM(qty) as qty');

        return (string) (DB::table('inv_cost_layers as l')->leftJoinSub($used, 'u', 'u.cost_layer_id', '=', 'l.id')
            ->where('l.company_id', $buyer)->whereIn('l.supplier_id', $suppliers)->where('l.trx_date', '<=', $on)
            ->selectRaw('COALESCE(SUM((l.qty_in - COALESCE(u.qty, 0)) * l.unit_cost), 0) as held')->value('held') ?? '0');
    }

    /** @param  list<int>  $customers */
    private function profitIn(string $held, int $seller, array $customers, string $on): string
    {
        $sold = DB::table('sal_invoices')->where('company_id', $seller)->whereNull('deleted_at')
            ->whereIn('status', DocumentStatus::POSTED)->whereIn('customer_id', $customers)->where('trx_date', '<=', $on)
            ->selectRaw('COALESCE(SUM('.SalesMetrics::billNetSql('sal_invoices').'), 0) as net, COALESCE(SUM(cost_of_goods), 0) as cost')->first();
        $net = (string) ($sold->net ?? '0');
        $profit = bcsub($net, (string) ($sold->cost ?? '0'), 4);

        return bccomp($net, '0', 4) > 0 && bccomp($profit, '0', 4) > 0 ? bcdiv(bcmul($held, $profit, 8), $net, 4) : '0';
    }
}
