{{-- ⭐ মাসের কাগজের বিলের ⋮ — বিলটা খোলে (বিক্রির চাবি থাকলে) --}}
@php
    $items = array_values(array_filter([
        ['head' => $r['no'], 'state' => $r['member']],
        auth()->user()?->can('sales.invoice.view') && \Illuminate\Support\Facades\Route::has('sales.invoice.show')
            ? ['label' => __('beauty::list.crm.view'), 'url' => route('sales.invoice.show', $r['invoice_id']), 'icon' => 'eye'] : null,
    ]));
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
