<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Models\Cart;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ D6ঙ (28 Dec 2026) — দোকানের রিপোর্ট আর লাইভ ভিউ।
 *
 * - টাকার অঙ্ক বিক্রয় আদেশের নিজের মোট থেকে (এক ইঞ্জিন) — বাতিল আলাদা গোনা, মোটে নয়।
 * - ভিজিটর: পাতা খোলায় এক-দিকের ছাপ ([[seen()]]); "এখন" = শেষ ৫ মিনিট। কনভার্শন = অর্ডার ÷ ভিজিটর (একই দিনগুলোয়)।
 * - ⓘ উপরের শাখা বাছা থাকলে কেবল সেই শাখার দোকান ([[shopIds()]])।
 */
final class ShopReports
{
    public const LIVE_MINUTES = 5;

    public const KEEP_DAYS = 90;

    /** ⓘ পাতা খোলা — সেশন + দোকানের ছাপ; যন্ত্র (bot) গোনা নয় */
    public function seen(Request $request, Storefront $shop): void
    {
        if (self::isBot($request)) {
            return;
        }

        $visitor = sha1($request->session()->getId().'|'.$shop->id.'|'.config('app.key'));

        DB::table('commerce_visits')->upsert(
            [['company_id' => $shop->company_id, 'storefront_id' => $shop->id, 'visitor' => $visitor, 'day' => today()->toDateString(), 'views' => 1, 'last_seen_at' => now()]],
            ['storefront_id', 'visitor', 'day'],
            ['views' => DB::raw('views + 1'), 'last_seen_at' => now()],
        );
    }

    /** ⓘ যন্ত্র (bot, preview, headless) — ভিজিটর বা A/B-তে গোনা নয় */
    public static function isBot(Request $request): bool
    {
        $agent = strtolower((string) $request->userAgent());

        return $agent === '' || preg_match('/bot|crawl|spider|slurp|preview|facebookexternalhit|headless/', $agent) === 1;
    }

    public function prune(): int
    {
        // ⓘ রাতের কমান্ড — কোনো কোম্পানির প্রসঙ্গ নেই; তাই কোম্পানি ধরে ধরে মোছা, প্রতিটা মোছা নিজের কোম্পানির নাম বলে (ba1 লাল, 20 Dec 2026)
        $before = today()->subDays(self::KEEP_DAYS)->toDateString();
        $deleted = 0;

        foreach (DB::table('commerce_visits')->where('day', '<', $before)->distinct()->pluck('company_id') as $companyId) {
            $deleted += DB::table('commerce_visits')->where('company_id', (int) $companyId)->where('day', '<', $before)->delete();
        }

        return $deleted;
    }

    /** @return list<int> */
    public function shopIds(?int $shopId = null): array
    {
        return Storefront::query()
            ->inViewedBranch()
            ->when($shopId, fn ($q, $id) => $q->whereKey($id))
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array<string, mixed> */
    public function summary(CarbonInterface $from, CarbonInterface $to, ?int $shopId = null): array
    {
        $shops = $this->shopIds($shopId);
        $orders = fn () => DB::table('commerce_orders as o')->join('sal_orders as so', 'so.id', '=', 'o.sales_order_id')
            ->where('o.company_id', CompanyContext::id())->whereIn('o.storefront_id', $shops)
            ->whereBetween('o.created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()]);

        $live = fn () => $orders()->where('o.status', '!=', OnlineOrderStatus::CANCELLED->value);

        $count = (int) $live()->count();
        $gross = (string) ($live()->sum('so.total') ?? '0');
        $cancelled = (int) $orders()->where('o.status', OnlineOrderStatus::CANCELLED->value)->count();
        $visitors = (int) DB::table('commerce_visits')->where('company_id', CompanyContext::id())->whereIn('storefront_id', $shops)
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])->count();

        return [
            'orders' => $count,
            'gross' => $gross,
            'aov' => $count > 0 ? bcdiv($gross, (string) $count, 2) : '0',
            'cancelled' => $cancelled,
            'cancel_rate' => $count + $cancelled > 0 ? round($cancelled * 100 / ($count + $cancelled), 1) : 0.0,
            'visitors' => $visitors,
            'conversion' => $visitors > 0 ? round($count * 100 / $visitors, 2) : null,
            'by_source' => $live()->selectRaw("COALESCE(o.source, o.channel) as k, COUNT(*) as n, SUM(so.total) as v")->groupBy('k')->orderByDesc('v')->get()->all(),
            'by_pay' => $live()->selectRaw('o.pay_mode as k, COUNT(*) as n, SUM(so.total) as v')->groupBy('k')->orderByDesc('v')->get()->all(),
            'by_shop' => $live()->join('commerce_storefronts as s', 's.id', '=', 'o.storefront_id')
                ->selectRaw('s.code as k, COUNT(*) as n, SUM(so.total) as v')->groupBy('k')->orderByDesc('v')->get()->all(),
            'top' => $live()->join('sal_order_lines as l', 'l.sales_order_id', '=', 'o.sales_order_id')->join('inv_products as p', 'p.id', '=', 'l.product_id')
                ->selectRaw('p.code as code, p.name_en as name, SUM(l.ordered_qty) as qty, SUM(l.ordered_qty * l.rate) as v')
                ->groupBy('p.code', 'p.name_en')->orderByDesc('v')->limit(10)->get()->all(),
            'carts' => Cart::query()->whereIn('storefront_id', $shops)->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
                ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all(),
            'reviews' => DB::table('commerce_reviews')->where('company_id', CompanyContext::id())->whereIn('storefront_id', $shops)
                ->where('status', 'published')->selectRaw('AVG(rating) as a, COUNT(*) as n')->first(),
        ];
    }

    /**
     * ⭐ গ্যাপ ৬৩ — দিনপিছু ধাপ: দর্শক → চেকআউট শুরু (কার্ট রাখা হলো) → অর্ডার (বাতিল বাদ) → টাকা পাওয়া অর্ডার।
     * ⓘ "কার্টে রাখা" আলাদা গোনা হয় না (কার্ট ব্রাউজারে থাকে, সার্ভারে আসে চেকআউটে) — তাই চেকআউট শুরুই প্রথম কার্টের ধাপ।
     * ⓘ প্রতিটা ধাপ এক কোয়েরিতে, দিন ধরে; দেখা শাখার দোকান ([[shopIds()]])।
     *
     * @return array{days: list<array{day: string, visitors: int, checkouts: int, orders: int, paid: int}>, total: array{visitors: int, checkouts: int, orders: int, paid: int}}
     */
    public function funnel(CarbonInterface $from, CarbonInterface $to, ?int $shopId = null): array
    {
        $shops = $this->shopIds($shopId);
        $span = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
        $company = CompanyContext::id();

        $visitors = DB::table('commerce_visits')->where('company_id', $company)->whereIn('storefront_id', $shops)
            ->whereBetween('day', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('day as d, COUNT(*) as n')->groupBy('day')->pluck('n', 'd')->all();
        $checkouts = DB::table('commerce_carts')->where('company_id', $company)->whereIn('storefront_id', $shops)->whereBetween('created_at', $span)
            ->selectRaw('DATE(created_at) as d, COUNT(*) as n')->groupByRaw('DATE(created_at)')->pluck('n', 'd')->all();
        $orders = fn () => DB::table('commerce_orders')->where('company_id', $company)->whereIn('storefront_id', $shops)->whereBetween('created_at', $span)
            ->where('status', '!=', OnlineOrderStatus::CANCELLED->value);
        $placed = $orders()->selectRaw('DATE(created_at) as d, COUNT(*) as n')->groupByRaw('DATE(created_at)')->pluck('n', 'd')->all();
        $paid = $orders()->where('payment_state', 'paid')->selectRaw('DATE(created_at) as d, COUNT(*) as n')->groupByRaw('DATE(created_at)')->pluck('n', 'd')->all();

        $days = [];
        $total = ['visitors' => 0, 'checkouts' => 0, 'orders' => 0, 'paid' => 0];

        for ($d = $to->copy()->startOfDay(); $d->greaterThanOrEqualTo($from->copy()->startOfDay()); $d = $d->subDay()) {
            $k = $d->toDateString();
            $row = ['day' => $k, 'visitors' => (int) ($visitors[$k] ?? 0), 'checkouts' => (int) ($checkouts[$k] ?? 0),
                'orders' => (int) ($placed[$k] ?? 0), 'paid' => (int) ($paid[$k] ?? 0)];
            $days[] = $row;

            foreach ($total as $key => $n) {
                $total[$key] = $n + $row[$key];
            }
        }

        return ['days' => $days, 'total' => $total];
    }

    /** ⓘ এক ধাপ থেকে পরের ধাপে কত শতাংশ; আগের ধাপ শূন্য হলে null */
    public static function step(int $from, int $to): ?string
    {
        return $from > 0 ? number_format($to * 100 / $from, 1).'%' : null;
    }

    /** @return array{now: int, today_orders: int, today_gross: string, latest: list<object>} */
    public function live(?int $shopId = null): array
    {
        $shops = $this->shopIds($shopId);
        $today = DB::table('commerce_orders as o')->join('sal_orders as so', 'so.id', '=', 'o.sales_order_id')
            ->where('o.company_id', CompanyContext::id())->whereIn('o.storefront_id', $shops)
            ->where('o.created_at', '>=', today())->where('o.status', '!=', OnlineOrderStatus::CANCELLED->value);

        return [
            'now' => (int) DB::table('commerce_visits')->where('company_id', CompanyContext::id())->whereIn('storefront_id', $shops)->where('last_seen_at', '>=', now()->subMinutes(self::LIVE_MINUTES))->count(),
            'today_orders' => (int) (clone $today)->count(),
            'today_gross' => (string) ((clone $today)->sum('so.total') ?? '0'),
            'latest' => (clone $today)->join('commerce_storefronts as s', 's.id', '=', 'o.storefront_id')
                ->select('o.id', 'o.created_at', 'o.source', 'o.channel', 'o.pay_mode', 'so.total', 'so.document_no', 's.code as shop')
                ->orderByDesc('o.id')->limit(10)->get()->all(),
        ];
    }
}
