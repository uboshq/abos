<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Engines\Print\PaperSize;
use App\Core\Engines\Print\PrintEngine;
use App\Core\Services\MenuBuilder;
use App\Core\Support\PhoneInput;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\Storefront;
use App\Modules\Commerce\Support\Fulfilment;
use App\Modules\Commerce\Support\OnlineOrderStatus;
use App\Modules\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ গ্যাপ ১৮ — একসাথে তোলার তালিকা (pick list) আর প্যাকিং স্লিপ (Shopify/BigCommerce-এর "print packing slips"-এর মতো)।
 *
 * ⓘ হেডারের শাখার "নেওয়া হয়েছে" অবস্থার অর্ডারগুলো (সর্বোচ্চ MAX_ORDERS, পুরনো আগে); দোকান আর পাঠানোর ধরন দিয়ে ছাঁকা যায়।
 *    তোলার তালিকা = পণ্য ধরে মোট বাকি পরিমাণ (কমানো অংশ বাদ — [[SalesOrderLine::pendingQty()]]); স্লিপ = প্রতি অর্ডারে এক পাতা।
 * ⛔ কিছুই বদলায় না; স্লিপে দাম বা টাকা নেই (বাক্সে যায়); চাবি `commerce.order.manage`।
 */
final class PickListController extends Controller implements HasMiddleware
{
    public const MAX_ORDERS = 200;

    public function __construct(private readonly MenuBuilder $menu) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.order.manage'),
        ];
    }

    public function index(Request $request): View
    {
        [$orders, $filters] = $this->orders($request);

        return view('commerce::order.pick-list', [
            'menu' => $this->menu->forUser($request->user()),
            'orders' => $orders,
            'picks' => $this->picks($orders),
            'shops' => Storefront::query()->inViewedBranch()->orderBy('code')->get(),
            'filters' => $filters,
            'max' => self::MAX_ORDERS,
        ]);
    }

    public function print(Request $request, PrintEngine $print): Response
    {
        [$orders, $filters] = $this->orders($request);
        $slips = $request->query('kind') === 'slips';
        $title = __($slips ? 'commerce::pick_list.slips' : 'commerce::pick_list.title');

        $pdf = $print->render(
            template: $slips ? 'commerce::order.packing-slips' : 'commerce::order.pick-list-print',
            data: ['title' => $title, 'orders' => $orders, 'picks' => $this->picks($orders), 'printedAt' => now()],
            paper: PaperSize::chosen(PaperSize::fromQuery($request), PaperSize::A4),
        );

        return response($pdf, 200, ['Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.($slips ? 'packing-slips' : 'pick-list').'-'.now()->format('Ymd-Hi').'.pdf"']);
    }

    /** @return array{0: Collection<int, OnlineOrder>, 1: array{shop: ?int, fulfilment: ?string}} */
    private function orders(Request $request): array
    {
        $shop = $request->integer('shop') > 0 ? $request->integer('shop') : null;
        $fulfilment = Fulfilment::tryFrom(PhoneInput::text($request, 'fulfilment'))?->value;

        $orders = OnlineOrder::query()->inViewedBranch()
            ->with(['storefront', 'salesOrder.lines.product', 'customer', ...Customer::placeVia('customer')])
            ->where('status', OnlineOrderStatus::PLACED->value)
            ->when($shop, fn ($q, int $id) => $q->where('storefront_id', $id))
            ->when($fulfilment, fn ($q, string $f) => $q->where('fulfilment', $f))
            ->orderBy('id')->limit(self::MAX_ORDERS)->get();

        return [$orders, ['shop' => $shop, 'fulfilment' => $fulfilment]];
    }

    /**
     * @param  Collection<int, OnlineOrder>  $orders
     * @return list<array{code: string, name: string, qty: string, orders: int}> পণ্যের কোড ধরে সাজানো
     */
    private function picks(Collection $orders): array
    {
        $by = [];

        foreach ($orders as $order) {
            foreach ($order->salesOrder?->lines ?? [] as $line) {
                $open = $line->pendingQty();

                if (bccomp($open, '0', 4) <= 0) {
                    continue;
                }

                $id = (int) $line->product_id;
                $by[$id] ??= ['code' => (string) $line->product?->code, 'name' => (string) $line->product?->name(), 'qty' => '0', 'orders' => 0];
                $by[$id]['qty'] = bcadd($by[$id]['qty'], $open, 4);
                $by[$id]['orders']++;
            }
        }

        usort($by, fn (array $a, array $b) => strcmp($a['code'], $b['code']));

        return array_values($by);
    }
}
