<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Services;

use App\Core\Contracts\BillPricedElsewhere;
use App\Core\Services\PricedLines;
use App\Core\Support\CompanyContext;
use Illuminate\Support\Facades\DB;

/**
 * A restaurant bill is priced by its menu card ([[RestaurantOrders::bill()]]) - the counter takes the money and does not price it
 * again ([[\App\Core\Services\PricedBillsBook]], `priced_bills` in module.php; CO, 19 Dec 2026).
 *
 * - owner(): the held bill of a restaurant order (rest_orders.sales_invoice_id) is the restaurant's - the counter keeps its lines
 *   (no second offer, no re-pricing); a dish is added on the order, not at the counter.
 * - pricedLine(): only the lines the restaurant vouched for while it held the bill - the menu card's price for that dish, matched by
 *   product and rate, each once ([[PricedLines]]). A hand-lowered rate anywhere else still meets the sales price rule.
 */
final class RestaurantPricedBills implements BillPricedElsewhere
{
    public const MODULE = 'restaurant';

    public function owner(int $salesInvoiceId): ?string
    {
        return DB::table('rest_orders')->where('company_id', CompanyContext::id())->where('sales_invoice_id', $salesInvoiceId)->exists()
            ? self::MODULE
            : null;
    }

    /** a restaurant sells nothing in advance */
    public function paidBefore(int $salesInvoiceId): array
    {
        return [];
    }

    public function pricedLine(int $productId, string $rate): ?string
    {
        return PricedLines::take(self::MODULE, $productId, $rate);
    }

    /**
     * Run the park call with these lines vouched as the menu card's prices ([[PricedLines::during()]]).
     *
     * @template T
     *
     * @param  list<array{product_id: int, rate: string, reason: string}>  $lines
     * @param  \Closure(): T  $park
     * @return T
     */
    public static function vouching(array $lines, \Closure $park): mixed
    {
        return PricedLines::during(self::MODULE, $lines, $park);
    }
}
