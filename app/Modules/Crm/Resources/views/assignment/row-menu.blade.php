{{-- ⭐ বণ্টন-নিয়মের সারির ⋮ — খোলা (নিয়ম আর সদস্য), চালু/বন্ধ; ABOS-এর তালিকার ছাঁচ (ba3, 20 Dec 2026) --}}
@php
    $items = [
        \App\Core\Support\RowMenu::head((string) $r->name, $r->is_active ? __('crm::assignment.on') : __('crm::assignment.off')),
        ['label' => __('crm::page.more.edit'), 'icon' => 'edit', 'url' => route('crm.assignment.edit', $r->public_id)],
        ['label' => $r->is_active ? __('crm::assignment.turn_off') : __('crm::assignment.turn_on'), 'icon' => 'settings', 'url' => route('crm.assignment.toggle', $r->public_id), 'method' => 'POST'],
    ];
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
