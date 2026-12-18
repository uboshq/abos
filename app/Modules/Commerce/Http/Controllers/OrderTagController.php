<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Services\OrderTags;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * ⭐ গ্যাপ ৪৪ — অর্ডারের পাতা থেকে কর্মীর ট্যাগ ([[OrderTags]])।
 * ⓘ কেবল হেডারের শাখার অর্ডার; চাবি [[commerce.order.manage]]।
 */
final class OrderTagController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.order.manage'),
        ];
    }

    public function update(Request $request, OnlineOrder $order, OrderTags $tags): RedirectResponse
    {
        abort_unless(OnlineOrder::query()->inViewedBranch()->whereKey($order->id)->exists(), 404);
        $data = $request->validate(['tags' => ['nullable', 'string', 'max:800']]);

        $kept = $tags->set($order, (string) ($data['tags'] ?? ''));

        return back()->with('saved', __('commerce::order_tags.saved', ['n' => count($kept)]));
    }
}
