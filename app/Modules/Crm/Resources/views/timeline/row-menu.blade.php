{{-- ⭐ টাইমলাইনের সারির ⋮ — CRM-এর নিজের কাগজ (অভিযোগ, সুযোগ) খোলা যায়; বাকিগুলোর জন্য গ্রাহকের পাতা (ba3, 20 Dec 2026) --}}
@php
    $items = [\App\Core\Support\RowMenu::head(__('crm::timeline.kind.' . $e->kind), $e->documentNo ?? $e->at->format('d M Y'))];
    if ($e->kind === 'ticket') {
        $items[] = ['label' => __('crm::timeline.open_ticket'), 'icon' => 'inbox', 'url' => route('crm.ticket.show', $e->sourceId)];
    } elseif ($e->kind === 'deal' && \Illuminate\Support\Facades\Route::has('sales.opportunity.show')) {
        $items[] = ['label' => __('crm::timeline.open_deal'), 'icon' => 'eye', 'url' => route('sales.opportunity.show', $e->sourceId)];
    }
    $items[] = ['label' => __('crm::page.more.open_customer'), 'icon' => 'person', 'url' => route('customer.show', $customer)];
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
