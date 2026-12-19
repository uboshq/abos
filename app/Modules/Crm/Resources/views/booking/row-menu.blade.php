{{-- ⭐ বুকিং লিংকের সারির ⋮ — খোলা পাতা (নতুন ট্যাবে), বন্ধ করা; House-Rules তালিকা, CO ২০ ডিসেম্বর ২০২৬ --}}
@php
    $items = [\App\Core\Support\RowMenu::head((string) $p->title, $p->is_active ? __('crm::page.state.on') : __('crm::booking.closed'))];
    if ($p->is_active) {
        $items[] = ['label' => __('crm::page.row.open_public'), 'icon' => 'eye', 'url' => route('crm.book.public', $p->token), 'blank' => true, 'peek' => false];
        $items[] = ['label' => __('crm::booking.close'), 'icon' => 'close', 'url' => route('crm.booking.close', $p->id), 'method' => 'POST', 'tone' => 'danger', 'confirm' => __('crm::booking.close').'?'];
    }
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
