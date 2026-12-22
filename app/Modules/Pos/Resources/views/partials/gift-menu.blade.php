{{--
    ⭐ গিফট কার্ডের সারির ⋮ (CO/মালিক, ২০ ডিসেম্বর ২০২৬) — দেখা, ছাপা, আবার ভরা, আটকানো/চালু, কোড বদল, আর বদলের ইতিহাস।
    ⓘ যে কাজে কারণ বা অঙ্ক লাগে (ভরা, আটকানো, বন্ধ, সরানো) সেগুলো কার্ডের পাতায়, এখানে কেবল সেখানে যাওয়ার পথ।
--}}
@php
    $show = route('pos.gift_cards.show', $card->public_id);
    $state = $card->stateKey();
    $items = [\App\Core\Support\RowMenu::head($card->code, __('pos::gift.state.'.$state)), \App\Core\Support\RowMenu::group('look')];
    $items[] = ['label' => __('core.row_menu.view'), 'icon' => 'eye', 'url' => $show, 'peek' => false];
    if ($card->printable()) $items[] = ['label' => __('pos::gift.page.print'), 'icon' => 'printer', 'url' => route('pos.gift_cards.print', $card->public_id), 'blank' => true, 'peek' => false];
    if (auth()->user()?->can('governance.audit.view') && \Illuminate\Support\Facades\Route::has('governance.audit.index')) {
        $items[] = ['label' => __('core.row_menu.history'), 'icon' => 'clock', 'url' => route('governance.audit.index', ['q' => $card->code]), 'peek' => false];
    }
    $items[] = \App\Core\Support\RowMenu::group('work');
    if ($card->kind === \App\Modules\Pos\Models\GiftCard::GIFT && in_array($state, ['active', 'zero'], true) && auth()->user()?->can('sales.pos')) {
        $items[] = ['label' => __('pos::gift.page.reload'), 'icon' => 'plus', 'url' => $show.'#reload', 'peek' => false];
    }
    if (auth()->user()?->can('pos.settings.manage')) {
        if (in_array($state, ['active', 'zero', 'expired'], true)) {
            $items[] = ['label' => __('pos::gift.page.block'), 'icon' => 'x', 'url' => $show.'#block', 'peek' => false, 'tone' => 'danger'];
        }
        if ($state === 'blocked') {
            $items[] = ['label' => __('pos::gift.page.unblock_btn'), 'icon' => 'star', 'url' => route('pos.gift_cards.unblock', $card->public_id), 'method' => 'POST', 'tone' => 'success'];
        }
        if (in_array($state, ['active', 'zero', 'blocked'], true)) {
            $items[] = ['label' => __('pos::gift.page.pin'), 'icon' => 'settings', 'url' => route('pos.gift_cards.pin', $card->public_id), 'method' => 'POST', 'confirm' => __('pos::gift.page.pin')];
        }
    }
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
