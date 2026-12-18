<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Services\OrderHolds;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ গ্যাপ ২৯ — অর্ডার কারণসহ আটকে রাখা আর ছাড়া ([[OrderHolds]]); অর্ডারের পাতা থেকে।
 * ⓘ কেবল হেডারের শাখার অর্ডার; চাবি [[commerce.order.manage]]।
 */
final class OrderHoldController extends Controller implements HasMiddleware
{
    public function __construct(private readonly OrderHolds $holds) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.order.manage'),
        ];
    }

    public function hold(Request $request, OnlineOrder $order): RedirectResponse
    {
        abort_unless(OnlineOrder::query()->inViewedBranch()->whereKey($order->id)->exists(), 404);
        $data = $request->validate(['hold_reason' => ['required', 'string', 'max:255']]);

        $this->holds->hold($order, (string) $data['hold_reason'], $request->user()?->id);

        return back()->with('saved', __('commerce::order_hold.held'));
    }

    public function release(OnlineOrder $order): RedirectResponse
    {
        abort_unless(OnlineOrder::query()->inViewedBranch()->whereKey($order->id)->exists(), 404);

        $this->holds->release($order);

        return back()->with('saved', __('commerce::order_hold.released'));
    }
}
