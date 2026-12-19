{{-- ⭐ শেয়ারিং নিয়মের সারির ⋮ — চালু/বন্ধ; ABOS-এর তালিকার ছাঁচ (ba3, 20 Dec 2026) --}}
@php
    $items = [
        \App\Core\Support\RowMenu::head(($r->fromTeam?->name ?? '—').' → '.($r->toTeam?->name ?? '—'), $r->is_active ? __('crm::sharing.on') : __('crm::sharing.off')),
        ['label' => $r->is_active ? __('crm::sharing.turn_off') : __('crm::sharing.turn_on'), 'icon' => 'settings', 'url' => route('crm.sharing.toggle', $r->id), 'method' => 'POST'],
    ];
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
