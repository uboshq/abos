<?php

declare(strict_types=1);

namespace App\Modules\Commerce\Services;

use App\Core\Support\Money;
use App\Modules\Commerce\Models\OnlineOrder;
use App\Modules\Commerce\Models\OnlinePayment;
use App\Modules\Commerce\Models\OnlineReturn;
use App\Modules\Commerce\Models\OrderGiftCard;
use App\Modules\Commerce\Models\Shipment;
use App\Modules\Commerce\Models\ShipmentEvent;
use Carbon\CarbonInterface;

/**
 * ⭐ গ্যাপ ৪২ — কর্মীর অর্ডারের পাতায় সময়রেখা (Shopify order timeline): অর্ডার, শর্ত, টাকা, কার্ড, আটকানো, তৈরি, হাতে দেওয়া,
 *    বাতিল, পার্সেল আর কুরিয়ারের খবর, ফেরত — সময়ের ক্রমে, এক জায়গায়।
 * ⓘ কেবল পড়া — যার যার নিজের সারি থেকে; নতুন কোনো খাতা নয়। কর্মীর নোট আলাদা ঘরে থাকে ([[OrderNotes]]), এখানে নয়।
 * ⛔ টাকার গোপন কিছু নয় (গেটওয়ের কাঁচা উত্তর, চাবি) — কেবল অঙ্ক, পথ আর অবস্থা।
 */
final class OrderTimeline
{
    /** ⓘ পার্সেলের খবর অনেক হতে পারে — শেষের এতগুলো */
    public const MAX_EVENTS = 200;

    /** @return list<array{at: CarbonInterface, kind: string, text: string}> */
    public function for(OnlineOrder $order): array
    {
        $rows = [];
        $add = function (?CarbonInterface $at, string $kind, array $with = []) use (&$rows): void {
            if ($at !== null) {
                $rows[] = ['at' => $at, 'kind' => $kind, 'text' => (string) __('commerce::timeline.'.$kind, $with)];
            }
        };

        $add($order->created_at, 'placed', ['channel' => (string) $order->channel]);
        $add($order->terms_accepted_at, 'terms');

        foreach (OnlinePayment::query()->where('online_order_id', $order->id)->orderBy('id')->get() as $p) {
            $money = Money::format($p->amount, 2);
            $add($p->created_at, 'pay_started', ['amount' => $money, 'via' => (string) $p->gateway]);
            $add($p->paid_at, 'pay_paid', ['amount' => $money, 'via' => (string) $p->gateway]);
            $add($p->refunded_at, 'pay_refunded', ['amount' => Money::format($p->refunded_amount ?? $p->amount, 2)]);
            if (($p->status->value ?? $p->status) === 'failed') {
                $add($p->updated_at, 'pay_failed', ['via' => (string) $p->gateway]);
            }
        }

        foreach (OrderGiftCard::query()->where('online_order_id', $order->id)->orderBy('id')->get() as $g) {
            $add($g->created_at, 'gift_card', ['amount' => Money::format($g->amount, 2)]);
        }

        // ⭐ গ্যাপ ৪৬ — ক্রেতার শেষ ঠিকানা বদল (পুরো ইতিহাস অডিটে)
        $add($order->address_changed_at, 'address_changed', ['n' => (string) (int) $order->address_changes]);
        $add($order->held_at, 'held', ['reason' => (string) $order->hold_reason]);
        $add($order->ready_at, 'ready');
        $add($order->handed_over_at, 'handed_over');
        $add($order->cancelled_at, 'cancelled', ['reason' => (string) $order->cancel_reason]);

        $shipments = Shipment::query()->where('online_order_id', $order->id)->orderBy('id')->get();
        foreach ($shipments as $s) {
            $add($s->created_at, 'shipment', ['courier' => (string) $s->courier, 'code' => (string) ($s->tracking_code ?? $s->consignment_id ?? '')]);
        }
        $events = ShipmentEvent::query()->whereIn('shipment_id', $shipments->pluck('id'))->latest('id')->limit(self::MAX_EVENTS)->get();
        foreach ($events as $e) {
            // ⓘ রিভিউ — চেনা অবস্থা নিজের ভাষায়, অচেনা কুরিয়ারের লেখা যেমন আছে
            $status = (string) $e->status;
            $add($e->created_at, 'courier', ['status' => \Illuminate\Support\Facades\Lang::has('commerce::shipment.status.'.$status) ? (string) __('commerce::shipment.status.'.$status) : $status]);
        }

        foreach (OnlineReturn::query()->where('online_order_id', $order->id)->orderBy('id')->get() as $r) {
            $add($r->created_at, 'return_asked');
            $add($r->decided_at, 'return_decided', ['status' => (string) $r->status]);
        }

        usort($rows, fn (array $a, array $b) => $a['at']->getTimestamp() <=> $b['at']->getTimestamp());

        return $rows;
    }
}
