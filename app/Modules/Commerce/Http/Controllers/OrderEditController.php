<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Core\Services\MenuBuilder;
use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Services\OnlinePayments;
use App\Modules\Commerce\Services\OrderEdits;
use App\Modules\Customer\Models\Customer;
use App\Modules\Sales\Models\SalesOrderLine;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * ⭐ গ্যাপ ১২ — পাঠানোর আগে অর্ডার বদল: লাইনগুলো, প্রতিটার বাকি, আর কতটা কমানো ([[OrderEdits]])।
 *
 * ⛔ কেবল হেডারের শাখার অর্ডার; চাবি `commerce.order.manage`।
 */
final class OrderEditController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly MenuBuilder $menu,
        private readonly OrderEdits $edits,
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.order.manage'),
        ];
    }

    public function edit(Request $request, OnlineOrder $order): View
    {
        $this->inBranch($order);
        $order->load(['storefront', 'salesOrder', 'customer', ...Customer::placeVia('customer')]);

        return view('commerce::order.edit-lines', [
            'menu' => $this->menu->forUser($request->user()),
            'order' => $order,
            'lines' => SalesOrderLine::query()->with('product')->where('sales_order_id', $order->sales_order_id)->orderBy('line_no')->get(),
            'whyNot' => $this->edits->whyNot($order),
            'due' => app(OnlinePayments::class)->due($order),
        ]);
    }

    public function cut(Request $request, OnlineOrder $order, int $line): RedirectResponse
    {
        $this->inBranch($order);
        $data = $request->validate([
            'reject_qty' => ['required', 'numeric', 'gt:0'],
            'reject_reason' => ['required', 'string', 'max:200'],
        ]);

        $this->edits->cut($order, $line, (string) $data['reject_qty'], $data['reject_reason']);

        return back()->with('saved', __('commerce::order_edit.done'));
    }

    private function inBranch(OnlineOrder $order): void
    {
        abort_unless(OnlineOrder::query()->inViewedBranch()->whereKey($order->id)->exists(), 404);
    }
}
