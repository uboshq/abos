{{-- ⭐ হারানো ডিল ফেরানোর নিয়মের সারির ⋮ — চালু/বন্ধ; ABOS-এর তালিকার ছাঁচ (ba3, 20 Dec 2026) --}}
@php
    $items = [
        \App\Core\Support\RowMenu::head($branch.' · '.($r->reason ?? __('crm::winback.any_reason')), $r->is_active ? __('crm::winback.on') : __('crm::winback.off')),
        ['label' => $r->is_active ? __('crm::winback.turn_off') : __('crm::winback.turn_on'), 'icon' => 'settings', 'url' => route('crm.winback.toggle', $r->id), 'method' => 'POST'],
    ];
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
