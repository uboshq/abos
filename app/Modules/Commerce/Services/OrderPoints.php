<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Contracts\SalesOffers;
use App\Core\Support\Money;
use App\Modules\Sales\Models\SalesOrder;
use App\Modules\Sales\Services\CounterOffers;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ৭১ — চেকআউটে পয়েন্ট খরচ, কাউন্টারের হুবহু পথে ([[PosService]]): দাম [[SalesOffers::pointsWorth()]],
 *    সীমা [[SalesOffers::checkPointsSpend()]] (কমপক্ষে কত, বিলের সর্বোচ্চ %), ভাগ সারিগুলোর ছাড়ে ([[CounterOffers::spreadPoints()]]),
 *    খাতা থেকে কাটা [[SalesOffers::redeemPoints()]] — বিক্রয় আদেশের বিপরীতে। বিল আদেশের নিট দামেই হয়, তাই খাতায় আলাদা কিছু নয়।
 * ⛔ কেবল লগইন করা ক্রেতা — ফোনের কোডে ঢোকাই সম্মতি (কাউন্টারের [[PointsOtp]]-এর জায়গা); অতিথি চেকআউটে পয়েন্ট নয়।
 * ⛔ প্রচার বন্ধ হলে ফেরে; ব্যালান্স না কুলোলে পুরো অর্ডার ফেরে (একই লেনদেন)।
 * ⓘ বাতিলে ফেরত — [[OnlineOrders::cancel()]] → [[SalesOffers::reverseAll()]] (পয়েন্টের খাতাও উল্টায়)।
 */
final class OrderPoints
{
    public function __construct(private readonly SalesOffers $offers) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>  $soLines
     * @return array{0:string,1:string,2:list<array<string, mixed>>} [পয়েন্ট, টাকা, সারি]
     */
    public function spread(array $data, array $soLines): array
    {
        $points = trim((string) ($data['points'] ?? ''));

        if ($points === '' || ! is_numeric($points) || bccomp($points, '0', 4) <= 0) {
            return ['0', '0', $soLines];
        }
        if (($data['points_ok'] ?? false) !== true) {
            throw ValidationException::withMessages(['points' => __('commerce::points.sign_in')]);
        }
        if (! $this->offers->enabled()) {
            throw ValidationException::withMessages(['points' => __('commerce::points.off')]);
        }

        $points = Money::round($points, 4);
        $mine = $this->offers->pointsOf((int) $data['customer_id']);
        if (bccomp($points, (string) $mine['points'], 4) > 0) {
            throw ValidationException::withMessages(['points' => __('commerce::points.too_many', ['have' => Money::format((string) $mine['points'], 0)])]);
        }

        $worth = $this->offers->pointsWorth($points);
        $lines = array_map(fn (array $l) => ['qty' => (string) $l['ordered_qty'], 'rate' => (string) $l['rate'], 'discount' => (string) ($l['discount'] ?? '0')], $soLines);
        $bill = array_reduce($lines, fn (string $c, array $l) => bcadd($c, bcsub(bcmul($l['qty'], $l['rate'], 4), $l['discount'], 4), 4), '0');
        $this->offers->checkPointsSpend($points, $worth, $bill);

        foreach (app(CounterOffers::class)->spreadPoints($worth, $lines) as $k => $l) {
            $soLines[$k]['discount'] = bcadd((string) ($soLines[$k]['discount'] ?? '0'), (string) $l['points_share'], 4);
        }

        return [$points, $worth, $soLines];
    }

    public function spend(int $customerId, string $points, string $worth, SalesOrder $order): void
    {
        if (bccomp($points, '0', 4) <= 0) {
            return;
        }

        $spent = $this->offers->redeemPoints($customerId, $points, 'sales_order', (int) $order->id);

        if (bccomp($spent, $worth, 4) !== 0) {
            throw ValidationException::withMessages(['points' => __('commerce::points.changed')]);
        }
    }
}
