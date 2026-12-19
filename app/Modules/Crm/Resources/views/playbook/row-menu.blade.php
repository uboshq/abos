{{-- ⭐ প্লেবুকের সারির ⋮ — অবসরে পাঠানো; House-Rules তালিকা, CO ২০ ডিসেম্বর ২০২৬ --}}
@php
    $items = [\App\Core\Support\RowMenu::head((string) $b->name, $b->is_active ? __('crm::playbook.on') : __('crm::playbook.off'))];
    $items[] = ['label' => __('crm::playbook.new'), 'icon' => 'plus', 'url' => route('crm.playbook.create'), 'peek' => false];
    if ($b->is_active) {
        $items[] = ['label' => __('crm::playbook.close'), 'icon' => 'close', 'url' => route('crm.playbook.close', $b->id), 'method' => 'POST', 'tone' => 'danger', 'confirm' => __('crm::playbook.close').'?'];
    }
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
