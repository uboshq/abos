<?php

declare(strict_types=1);

namespace App\Modules\Restaurant\Support;

use App\Core\Support\RowMenu;

/**
 * ⭐ রেস্টুরেন্টের প্রতিটা তালিকার "অ্যাকশন ▾" (⋮) — ABOS-এর বাকি তালিকার মতো ([[x-ui.row-actions]], [[BeautyRowMenu]]-এর একই ছাঁচ)।
 * তিন ভাগ — দেখা · কাগজ · কাজ; যা এখন করা যায় না তা ধূসর, কারণসহ।
 * ⓘ যে কাজে লেখার ঘর লাগে (কারণ, অঙ্ক), মেনু সেই ঘরে নিয়ে যায় — কাজটা সেখানেই।
 */
final class RestaurantRowMenu
{
    /** @return list<array<string, mixed>> এক অর্ডার — দেখা, রান্নাঘরে পাঠানো, বিল করা, বাতিল (কারণ লাগে, তাই অর্ডারের পাতায়) */
    public static function order(object $o): array
    {
        $url = route('restaurant.order.show', $o->id);
        $open = $o->status === 'open';
        $items = [RowMenu::head((string) $o->order_no, __('restaurant::orders.status_'.$o->status)), ...self::look($url, (string) $o->order_no)];
        $items[] = RowMenu::group('work');
        $items[] = self::post(__('restaurant::orders.fire_all'), 'play', route('restaurant.order.fire', $o->id),
            $open ? self::key('restaurant.order.manage') : __('restaurant::rowmenu.why_state'));
        $items[] = self::post(__('restaurant::orders.bill_btn'), 'receipt', route('restaurant.order.bill', $o->id),
            $open ? self::key('restaurant.order.manage') : __('restaurant::rowmenu.why_state'), __('restaurant::rowmenu.sure'));
        $items[] = ['label' => __('restaurant::orders.cancel'), 'icon' => 'x', 'tone' => 'danger', 'url' => $url.'#order-cancel', 'peek' => false,
            'off' => $open ? self::key('restaurant.order.manage') : __('restaurant::rowmenu.why_state')];

        return $items;
    }

    /**
     * অর্ডারের এক পদ — সরানো: রান্নাঘরে না গেলে সরাসরি; গেলে কারণ লাগে (আলাদা চাবি), তাই সারির ঘরে নিয়ে যায়
     *
     * @return list<array<string, mixed>>
     */
    public static function orderLine(object $order, object $l, bool $canManage, bool $canVoid): array
    {
        $items = [RowMenu::head((string) ($l->product?->name() ?? ''), __('restaurant::orders.course').' '.$l->course)];
        $items[] = RowMenu::group('work');
        $live = $order->status === 'open' && $l->voided_at === null;
        $off = ! $live ? __('restaurant::rowmenu.why_state') : (! $canManage || ($l->fired_at !== null && ! $canVoid) ? __('core.row_menu.why_no_key') : null);
        $items[] = $l->fired_at === null
            ? self::post(__('restaurant::orders.void'), 'x', route('restaurant.order.line.void', $l->id), $off, __('restaurant::rowmenu.sure'), 'danger')
            : ['label' => __('restaurant::orders.void'), 'icon' => 'x', 'tone' => 'danger', 'url' => '#void-'.$l->id, 'peek' => false, 'off' => $off];

        return $items;
    }

    /** @return list<array<string, mixed>> অর্ডারের পাতার মাথার "⋯" — সব অর্ডার, বিল (থাকলে), রান্নাঘর, ইতিহাস */
    public static function orderMore(object $order): array
    {
        $items = [['label' => __('restaurant::orders.back'), 'icon' => 'list', 'url' => route('restaurant.order.index'), 'peek' => false]];
        if ($order->invoice && \Illuminate\Support\Facades\Route::has('sales.invoice.show')) {
            $items[] = ['label' => __('restaurant::orders.bill_no').' '.$order->invoice->document_no, 'icon' => 'receipt', 'url' => route('sales.invoice.show', $order->invoice), 'peek' => false];
        }
        $items[] = ['label' => __('restaurant::menu.kot'), 'icon' => 'clock', 'url' => route('restaurant.kitchen.tickets'), 'peek' => false];

        return [...$items, ...self::look(null, (string) $order->order_no)];
    }

    /** @return list<array<string, mixed>> ডেলিভারির এক অর্ডার — পরের ধাপ (রাইডারের নাম লাগলে সারির ঘরে) */
    public static function delivery(object $o, ?string $next, bool $canManage): array
    {
        $url = route('restaurant.order.show', $o->id);
        $items = [RowMenu::head((string) $o->order_no, __('restaurant::delivery.step_'.($o->delivery_state ?? 'preparing'))), ...self::look($url, (string) $o->order_no)];
        $items[] = RowMenu::group('work');
        $off = $next === null ? __('restaurant::delivery.no_next') : ($canManage ? null : __('core.row_menu.why_no_key'));
        $label = __('restaurant::delivery.next_'.($next ?? 'ready'));
        $items[] = $next === 'out'
            ? ['label' => $label, 'icon' => 'play', 'url' => '#advance-'.$o->id, 'peek' => false, 'off' => $off]
            : self::post($label, 'play', route('restaurant.delivery.advance', $o->id), $off);

        return $items;
    }

    /** @return list<array<string, mixed>> দিনের পেমেন্টের এক সারি — অর্ডার, বিল, টাকার রসিদ */
    public static function payment(array $r): array
    {
        $o = $r['order'];
        $url = route('restaurant.order.show', $o->id);
        $items = [RowMenu::head((string) $o->order_no, __('restaurant::orders.status_'.$o->status)), ...self::look($url, (string) $o->order_no)];
        $items[] = RowMenu::group('paper');
        $has = $o->invoice !== null && \Illuminate\Support\Facades\Route::has('sales.invoice.show');
        $items[] = ['label' => __('restaurant::payments.bill'), 'icon' => 'receipt', 'peek' => false, 'url' => $has ? route('sales.invoice.show', $o->invoice) : '#',
            'off' => $has ? null : __('restaurant::rowmenu.why_off')];
        foreach ($r['receipts'] as $v) {
            if (\Illuminate\Support\Facades\Route::has('accounts.voucher.show')) {
                $items[] = ['label' => (string) $v->document_no, 'icon' => 'cash', 'peek' => false, 'url' => route('accounts.voucher.show', $v)];
            }
        }

        return $items;
    }

    /** @return list<array<string, mixed>> এক টেবিল বুকিং — বসানো, না-আসা, বাতিল; টেবিল দেওয়া সারির ঘরে (বাছাই লাগে) */
    public static function booking(object $b, bool $canManage, bool $canSeat): array
    {
        $booked = $b->status === 'booked';
        $items = [RowMenu::head((string) $b->guest_name, __('restaurant::bookings.status_'.$b->status)), ...self::look(null, (string) $b->guest_name)];
        if ($b->order) {
            $items[] = ['label' => (string) $b->order->order_no, 'icon' => 'eye', 'url' => route('restaurant.order.show', $b->order->id), 'peek' => false];
        }
        $items[] = RowMenu::group('work');
        $state = $booked ? null : __('restaurant::rowmenu.why_state');
        $items[] = ['label' => __('restaurant::bookings.give_table'), 'icon' => 'swap', 'url' => '#assign-'.$b->id, 'peek' => false,
            'off' => $state ?? ($canManage ? null : __('core.row_menu.why_no_key'))];
        $items[] = self::post(__('restaurant::bookings.seat'), 'check', route('restaurant.reservation.seat', $b->id),
            $state ?? (! $canSeat ? __('core.row_menu.why_no_key') : ($b->table_id ? null : __('restaurant::bookings.give_table'))));
        $items[] = self::post(__('restaurant::bookings.no_show_btn'), 'clock', route('restaurant.reservation.close', $b->id),
            $state ?? ($canManage ? null : __('core.row_menu.why_no_key')), __('restaurant::rowmenu.sure'), null, ['status' => 'no_show']);
        $items[] = self::post(__('restaurant::bookings.cancel_btn'), 'x', route('restaurant.reservation.close', $b->id),
            $state ?? ($canManage ? null : __('core.row_menu.why_no_key')), __('restaurant::rowmenu.sure'), 'danger', ['status' => 'cancelled']);

        return $items;
    }

    /** @return list<array<string, mixed>> দেখা ভাগ — দেখুন, প্রিভিউ, ইতিহাস (নাম/নম্বর দিয়ে খোঁজা অডিট) */
    private static function look(?string $url, string $historyQ): array
    {
        return RowMenu::look($url, $historyQ, 'restaurant');
    }

    /** @return array<string, mixed> POST-এর কাজ */
    private static function post(string $label, string $icon, string $url, ?string $off, ?string $confirm = null, ?string $tone = null, array $fields = []): array
    {
        return array_filter(['label' => $label, 'icon' => $icon, 'url' => $url, 'method' => 'post', 'off' => $off,
            'confirm' => $confirm, 'tone' => $tone, 'fields' => $fields === [] ? null : $fields], fn ($v) => $v !== null);
    }

    /** ⓘ অনুমতি না থাকলে কারণ */
    private static function key(string $permission): ?string
    {
        return auth()->user()?->can($permission) ? null : __('core.row_menu.why_no_key');
    }
}
