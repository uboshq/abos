{{-- ⭐ দোকান যাচাইয়ের সারির ⋮ — দেখা, লিড খোলা, একই দোকানে আবার যাচাই --}}
@php
    $items = [
        \App\Core\Support\RowMenu::head((string) $r->document_no, (string) $r->shop_name),
        ['label' => __('core.row_menu.view'), 'icon' => 'eye', 'url' => route('crm.shop_visit.show', $r->public_id)],
    ];
    if ($r->lead_id && \Illuminate\Support\Facades\Route::has('sales.lead.show') && auth()->user()?->can('sales.lead.view')) {
        $items[] = ['label' => __('crm::shop_visit.open_lead'), 'icon' => 'person', 'url' => route('sales.lead.show', $r->lead_id)];
    }
    if (auth()->user()?->can('crm.visit.create')) {
        $items[] = ['label' => __('crm::shop_visit.again'), 'icon' => 'plus', 'url' => route('crm.shop_visit.create', ['phone' => $r->phone, 'shop' => $r->shop_name])];
    }
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
