{{-- ⭐ হারানো গ্রাহকের ⋮ — গ্রাহকের পাতা · এই একজনকে ফেরানোর অফার (সম্মতি না থাকলে ইঞ্জিন পাঠায় না) --}}
@php
    $items = array_values(array_filter([
        ['head' => $c->name(), 'state' => $c->phone],
        ['label' => __('beauty::list.crm.profile'), 'url' => route('beauty.customer.show', $c), 'icon' => 'eye'],
        $canOffer ? ['label' => __('beauty::list.crm.send_offer'), 'url' => route('beauty.offer.winback'), 'method' => 'post', 'icon' => 'send', 'tone' => 'success',
            'fields' => ['band' => (string) $band, 'pick[]' => (string) $c->public_id]] : null,
    ]));
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
