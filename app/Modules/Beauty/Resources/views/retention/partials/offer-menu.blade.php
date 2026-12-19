{{-- ⭐ অফারের ⋮ — গ্রাহকের পাতা (অফার পাঠানো হয়ে গেছে; বদলানো যায় না) --}}
@php
    $items = array_values(array_filter([
        ['head' => $r['customer'], 'state' => __('beauty::retention.offer.occasions.'.$r['occasion'])],
        $r['customer_key'] !== null ? ['label' => __('beauty::list.crm.profile'), 'url' => route('beauty.customer.show', $r['customer_key']), 'icon' => 'eye'] : null,
    ]));
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
