<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Commerce\Models\CourierAccount;
use App\Modules\Commerce\Models\DeliveryZone;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Services\OnlineOrders;
use App\Modules\Commerce\Services\PickupCodes;
use App\Modules\Commerce\Services\Shipments;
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

    /** ⓘ কুরিয়ারে একসাথে — প্রতিটায় কুরিয়ারের সার্ভারের সাথে কথা হয়, তাই কম */
    public const MAX_SHIP = 25;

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
            'action' => ['required', Rule::in(['ready', 'hand_over', 'ship'])],
            'ids' => ['required', 'array', 'min:1', 'max:'.($request->input('action') === 'ship' ? self::MAX_SHIP : self::MAX)],
            'ids.*' => ['required', 'string', 'uuid', 'distinct'],
            'courier_id' => ['nullable', 'required_if:action,ship', 'integer'],
            'weight_grams' => ['nullable', 'required_if:action,ship', 'integer', 'min:1', 'max:100000'],
        ]);
        $ship = $data['action'] === 'ship';
        // ⛔ কুরিয়ারে পাঠানো আলাদা চাবি — অর্ডার সামলানো মানেই পার্সেল বুক করা নয়
        abort_if($ship && ! ($request->user()?->can('commerce.shipment.manage') ?? false), 403);
        $courier = $ship ? CourierAccount::query()->whereIn('courier', CourierAccount::OUTSIDE)->where('is_active', true)->findOrFail($data['courier_id']) : null;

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
                match (true) {
                    // ⓘ জোন অর্ডারের এলাকা থেকে, অর্ডারের পাতার আগে-বাছা জোনের মতোই
                    $courier !== null => app(Shipments::class)->book($order, $courier, DeliveryZone::forArea($order->ship_area), (int) $data['weight_grams'], null),
                    $data['action'] === 'ready' => $this->orders->markReady($order),
                    default => $this->orders->handOver($order),
                };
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
