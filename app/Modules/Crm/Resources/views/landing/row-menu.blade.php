{{-- ⭐ ল্যান্ডিং পাতার সারির ⋮ — খোলা পাতা (নতুন ট্যাবে), বন্ধ করা; House-Rules তালিকা, CO ২০ ডিসেম্বর ২০২৬ --}}
@php
    $items = [\App\Core\Support\RowMenu::head((string) $p->title, $p->is_active ? __('crm::page.state.on') : __('crm::landing.closed'))];
    if ($p->is_active) {
        $items[] = ['label' => __('crm::page.row.open_public'), 'icon' => 'eye', 'url' => route('crm.landing.public', $p->slug), 'blank' => true, 'peek' => false];
    }
    if ($p->is_active && $canManage) {
        $items[] = ['label' => __('crm::landing.close'), 'icon' => 'close', 'url' => route('crm.landing.close', $p->id), 'method' => 'POST', 'tone' => 'danger', 'confirm' => __('crm::landing.close').'?'];
    }
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
