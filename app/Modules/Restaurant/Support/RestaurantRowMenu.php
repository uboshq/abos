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

    /** @return list<array<string, mixed>> এক অপচয় — পণ্যের পাতা, ইতিহাস; লেখা হয়ে গেলে খাতায় গেছে, তাই বদল নেই */
    public static function wastage(object $w): array
    {
        $items = [RowMenu::head((string) $w->waste_no, (string) ($w->product?->name() ?? '')), ...self::look(null, (string) $w->waste_no)];
        $has = $w->product && \Illuminate\Support\Facades\Route::has('inventory.product.show');
        $items[] = ['label' => __('restaurant::wastage.item'), 'icon' => 'eye', 'url' => $has ? route('inventory.product.show', $w->product->id) : '#', 'peek' => false,
            'off' => $has ? null : __('restaurant::rowmenu.why_off')];

        return $items;
    }

    /** @return list<array<string, mixed>> one table - edit (its own form), cleaned (when waiting for it), in use on/off, history (CO, 19 Dec 2026) */
    public static function table(object $t, string $state): array
    {
        $items = [RowMenu::head((string) $t->code, __('restaurant::tables.state_'.$state)), ...self::look(null, (string) $t->code)];
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('restaurant::tables.edit'), 'icon' => 'edit', 'url' => route('restaurant.table.edit', $t->id), 'peek' => false, 'off' => self::key('restaurant.table.manage')];
        $items[] = self::post(__('restaurant::tables.mark_cleaned'), 'check', route('restaurant.table.cleaned', $t->id),
            $state === 'cleaning' ? self::key('restaurant.order.manage') : __('restaurant::rowmenu.why_state'));
        $items[] = self::post($t->is_active ? __('restaurant::tables.turn_off') : __('restaurant::tables.turn_on'), $t->is_active ? 'pause' : 'play',
            route('restaurant.table.toggle', $t->id), self::key('restaurant.table.manage'), null, $t->is_active ? 'danger' : null);

        return $items;
    }

    /** @return list<array<string, mixed>> one menu card - open (its dishes), edit (its own form), in use on/off, history */
    public static function card(object $c): array
    {
        return [RowMenu::head((string) $c->code, $c->name()), ...self::look(route('restaurant.card.show', $c->id), (string) $c->code), RowMenu::group('work'),
            ...self::cardWork($c)];
    }

    /** @return list<array<string, mixed>> one dish of a card - edit (its own form), sold out / back on, remove, history */
    public static function cardItem(object $i, bool $canManage, bool $canServe): array
    {
        $name = (string) ($i->product?->name() ?? '');
        $items = [RowMenu::head($name, (string) $i->section), ...self::look(null, $name)];
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('restaurant::cards.edit'), 'icon' => 'edit', 'url' => route('restaurant.card.item.edit', $i->id), 'peek' => false,
            'off' => $canManage ? null : __('core.row_menu.why_no_key')];
        $items[] = self::post($i->is_available ? __('restaurant::cards.mark_sold_out') : __('restaurant::cards.mark_back_on'), $i->is_available ? 'pause' : 'play',
            route('restaurant.card.item.availability', $i->id), $canServe ? null : __('core.row_menu.why_no_key'));
        $items[] = ['label' => __('restaurant::cards.remove'), 'icon' => 'trash', 'tone' => 'danger', 'method' => 'delete', 'url' => route('restaurant.card.item.remove', $i->id),
            'confirm' => __('restaurant::cards.remove_confirm'), 'off' => $canManage ? null : __('core.row_menu.why_no_key')];

        return $items;
    }

    /** @return list<array<string, mixed>> the "more" of a card page - edit, in use on/off, all cards, orders, history */
    public static function cardMore(object $c): array
    {
        return [...self::cardWork($c),
            ['label' => __('restaurant::cards.back'), 'icon' => 'list', 'url' => route('restaurant.card.index'), 'peek' => false],
            ['label' => __('restaurant::menu.orders'), 'icon' => 'receipt', 'url' => route('restaurant.order.index'), 'peek' => false],
            ...self::look(null, (string) $c->code)];
    }

    /** @return list<array<string, mixed>> */
    private static function cardWork(object $c): array
    {
        return [
            ['label' => __('restaurant::cards.edit'), 'icon' => 'edit', 'url' => route('restaurant.card.edit', $c->id), 'peek' => false, 'off' => self::key('restaurant.card.manage')],
            self::post($c->is_active ? __('restaurant::cards.turn_off') : __('restaurant::cards.turn_on'), $c->is_active ? 'pause' : 'play',
                route('restaurant.card.toggle', $c->id), self::key('restaurant.card.manage'), null, $c->is_active ? 'danger' : null),
        ];
    }

    /** @return list<array<string, mixed>> এক যন্ত্র — সম্পাদনা, সার্ভিস হলো, ইতিহাস */
    public static function equipment(object $e): array
    {
        $items = [RowMenu::head((string) $e->name, __('restaurant::screen.eq_status.'.$e->status)), ...self::look(null, (string) $e->name)];
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'url' => route('restaurant.equipment.edit', ['equipment' => $e->id]), 'peek' => false,
            'off' => self::key('restaurant.equipment.manage')];
        $items[] = self::post(__('restaurant::screen.eq_serviced'), 'check', route('restaurant.equipment.serviced', ['equipment' => $e->id]),
            $e->status === 'retired' ? __('restaurant::rowmenu.why_state') : self::key('restaurant.equipment.manage'));

        return $items;
    }

    /** @return list<array<string, mixed>> এক অতিথি — সম্পাদনা, গ্রাহকের পাতা, ইতিহাস */
    public static function guest(object $g): array
    {
        $name = (string) ($g->customer?->name() ?? '—');
        $items = [RowMenu::head($name, (string) ($g->customer?->phone ?? '')), ...self::look(null, $name)];
        if ($g->customer && \Illuminate\Support\Facades\Route::has('customer.show')) {
            $items[] = ['label' => __('restaurant::screen.gu_customer'), 'icon' => 'person', 'url' => route('customer.show', $g->customer), 'peek' => false];
        }
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'url' => route('restaurant.guest.edit', ['guest' => $g->id]), 'peek' => false,
            'off' => self::key('restaurant.guest.manage')];

        return $items;
    }

    /** @return list<array<string, mixed>> এক রান্না — দেখা, নিশ্চিত করা (খসড়া হলে), মোছা (খসড়া হলে) */
    public static function production(object $p): array
    {
        $draft = $p->status === \App\Core\Support\DocumentStatus::DRAFT;
        $user = auth()->user();
        $items = [RowMenu::head((string) $p->document_no, __('core.status.'.$p->status)), ...self::look(route('restaurant.production.show', $p), (string) $p->document_no)];
        $items[] = RowMenu::group('work');
        $items[] = self::post(__('inventory::action.confirm_production'), 'check', route('restaurant.production.confirm', $p),
            ! $draft ? __('restaurant::rowmenu.why_state') : ($user?->can('confirm', $p) ? null : __('core.row_menu.why_no_key')), __('restaurant::rowmenu.sure'));
        $items[] = ['label' => __('core.action.delete'), 'icon' => 'trash', 'tone' => 'danger', 'method' => 'delete', 'url' => route('restaurant.production.destroy', $p),
            'confirm' => __('restaurant::rowmenu.sure'), 'off' => ! $draft ? __('restaurant::rowmenu.why_state') : ($user?->can('delete', $p) ? null : __('core.row_menu.why_no_key'))];

        return $items;
    }

    /** @return list<array<string, mixed>> রান্নার পাতার মাথার "⋯" — সব রান্না, রেসিপি, ইতিহাস */
    public static function productionMore(object $p): array
    {
        return [['label' => __('restaurant::menu.cooking'), 'icon' => 'list', 'url' => route('restaurant.production.index'), 'peek' => false],
            ['label' => __('restaurant::menu.recipes'), 'icon' => 'book', 'url' => route('restaurant.recipe.index'), 'peek' => false],
            ...self::look(null, (string) $p->document_no)];
    }

    /** @return list<array<string, mixed>> এক পরিচ্ছন্নতা-চেক — ইতিহাস; লেখা হয়ে গেলে বদল নেই (প্রমাণ) */
    public static function hygiene(object $c): array
    {
        $what = __('restaurant::screen.hy_area_is.'.$c->area).($c->spot ? ' · '.$c->spot : '');

        return [RowMenu::head($what, $c->checked_at->format('d/m H:i')), ...self::look(null, (string) ($c->spot ?: $c->area))];
    }

    /** @return list<array<string, mixed>> এক অনলাইন চ্যানেল — সম্পাদনা, গ্রাহকের পাতা, ইতিহাস */
    public static function channel(object $c): array
    {
        $items = [RowMenu::head((string) $c->name, __('restaurant::screen.on_kind_is.'.$c->kind)), ...self::look(null, (string) $c->name)];
        if ($c->customer && \Illuminate\Support\Facades\Route::has('customer.show')) {
            $items[] = ['label' => __('restaurant::screen.on_customer'), 'icon' => 'person', 'url' => route('customer.show', $c->customer), 'peek' => false];
        }
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('core.row_menu.edit'), 'icon' => 'edit', 'url' => route('restaurant.online.edit', ['channel' => $c->id]), 'peek' => false,
            'off' => self::key('restaurant.online.manage')];

        return $items;
    }

    /** @return list<array<string, mixed>> রান্নায় খরচ হওয়া এক উপকরণ — পণ্যের পাতা */
    public static function productionLine(object $l): array
    {
        $name = (string) ($l->product?->name() ?? '');
        $items = [RowMenu::head($name, '')];
        $items[] = RowMenu::group('look');
        $has = $l->product && \Illuminate\Support\Facades\Route::has('inventory.product.show');
        $items[] = ['label' => __('core.row_menu.view'), 'icon' => 'eye', 'url' => $has ? route('inventory.product.show', $l->product->id) : '#', 'peek' => false,
            'off' => $has ? null : __('restaurant::rowmenu.why_off')];

        return $items;
    }

    /** @return list<array<string, mixed>> রান্নাঘরের বোর্ডের এক পদ — রেসিপি, আর আগে-রান্না (ব্যাচ) হলে নতুন রান্না */
    public static function dish(array $d): array
    {
        $recipe = $d['recipe'];
        $user = auth()->user();
        $items = [RowMenu::head((string) ($recipe->product?->name() ?? '—'), '')];
        $items[] = RowMenu::group('look');
        $items[] = ['label' => __('restaurant::menu.recipes'), 'icon' => 'book', 'url' => route('restaurant.recipe.edit', $recipe), 'peek' => false,
            'off' => $user?->can('update', $recipe) ? null : __('core.row_menu.why_no_key')];
        $items[] = RowMenu::group('work');
        $items[] = ['label' => __('inventory::action.new_production'), 'icon' => 'plus', 'url' => route('restaurant.production.create', ['recipe' => $recipe->id]), 'peek' => false,
            'off' => $recipe->kind !== 'batch' ? __('restaurant::rowmenu.why_off') : ($user?->can('create', \App\Modules\Restaurant\Models\Production::class) ? null : __('core.row_menu.why_no_key'))];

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
