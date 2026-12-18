<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Support\CompanyContext;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use Illuminate\Support\Facades\DB;

/**
 * ⭐ "একসাথে কেনা হয়" (Shopify/BigCommerce-এর related / frequently bought together) — এই দোকানের নিজের অর্ডার থেকে গোনা।
 *
 * - গত [[DAYS]] দিনের অর্ডার (বাতিল বাদ) যেগুলোতে পণ্যটা ছিল, তাদের অন্য পণ্য — কতগুলো অর্ডারে একসাথে, সেই ক্রমে।
 * - ⛔ কেবল অন্তত [[MIN_ORDERS]]টা আলাদা অর্ডারে একসাথে এলে — একজন ক্রেতার ঝুড়ি দেখে ফেলা যাতে না যায়।
 * - দেখানো হয় কেবল এখন বিক্রিতে থাকা পণ্য (ডাকার জায়গা তাক দিয়ে ছাঁকে)।
 */
final class BoughtTogether
{
    public const DAYS = 180;

    public const MIN_ORDERS = 2;

    /** @return list<int> product_id, বেশি থেকে কম */
    public function with(Storefront $shop, int $productId, int $limit = 12): array
    {
        return DB::table('commerce_orders as o')
            ->join('sal_order_lines as a', fn ($j) => $j->on('a.sales_order_id', '=', 'o.sales_order_id')->where('a.product_id', $productId))
            ->join('sal_order_lines as b', fn ($j) => $j->on('b.sales_order_id', '=', 'o.sales_order_id')->where('b.product_id', '!=', $productId))
            ->where('o.company_id', CompanyContext::id())
            ->where('o.storefront_id', $shop->id)
            ->where('o.status', '!=', OnlineOrderStatus::CANCELLED->value)
            ->where('o.created_at', '>=', now()->subDays(self::DAYS))
            ->groupBy('b.product_id')
            ->havingRaw('COUNT(DISTINCT o.id) >= ?', [self::MIN_ORDERS])
            ->orderByRaw('COUNT(DISTINCT o.id) DESC')->orderBy('b.product_id')
            ->limit($limit)
            ->pluck('b.product_id')->map(fn ($id) => (int) $id)->all();
    }
}
