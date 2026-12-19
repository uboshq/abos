{{-- ⭐ রেকর্ডের নিয়মের সারির ⋮ — চালু/বন্ধ, সরানো; House-Rules তালিকা, CO ২০ ডিসেম্বর ২০২৬ --}}
@php
    $items = [
        \App\Core\Support\RowMenu::head(__('crm::rules.objects.'.$r->object).' · '.__('crm::rules.fields.'.$r->field), $r->is_active ? __('crm::rules.on') : __('crm::rules.off')),
        ['label' => $r->is_active ? __('crm::rules.turn_off') : __('crm::rules.turn_on'), 'icon' => 'settings', 'url' => route('crm.rules.toggle', $r->id), 'method' => 'POST'],
        ['label' => __('crm::rules.remove'), 'icon' => 'close', 'url' => route('crm.rules.destroy', $r->id), 'method' => 'POST', 'tone' => 'danger', 'confirm' => __('crm::rules.remove').'?'],
    ];
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
