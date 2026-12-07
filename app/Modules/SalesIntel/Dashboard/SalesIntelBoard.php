<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Dashboard;

use App\Modules\SalesIntel\Models\Entry;
use App\Modules\SalesIntel\Models\EntryLine;
use App\Modules\SalesIntel\Models\TeamMember;
use Illuminate\Support\Carbon;

/**
 * সেলস ইন্টেলিজেন্সের জাতীয় ড্যাশবোর্ডের সংখ্যা — নমুনা v2-এর পর্দা ১ (মালিক "ok", ১ ডিসেম্বর ২০২৬)।
 *
 * ⛔ কেবল অনুমোদিত এন্ট্রি গোনা হয় (পরিকল্পনা §১); অপেক্ষায় থাকাগুলো সমস্যা কেন্দ্রে, আলাদা।
 * ⛔ প্রাইমারি, সেকেন্ডারি, ডেলিভারি, ফেরত আর আদায় কখনো একসাথে যোগ হয় না।
 * ⓘ পণ্য ধরে বিভাজনে মোট টাকার এন্ট্রি "পণ্য ছাড়া" ভাগে — তাই ভাগগুলোর যোগফল মোট সেকেন্ডারির সমান।
 */
final class SalesIntelBoard
{
    /** @return array<string, string> ধরন → এই মাসের অনুমোদিত নিট */
    public function monthTotals(Carbon $today): array
    {
        $rows = Entry::query()->where('status', 'approved')
            ->whereBetween('entry_date', [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()])
            // ⛔ আদায় গোনা হয় কেবল ব্যাংকে মিললে (পরিকল্পনা §৪.৪) — অনুমোদিত হলেও না মিললে "দাবি"
            ->where(fn ($q) => $q->where('kind', '!=', 'collection')->orWhere('match_status', 'matched'))
            ->selectRaw('kind, COALESCE(SUM(net_amount), 0) as total')->groupBy('kind')->pluck('total', 'kind');

        $out = [];
        foreach (Entry::KINDS as $kind) {
            $out[$kind] = bcadd((string) ($rows[$kind] ?? '0'), '0', 4);
        }

        return $out;
    }

    /**
     * বারো মাসের প্রবণতা — সেকেন্ডারি আর প্রাইমারি, অনুমোদিত নিট।
     *
     * @return array{labels: list<string>, secondary: list<string>, primary: list<string>}
     */
    public function trend(Carbon $today): array
    {
        $start = $today->copy()->startOfMonth()->subMonths(11);
        $rows = Entry::query()->where('status', 'approved')->whereIn('kind', ['secondary', 'primary'])
            ->where('entry_date', '>=', $start->toDateString())->where('entry_date', '<=', $today->toDateString())
            ->selectRaw("kind, DATE_FORMAT(entry_date, '%Y-%m') as ym, COALESCE(SUM(net_amount), 0) as total")
            ->groupByRaw("kind, DATE_FORMAT(entry_date, '%Y-%m')")->toBase()->get();

        $out = ['labels' => [], 'secondary' => [], 'primary' => []];
        for ($m = $start->copy(); $m->lessThanOrEqualTo($today); $m->addMonth()) {
            $ym = $m->format('Y-m');
            // ⓘ বারো মাসের নাম পাশাপাশি — বছর কেবল প্রথম মাসে আর জানুয়ারিতে, নইলে লেখা গায়ে গায়ে লাগে (গেট, ২ ডিসেম্বর ২০২৬)
            $out['labels'][] = $m->month === 1 || $m->equalTo($start) ? $m->translatedFormat('M y') : $m->translatedFormat('M');
            foreach (['secondary', 'primary'] as $kind) {
                $out[$kind][] = (string) ($rows->first(fn ($r) => $r->ym === $ym && $r->kind === $kind)?->total ?? '0');
            }
        }

        return $out;
    }

    /**
     * এ মাসের সেকেন্ডারি পণ্য ধরে — সবচেয়ে বড় পাঁচটা, বাকি "অন্যান্য", আর মোট টাকার এন্ট্রি "পণ্য ছাড়া"।
     *
     * @return list<array{0: string, 1: string}>
     */
    public function productMix(Carbon $today): array
    {
        $range = [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()];
        $approved = fn () => Entry::query()->where('status', 'approved')->where('kind', 'secondary')->whereBetween('entry_date', $range);

        $byProduct = EntryLine::query()
            ->whereIn('entry_id', $approved()->where('mode', 'product')->select('id'))
            ->join('inv_products', 'inv_products.id', '=', 'si_entry_lines.product_id')
            ->selectRaw('COALESCE(inv_products.name_bn, inv_products.name_en) as name, COALESCE(SUM(si_entry_lines.amount), 0) as total')
            ->groupBy('si_entry_lines.product_id', 'inv_products.name_bn', 'inv_products.name_en')
            ->orderByDesc('total')->toBase()->get();

        // ⓘ ছাড় পণ্যের সারিতে নয়, মাথায় — তাই পণ্যের ভাগ ছাড়ের আগের (ডোনাটের নিচে লেখা); সেকেন্ডারিতে ছাড় সাধারণত থাকে না
        $valueOnly = (string) $approved()->where('mode', 'value')->sum('net_amount');

        $parts = [];
        $rest = '0';
        foreach ($byProduct as $i => $row) {
            if ($i < 5) {
                $parts[] = [(string) $row->name, (string) $row->total];
            } else {
                $rest = bcadd($rest, (string) $row->total, 4);
            }
        }
        if (bccomp($rest, '0', 4) > 0) {
            $parts[] = [(string) __('sales_intel::dashboard.others'), $rest];
        }
        if (bccomp($valueOnly, '0', 4) > 0) {
            $parts[] = [(string) __('sales_intel::dashboard.without_product'), $valueOnly];
        }
        return $parts;
    }

    /**
     * এ মাসের সেকেন্ডারি ডিস্ট্রিবিউটর ধরে — বড় থেকে ছোট, প্রথম আটটা।
     *
     * @return list<array{0: string, 1: string}>
     */
    public function topDistributors(Carbon $today): array
    {
        return Entry::query()->where('status', 'approved')->where('kind', 'secondary')
            ->whereBetween('entry_date', [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()])
            ->join('si_distributors', 'si_distributors.id', '=', 'si_entries.distributor_id')
            ->selectRaw('si_distributors.name as name, COALESCE(SUM(si_entries.net_amount), 0) as total')
            ->groupBy('si_entries.distributor_id', 'si_distributors.name')->orderByDesc('total')->limit(8)
            ->toBase()->get()->map(fn ($r) => [(string) $r->name, (string) $r->total])->all();
    }

    /**
     * ⭐ এ মাসের দিন ধরে সেকেন্ডারি — অনুমোদিত নিট; যোগ = [[monthTotals()]]-এর সেকেন্ডারি (নিজের রূপের বোর্ড, ৭ ডিসেম্বর ২০২৬)।
     *
     * @return array{v: list<string>, l: list<string>}
     */
    public function daily(Carbon $today): array
    {
        $rows = Entry::query()->where('status', 'approved')->where('kind', 'secondary')
            ->whereBetween('entry_date', [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()])
            ->selectRaw('DATE(entry_date) as d, COALESCE(SUM(net_amount), 0) as total')->groupByRaw('DATE(entry_date)')
            ->toBase()->pluck('total', 'd');
        $out = ['v' => [], 'l' => []];
        for ($d = $today->copy()->startOfMonth(); $d->lessThanOrEqualTo($today); $d->addDay()) {
            $out['v'][] = bcadd((string) ($rows[$d->toDateString()] ?? '0'), '0', 4);
            $out['l'][] = $d->day === 1 || $d->day % 5 === 0 ? (string) $d->day : '';
        }

        return $out;
    }

    /**
     * ⭐ ডিস্ট্রিবিউটর ধরে এ মাসের প্রাইমারি বনাম সেকেন্ডারি — সেকেন্ডারিতে বড় ছয়টা (নিজের রূপের বোর্ড, ৭ ডিসেম্বর ২০২৬)।
     *
     * @return list<array{0: string, 1: string, 2: string}>
     */
    public function distributorPairs(Carbon $today): array
    {
        $rows = Entry::query()->where('status', 'approved')->whereIn('kind', ['primary', 'secondary'])
            ->whereBetween('entry_date', [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()])
            ->join('si_distributors', 'si_distributors.id', '=', 'si_entries.distributor_id')
            ->selectRaw('si_entries.distributor_id as id, si_distributors.name as name, si_entries.kind as kind, COALESCE(SUM(si_entries.net_amount), 0) as total')
            ->groupBy('si_entries.distributor_id', 'si_distributors.name', 'si_entries.kind')->toBase()->get();
        $by = [];
        foreach ($rows as $r) {
            $by[$r->id] ??= [mb_strimwidth((string) $r->name, 0, 12, '…'), '0', '0'];
            $by[$r->id][$r->kind === 'primary' ? 1 : 2] = bcadd($by[$r->id][$r->kind === 'primary' ? 1 : 2], (string) $r->total, 4);
        }
        usort($by, fn (array $a, array $b) => bccomp($b[2], $a[2], 4));

        return array_slice($by, 0, 6);
    }

    /**
     * সমস্যা কেন্দ্র — আজ কে দেয়নি, অপেক্ষায় কয়টা ও কত, সংশোধনে ফেরত কয়টা।
     *
     * @return list<array{key: string, severity: string, label: string, count: string, value: string, text: string, action: string, href: string}>
     */
    public function problems(Carbon $today): array
    {
        $reported = Entry::query()->where('kind', 'secondary')->whereDate('entry_date', $today)->where('status', '!=', 'draft')->whereNotNull('sr_member_id')->pluck('sr_member_id');
        $missing = TeamMember::query()->where('position', 'sr')->where('is_active', true)->whereNotIn('id', $reported)->count();
        $waiting = Entry::query()->where('status', 'submitted');
        $returned = Entry::query()->where('status', 'returned')->count();
        $review = fn (string $tab) => route('sales_intel.review.index', ['tab' => $tab]);

        return [
            ['key' => 'missing', 'severity' => $missing > 0 ? 'urgent' : 'ok', 'label' => __('sales_intel::dashboard.p_missing'), 'count' => number_format($missing),
                'value' => '', 'text' => __('sales_intel::dashboard.p_missing_text'), 'action' => __('sales_intel::dashboard.see'), 'href' => $review('missing')],
            ['key' => 'waiting', 'severity' => (clone $waiting)->count() > 0 ? 'today' : 'ok', 'label' => __('sales_intel::dashboard.p_waiting'), 'count' => number_format((clone $waiting)->count()),
                'value' => \App\Core\Support\Money::format((string) (clone $waiting)->sum('net_amount')), 'text' => __('sales_intel::dashboard.p_waiting_text'), 'action' => __('sales_intel::dashboard.check'), 'href' => $review('waiting')],
            ['key' => 'returned', 'severity' => $returned > 0 ? 'week' : 'ok', 'label' => __('sales_intel::dashboard.p_returned'), 'count' => number_format($returned),
                'value' => '', 'text' => __('sales_intel::dashboard.p_returned_text'), 'action' => __('sales_intel::dashboard.see'), 'href' => $review('done')],
        ];
    }
}
