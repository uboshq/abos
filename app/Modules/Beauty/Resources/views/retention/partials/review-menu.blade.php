{{-- ⭐ মতামতের ⋮ — গ্রাহকের পাতা (মতামত বদলানো যায় না — গ্রাহকের নিজের কথা) --}}
@php
    $items = array_values(array_filter([
        ['head' => $guest?->name() ?? '—', 'state' => str_repeat('★', (int) $r->rating)],
        $guest !== null ? ['label' => __('beauty::list.crm.profile'), 'url' => route('beauty.customer.show', $guest), 'icon' => 'eye'] : null,
    ]));
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
