{{-- ⭐ ভাগের সদস্যের সারির ⋮ — গ্রাহক খোলা, ভাগ থেকে সরানো; House-Rules তালিকা, CO ২০ ডিসেম্বর ২০২৬ --}}
@php
    $items = [
        \App\Core\Support\RowMenu::head((string) $member->drillLabel(), ''),
        ['label' => __('crm::page.more.open_customer'), 'icon' => 'eye', 'url' => route('customer.show', $member->id), 'peek' => false],
        ['label' => __('crm::segment.remove'), 'icon' => 'close', 'url' => route('crm.segment.remove', [$segment->id, $member->id]), 'method' => 'POST', 'tone' => 'danger', 'confirm' => __('crm::segment.remove').'?'],
    ];
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
