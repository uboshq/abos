<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Customer\Models\Customer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ D5ঝ (26 Dec 2026) — দোকানের সুপারিশ, নিজের অর্ডার থেকেই (বাইরের কোনো সেবা নয়, কোনো ব্যক্তিগত তথ্য বাইরে যায় না)।
 *
 * - "আপনার জন্য": লগইন করা ক্রেতা এই দোকানে যা কিনেছেন, সেগুলো অন্য যে অর্ডারে ছিল তার বাকি পণ্য (কত অর্ডারে একসাথে — বেশি আগে)।
 * - "জনপ্রিয়": এই দোকানের গত [[DAYS]] দিনের অর্ডারে সবচেয়ে বেশি পরিমাণ।
 * - ⛔ বাতিল অর্ডার গোনা হয় না; ফল কেবল এখন তাকে বিক্রির পণ্য ($onShelf) থেকে — লুকানো/মজুদহীন সুপারিশ নয়।
 * - ⓘ এক ঘণ্টা মনে রাখা (দোকান + ক্রেতা ধরে) — প্রতিটা পাতা-খোলায় গোনা নয়।
 */
final class Recommendations
{
    public const DAYS = 90;

    public const LIMIT = 6;

    /**
     * @param  list<int>  $onShelf
     * @return array<int, 'for_you'|'popular'> product_id => কেন
     */
    public function pick(Storefront $shop, ?Customer $buyer, array $onShelf): array
    {
        if ($onShelf === []) {
            return [];
        }

        $key = 'commerce:rec:'.CompanyContext::id().':'.$shop->id.':'.($buyer?->id ?? 0);
        [$forYou, $popular] = Cache::remember($key, 3600, fn () => [$this->coBought($shop, $buyer), $this->popular($shop)]);

        $shelf = array_flip($onShelf);
        $out = [];

        foreach ([[$forYou, 'for_you'], [$popular, 'popular']] as [$ids, $why]) {
            foreach ($ids as $id) {
                if (count($out) >= self::LIMIT) {
                    break 2;
                }

                if (isset($shelf[$id]) && ! isset($out[$id])) {
                    $out[$id] = $why;
                }
            }
        }

        return $out;
    }

    /** @return list<int> */
    private function popular(Storefront $shop): array
    {
        return $this->lines($shop)
            ->where('o.created_at', '>=', now()->subDays(self::DAYS))
            ->groupBy('l.product_id')
            ->orderByRaw('SUM(l.ordered_qty) DESC')
            ->limit(30)
            ->pluck('l.product_id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> */
    private function coBought(Storefront $shop, ?Customer $buyer): array
    {
        if ($buyer === null) {
            return [];
        }

        $mine = $this->lines($shop)->where('o.customer_id', $buyer->id)->distinct()->pluck('l.product_id')->map(fn ($id) => (int) $id)->all();

        if ($mine === []) {
            return [];
        }

        $baskets = $this->lines($shop)->where('o.customer_id', '!=', $buyer->id)->whereIn('l.product_id', $mine)
            ->where('o.created_at', '>=', now()->subDays(self::DAYS * 2))
            ->distinct()->limit(2000)->pluck('o.sales_order_id');

        if ($baskets->isEmpty()) {
            return [];
        }

        return $this->lines($shop)->whereIn('o.sales_order_id', $baskets)->whereNotIn('l.product_id', $mine)
            ->groupBy('l.product_id')
            ->orderByRaw('COUNT(DISTINCT o.sales_order_id) DESC')
            ->limit(30)
            ->pluck('l.product_id')->map(fn ($id) => (int) $id)->all();
    }

    private function lines(Storefront $shop): \Illuminate\Database\Query\Builder
    {
        // ⓘ query builder — তাই কোম্পানির দেয়াল নিজে হাতে
        return DB::table('sal_order_lines as l')
            ->join('commerce_orders as o', 'o.sales_order_id', '=', 'l.sales_order_id')
            ->where('o.company_id', CompanyContext::id())
            ->where('o.storefront_id', $shop->id)
            ->where('o.status', '!=', OnlineOrderStatus::CANCELLED->value);
    }
}
