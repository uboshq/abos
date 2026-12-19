{{-- ⭐ আবার-কেনার নিয়মের সারির ⋮ — চালু/বন্ধ; House-Rules তালিকা, CO ২০ ডিসেম্বর ২০২৬ --}}
@php
    $items = [
        \App\Core\Support\RowMenu::head($r->category ? (string) ($r->category->name_bn ?: $r->category->name_en) : '—', $r->is_active ? __('crm::repurchase.on') : __('crm::repurchase.off')),
        ['label' => $r->is_active ? __('crm::repurchase.turn_off') : __('crm::repurchase.turn_on'), 'icon' => 'settings', 'url' => route('crm.repurchase.toggle', $r->id), 'method' => 'POST'],
    ];
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
