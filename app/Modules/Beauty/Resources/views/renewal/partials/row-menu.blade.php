{{-- ⭐ নবায়নের ⋮ — গ্রাহকের পাতা · নবায়নের লিংক পাঠান (বাকি/grace-এ, আগে না পাঠালে) --}}
@php
    $items = array_values(array_filter([
        ['head' => $r['customer'], 'state' => $r['plan']],
        $r['customer_key'] !== null ? ['label' => __('beauty::list.crm.profile'), 'url' => route('beauty.customer.show', $r['customer_key']), 'icon' => 'eye'] : null,
        $mayAsk && $r['asked_at'] === null
            ? ['label' => __('beauty::list.crm.send_link'), 'url' => route('beauty.renewal.ask', $r['public_id']), 'method' => 'post', 'icon' => 'send', 'tone' => 'success'] : null,
    ]));
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
