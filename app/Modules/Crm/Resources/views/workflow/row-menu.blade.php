{{-- ⭐ নিয়মের ছকের সারির ⋮ — সম্পাদনা, চালু/বন্ধ; House-Rules তালিকা, CO ২০ ডিসেম্বর ২০২৬ --}}
@php
    $items = [\App\Core\Support\RowMenu::head((string) $r->name, __($r->is_active ? 'crm::workflow.on' : 'crm::workflow.off'))];
    if ($canManage) {
        $items[] = ['label' => __('crm::page.more.edit'), 'icon' => 'edit', 'url' => route('crm.workflow.edit', $r->id), 'peek' => false, 'opens' => true];
        $items[] = ['label' => __($r->is_active ? 'crm::workflow.turn_off' : 'crm::workflow.turn_on'), 'icon' => 'settings', 'url' => route('crm.workflow.toggle', $r->id), 'method' => 'POST'];
    }
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
