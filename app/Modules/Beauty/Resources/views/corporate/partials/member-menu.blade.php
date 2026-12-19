{{-- ⭐ কর্মীর ⋮ — গ্রাহকের পাতা · বাদ দিন (চালু থাকলে) --}}
@php
    $items = array_values(array_filter([
        ['head' => $m['name'], 'state' => $m['active'] ? __('beauty::corporate.active') : __('beauty::corporate.closed')],
        $m['key'] !== null ? ['label' => __('beauty::list.crm.profile'), 'url' => route('beauty.customer.show', $m['key']), 'icon' => 'eye'] : null,
        $m['active'] ? ['line' => true] : null,
        $m['active'] ? ['label' => __('beauty::list.crm.remove'), 'url' => route('beauty.corporate.member.remove', [$account->public_id, $m['public_id']]), 'method' => 'post',
            'icon' => 'trash', 'tone' => 'danger', 'confirm' => __('beauty::list.crm.confirm_remove')] : null,
    ]));
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
