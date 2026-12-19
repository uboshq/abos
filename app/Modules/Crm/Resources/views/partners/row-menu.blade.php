{{-- ⭐ পার্টনারের সারির ⋮ — নতুন ঢোকার লিংক, চালু/বন্ধ, তার রেজিস্ট্রেশন; House-Rules তালিকা, CO ২০ ডিসেম্বর ২০২৬ --}}
@php
    $items = [
        \App\Core\Support\RowMenu::head((string) $p->name, $p->is_active ? __('crm::partners.on') : __('crm::partners.off')),
        ['label' => __('crm::partners.registrations'), 'icon' => 'list', 'url' => route('crm.partners.registrations', ['status' => 'pending']), 'peek' => false],
        ['label' => __('crm::partners.new_door'), 'icon' => 'messaging', 'url' => route('crm.partners.door', $p->id), 'method' => 'POST'],
        ['label' => $p->is_active ? __('crm::partners.turn_off') : __('crm::partners.turn_on'), 'icon' => 'settings', 'url' => route('crm.partners.toggle', $p->id), 'method' => 'POST',
         'tone' => $p->is_active ? 'danger' : null],
    ];
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
