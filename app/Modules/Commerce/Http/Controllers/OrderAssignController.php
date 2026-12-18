<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Services\OrderAssignment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ গ্যাপ ৫০ — অর্ডারের পাতা থেকে কর্মীকে দেওয়া ([[OrderAssignment]])।
 * ⓘ কেবল হেডারের শাখার অর্ডার; চাবি [[commerce.order.manage]]।
 */
final class OrderAssignController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.order.manage'),
        ];
    }

    public function update(Request $request, OnlineOrder $order, OrderAssignment $assignment): RedirectResponse
    {
        abort_unless(OnlineOrder::query()->inViewedBranch()->whereKey($order->id)->exists(), 404);
        $data = $request->validate(['assigned_to' => ['nullable', 'integer', 'min:1']]);

        $kept = $assignment->assign($order, isset($data['assigned_to']) ? (int) $data['assigned_to'] : null);

        return back()->with('saved', $kept->assigned_to === null ? __('commerce::order_assign.cleared') : __('commerce::order_assign.saved'));
    }
}
