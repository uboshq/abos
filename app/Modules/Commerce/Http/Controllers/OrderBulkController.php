<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\PickupCodes;
use App\Modules\Commerce\Support\Fulfilment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * ⭐ গ্যাপ ২৮ — তালিকা থেকে অনেক অর্ডার একসাথে "তৈরি" বা "হাতে দেওয়া"।
 * ⛔ প্রতিটা অর্ডার ইঞ্জিনের নিজের পথে ([[OnlineOrders::markReady()]] / [[OnlineOrders::handOver()]]) — নিজের লেনদেন আর সারির তালায়;
 *    একটা না হলে বাকিগুলো থামে না, না-হওয়াগুলো কারণসহ ফেরে।
 * ⓘ একবারে বড়জোর [[MAX]] টা; কেবল হেডারের শাখার অর্ডার; চাবি [[commerce.order.manage]]।
 */
final class OrderBulkController extends Controller implements HasMiddleware
{
    public const MAX = 100;

    public function __construct(private readonly OnlineOrders $orders) {}

    public static function middleware(): array
    {
        return [
            new Middleware('can:commerce.view'),
            new Middleware('can:commerce.order.manage'),
        ];
    }

    public function apply(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['ready', 'hand_over'])],
            'ids' => ['required', 'array', 'min:1', 'max:'.self::MAX],
            'ids.*' => ['required', 'string', 'uuid', 'distinct'],
        ]);

        // ⛔ অন্য শাখার বা অচেনা অর্ডার চুপচাপ বাদ নয় — "পাওয়া যায়নি" হিসেবে গোনা হয়
        $orders = OnlineOrder::query()->inViewedBranch()->whereIn('public_id', $data['ids'])->with('salesOrder:id,document_no')->get();
        $done = 0;
        $failed = [];

        foreach ($orders as $order) {
            // ⛔ রিভিউ — বাড়িতে পাঠানোর অর্ডার কুরিয়ারের পথে হাতে যায়; একসাথে "হাতে দেওয়া" কেবল দোকান থেকে নেওয়ার
            if ($data['action'] === 'hand_over' && $order->fulfilment !== Fulfilment::PICKUP) {
                $failed[] = ($order->salesOrder?->document_no ?? '#'.$order->id).' — '.__('commerce::order_bulk.pickup_only');

                continue;
            }

            // ⛔ গ্যাপ ৩২ — নেওয়ার কোড লাগা অর্ডার একসাথে নয়, ক্রেতার কোড নিয়ে একটা করে
            if ($data['action'] === 'hand_over' && app(PickupCodes::class)->needed($order)) {
                $failed[] = ($order->salesOrder?->document_no ?? '#'.$order->id).' — '.__('commerce::pickup_code.not_in_bulk');

                continue;
            }

            try {
                $data['action'] === 'ready' ? $this->orders->markReady($order) : $this->orders->handOver($order);
                $done++;
            } catch (ValidationException $e) {
                $failed[] = ($order->salesOrder?->document_no ?? '#'.$order->id).' — '.collect($e->errors())->flatten()->first();
            }
        }

        $missing = count($data['ids']) - $orders->count();
        if ($missing > 0) {
            $failed[] = __('commerce::order_bulk.missing', ['count' => $missing]);
        }

        return back()
            ->with('saved', __('commerce::order_bulk.done', ['count' => $done]))
            ->with('bulk_failed', $failed);
    }
}
