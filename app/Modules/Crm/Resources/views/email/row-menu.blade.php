{{-- ⭐ পাঠানো ইমেইলের সারির ⋮ — যাকে গেছে তার পাতা (গ্রাহক, লিড বা সুযোগ); House-Rules তালিকা, CO ২০ ডিসেম্বর ২০২৬ --}}
@php
    $to = match (true) {
        $email->customer_id !== null => route('customer.show', $email->customer_id),
        $email->opportunity_id !== null => route('sales.opportunity.show', $email->opportunity_id),
        $email->lead_id !== null => route('sales.lead.show', $email->lead_id),
        default => null,
    };
    $items = [\App\Core\Support\RowMenu::head((string) $email->subject, '')];
    if ($to !== null) {
        $items[] = ['label' => __('crm::page.row.open_to'), 'icon' => 'eye', 'url' => $to, 'peek' => false];
    }
    $items[] = ['label' => __('crm::email.templates'), 'icon' => 'mail', 'url' => route('crm.email.templates'), 'peek' => false];
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
