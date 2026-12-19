<?php

declare(strict_types=1);

namespace App\Modules\Sales\Services;

use App\Core\Contracts\CustomerSalesFilters;
use App\Core\Support\CompanyContext;
use App\Core\Support\ViewedBranch;
use App\Modules\Sales\Metrics\SalesMetrics;
use App\Modules\Sales\Models\SalesInvoice;
use App\Modules\Sales\Models\SalesReturn;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * গ্রাহকের তালিকার বিক্রি-নির্ভর ছাঁকনি, বিক্রয়ের দিক থেকে — মালিক, ১ অক্টোবর ২০২৬ ([[CustomerSalesFilters]])।
 *
 * ⓘ "পাকা বিল" = [[HasDocumentStatus::scopePosted()]] (নিশ্চিত বা বন্ধ), আর সবই হেডারে বাছা শাখায় — এক শাখা বেছে
 * অন্য শাখার বিক্রি গোনা হয় না ([[ViewedBranch]])।
 */
final class SalesCustomerFilters implements CustomerSalesFilters
{
    public function salesTotal(string $from, string $to): ?Builder
    {
        return $this->bills($from, $to)->selectRaw('COALESCE(SUM(sal_invoices.total), 0)')->toBase();
    }

    public function boughtBetween(Builder $customers, string $from, string $to): Builder
    {
        return $customers->whereExists($this->bills($from, $to)->selectRaw('1')->toBase());
    }

    /**
     * ⓘ "অপরিশোধিত" = মোট > আদায় + রসিদ-ভাউচার + পাকা ফেরত — [[SalesInvoice::scopeWithCollected()]]-এর হুবহু শর্ত,
     * তাই বিলের পাতা যা বাকি বলে, এখানেও তাই। ⓘ মেয়াদ গ্রাহকের নিজের বাকির দিন; খালি (০) হলে ৩০ দিন।
     */
    public function noOverdueBill(Builder $customers): Builder
    {
        $bills = ViewedBranch::narrow(SalesInvoice::query()->posted(), 'sal_invoices.branch_id')->withCollected()->toBase();

        return $customers->whereNotExists(fn ($q) => $q->fromSub($bills, 'b')
            ->selectRaw('1')
            ->whereColumn('b.customer_id', 'customers.id')
            ->whereRaw(SalesInvoice::dueSql('b').' > 0')
            // ⓘ "আজ" অ্যাপের ঘড়ি থেকে, ডেটাবেসের নয় (৬ অক্টোবর ২০২৬)
            ->whereRaw('b.trx_date < DATE_SUB(?, INTERVAL COALESCE(NULLIF(customers.credit_days, 0), 30) DAY)', [\Illuminate\Support\Carbon::today()->toDateString()]));
    }

    /**
     * ⭐ গ্রাহকের ড্যাশবোর্ড — এ সময়কালের পাকা বিল, সংখ্যা ও মোট (৫ অক্টোবর ২০২৬), আর নিট বিক্রি (fe, ২১ অক্টোবর ২০২৬)।
     * ⓘ [[SalesMetrics::invoiceTotal()]]-এর ছাঁকনি (`posted()` + `trx_date`), হেডারে বাছা শাখায়। ⭐ `net` = বিলের
     * [[SalesMetrics::billNetSql()]] − পাকা ফেরতের [[SalesMetrics::returnNetSql()]] (ফেরতের তারিখে, একই শাখায়) — VAT, গাড়িভাড়া আর
     * ফেরত বাদে, বিক্রয়ের পর্দার "নিট বিক্রি"-র একই সংজ্ঞা। ⓘ `total` আগের মতো বিলের মোট — গড় বিলের অঙ্কের জন্য।
     */
    public function billsBetween(string $from, string $to): ?array
    {
        $row = $this->posted($from, $to)
            ->selectRaw('COUNT(*) as n, COALESCE(SUM(sal_invoices.total), 0) as total, '
                .'COALESCE(SUM('.SalesMetrics::billNetSql('sal_invoices').'), 0) as billed')
            ->toBase()
            ->first();
        $back = $this->returned($from, $to)
            ->selectRaw('COALESCE(SUM('.SalesMetrics::returnNetSql('sal_returns').'), 0) as returned')
            ->toBase()
            ->first();

        return [
            'count' => (int) ($row->n ?? 0),
            'total' => bcadd((string) ($row->total ?? '0'), '0', 4),
            'net' => bcsub(bcadd((string) ($row->billed ?? '0'), '0', 4), bcadd((string) ($back->returned ?? '0'), '0', 4), 4),
            /* ⓘ CRM পঞ্চম ফাঁক ৩৫ — সকালের পাতার "ফেরত" (নিট, VAT আর গাড়িভাড়া বাদে) */
            'returned' => bcadd((string) ($back->returned ?? '0'), '0', 4),
        ];
    }

    /**
     * ⭐ সবচেয়ে বেশি কেনা গ্রাহক — নিট বিক্রি ধরে (বিল − ফেরত, VAT ও গাড়িভাড়া বাদে; fe, ২১ অক্টোবর ২০২৬), [[billsBetween()]]-এর
     * একই ছাঁকনি, গ্রাহক ধরে; কেবল যাঁর এ সময়ে বিল আছে; সমান হলে আগের id আগে। ⓘ `total` এখন সেই নিট।
     */
    public function topBuyers(string $from, string $to, int $limit): ?array
    {
        $net = [];

        foreach ($this->posted($from, $to)
            ->selectRaw('sal_invoices.customer_id as customer_id, COALESCE(SUM('.SalesMetrics::billNetSql('sal_invoices').'), 0) as amount')
            ->groupBy('sal_invoices.customer_id')->toBase()->get() as $r) {
            $net[(int) $r->customer_id] = bcadd((string) $r->amount, '0', 4);
        }

        foreach ($this->returned($from, $to)
            ->whereIn('sal_returns.customer_id', array_keys($net) ?: [0])
            ->selectRaw('sal_returns.customer_id as customer_id, COALESCE(SUM('.SalesMetrics::returnNetSql('sal_returns').'), 0) as amount')
            ->groupBy('sal_returns.customer_id')->toBase()->get() as $r) {
            $net[(int) $r->customer_id] = bcsub($net[(int) $r->customer_id] ?? '0.0000', bcadd((string) $r->amount, '0', 4), 4);
        }

        $rows = array_map(fn (int $id, string $amount): array => ['customer_id' => $id, 'total' => $amount], array_keys($net), $net);
        usort($rows, fn (array $a, array $b): int => bccomp($b['total'], $a['total'], 4) ?: $a['customer_id'] <=> $b['customer_id']);

        return array_slice($rows, 0, $limit);
    }

    /**
     * ⭐ মেয়াদ পেরোনো বাকি, গ্রাহক ধরে — আদায়ের সূচির ([[CollectionDueReport]]) "মেয়াদ পেরোনো" ঘরের হুবহু নিয়ম
     * (৫ অক্টোবর ২০২৬): বিলের বাকি = মোট − আদায় − রসিদ − পাকা ফেরত ([[SalesInvoice::scopeWithCollected()]]),
     * মেয়াদ `due_on`, না লেখা থাকলে বিলের দিন, আর আজকের **আগে** (আজ পড়লে এখনো পেরোয়নি)।
     * ⓘ আজকের দিনটা PHP থেকে আসে — ডাটাবেজের ঘড়ি নয়।
     */
    public function overdueByCustomer(string $today, ?array $customerIds = null): ?array
    {
        $bills = ViewedBranch::narrow(SalesInvoice::query()->posted(), 'sal_invoices.branch_id')->withCollected()->toBase();
        $due = SalesInvoice::dueSql('i');

        return DB::query()
            ->fromSub($bills, 'i')
            ->where('i.company_id', CompanyContext::id())
            ->whereRaw("{$due} > 0.0001")
            ->whereRaw('COALESCE(i.due_on, i.trx_date) < ?', [$today])
            ->when($customerIds !== null, fn ($q) => $q->whereIn('i.customer_id', $customerIds ?: [0]))
            ->groupBy('i.customer_id')
            ->orderByRaw("SUM({$due}) desc")
            ->orderBy('i.customer_id')
            ->selectRaw("i.customer_id, COUNT(*) as bills, SUM({$due}) as amount")
            ->get()
            ->map(fn ($r): array => [
                'customer_id' => (int) $r->customer_id,
                'bills' => (int) $r->bills,
                'amount' => bcadd((string) $r->amount, '0', 4),
            ])
            ->all();
    }

    /** পাকা বিল, সময়কালে, হেডারে বাছা শাখায় — গ্রাহকের সাথে জোড়া ছাড়া (ড্যাশবোর্ডের জন্য) */
    /**
     * ⭐ শ্রেণি ধরে কেনা — CRM-এর ক্রস-সেলের ছক ([[CustomerSalesFilters::categoriesBought()]])।
     * ⓘ পাকা বিলের সারির `amount`, পণ্যের শ্রেণি ধরে; শ্রেণিহীন পণ্য বাদ।
     */
    public function categoriesBought(string $from, string $to, array $customerIds = []): ?array
    {
        $rows = $this->posted($from, $to)
            ->where('sal_invoices.company_id', CompanyContext::id())
            ->when($customerIds !== [], fn ($q) => $q->whereIn('sal_invoices.customer_id', $customerIds))
            ->join('sal_invoice_lines as l', 'l.sales_invoice_id', '=', 'sal_invoices.id')
            ->join('inv_products as p', 'p.id', '=', 'l.product_id')
            ->join('mdm_product_categories as c', 'c.id', '=', 'p.category_id')
            ->groupBy('sal_invoices.customer_id', 'c.id', 'c.name_en', 'c.name_bn')
            ->selectRaw('sal_invoices.customer_id as customer_id, c.id as category_id, c.name_en as name_en, c.name_bn as name_bn, COALESCE(SUM(l.amount), 0) as amount')
            ->toBase()->get();

        return $rows->map(fn ($r): array => [
            'customer_id' => (int) $r->customer_id,
            'category_id' => (int) $r->category_id,
            'name_en' => (string) $r->name_en,
            'name_bn' => $r->name_bn === null || $r->name_bn === '' ? null : (string) $r->name_bn,
            'amount' => bcadd((string) $r->amount, '0', 4),
        ])->values()->all();
    }

    public function lastBoughtInCategory(int $categoryId, string $from, string $to): ?array
    {
        /* ⓘ শাখা বাছা নয় — রাতের ঘড়ি সব শাখার গ্রাহক দেখে, প্রতিটা গ্রাহকের সারি নিজের শাখার */
        return SalesInvoice::query()->whereIn('sal_invoices.status', \App\Core\Support\DocumentStatus::POSTED)
            ->where('sal_invoices.company_id', CompanyContext::id())
            ->whereBetween('sal_invoices.trx_date', [$from, $to])
            ->join('sal_invoice_lines as l', 'l.sales_invoice_id', '=', 'sal_invoices.id')
            ->join('inv_products as p', 'p.id', '=', 'l.product_id')
            ->where('p.category_id', $categoryId)
            ->groupBy('sal_invoices.customer_id')
            ->selectRaw('sal_invoices.customer_id as customer_id, MAX(sal_invoices.trx_date) as last_on')
            ->toBase()->get()
            ->map(fn ($r): array => ['customer_id' => (int) $r->customer_id, 'last_on' => substr((string) $r->last_on, 0, 10)])
            ->values()->all();
    }

    public function lastBought(string $from, string $to, array $customerIds = []): ?array
    {
        return $this->posted($from, $to)
            ->where('sal_invoices.company_id', CompanyContext::id())
            ->when($customerIds !== [], fn ($q) => $q->whereIn('sal_invoices.customer_id', $customerIds))
            ->groupBy('sal_invoices.customer_id')
            ->selectRaw('sal_invoices.customer_id as customer_id, MAX(sal_invoices.trx_date) as last_on')
            ->toBase()->get()
            ->map(fn ($r): array => ['customer_id' => (int) $r->customer_id, 'last_on' => substr((string) $r->last_on, 0, 10)])
            ->values()->all();
    }

    public function monthsBought(string $from, string $to): ?array
    {
        /* ⓘ দিন ধরে আনা, মাস PHP-তে — DATE_FORMAT/strftime-এর মতো এক ডাটাবেসের কথা নয় */
        $days = $this->posted($from, $to)
            ->where('sal_invoices.company_id', CompanyContext::id())
            ->groupBy('sal_invoices.customer_id', 'sal_invoices.trx_date')
            ->selectRaw('sal_invoices.customer_id as customer_id, sal_invoices.trx_date as trx_date')
            ->toBase()->get();
        $months = [];
        foreach ($days as $d) {
            $months[(int) $d->customer_id.'|'.substr((string) $d->trx_date, 0, 7)] = true;
        }
        $ids = array_values(array_unique(array_map(fn ($d): int => (int) $d->customer_id, $days->all())));
        $first = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            ViewedBranch::narrow(SalesInvoice::query()->posted(), 'sal_invoices.branch_id')
                ->where('sal_invoices.company_id', CompanyContext::id())
                ->whereIn('sal_invoices.customer_id', $chunk)
                ->groupBy('sal_invoices.customer_id')
                ->selectRaw('sal_invoices.customer_id as customer_id, MIN(sal_invoices.trx_date) as first_on')
                ->toBase()->get()
                ->each(function ($r) use (&$first): void {
                    $first[(int) $r->customer_id] = substr((string) $r->first_on, 0, 10);
                });
        }

        return [
            'months' => array_map(function (string $k): array {
                [$id, $month] = explode('|', $k);

                return ['customer_id' => (int) $id, 'month' => $month];
            }, array_keys($months)),
            'first' => $first,
        ];
    }

    private function posted(string $from, string $to): \Illuminate\Database\Eloquent\Builder
    {
        // ⓘ টেবিলের নামসহ status: সারি আর শ্রেণির join-এ status আরও আছে, খালি 'status' ধোঁয়াটে (CRM cross-sell 500, ডেমো 19 Dec)
        return ViewedBranch::narrow(SalesInvoice::query()->whereIn('sal_invoices.status', \App\Core\Support\DocumentStatus::POSTED), 'sal_invoices.branch_id')
            ->whereBetween('sal_invoices.trx_date', [$from, $to]);
    }

    /** পাকা ফেরত, ফেরতের তারিখে, হেডারে বাছা শাখায় — [[posted()]]-এর জোড়া (নিট বিক্রির জন্য) */
    private function returned(string $from, string $to): \Illuminate\Database\Eloquent\Builder
    {
        return ViewedBranch::narrow(SalesReturn::query()->posted(), 'sal_returns.branch_id')
            ->whereBetween('sal_returns.trx_date', [$from, $to]);
    }

    private function bills(string $from, string $to): \Illuminate\Database\Eloquent\Builder
    {
        return ViewedBranch::narrow(SalesInvoice::query()->posted(), 'sal_invoices.branch_id')
            ->whereColumn('sal_invoices.customer_id', 'customers.id')
            ->whereBetween('sal_invoices.trx_date', [$from, $to]);
    }
}
