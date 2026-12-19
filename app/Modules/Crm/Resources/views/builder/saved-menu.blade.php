{{-- ⭐ রাখা রিপোর্টের সারির ⋮ — খোলা, ভুলে যাওয়া (নিজেরটা); House-Rules তালিকা, CO ২০ ডিসেম্বর ২০২৬ --}}
@php
    $items = [
        \App\Core\Support\RowMenu::head((string) $report->name, $report->is_shared ? __('crm::builder.shared') : __('crm::builder.mine')),
        ['label' => __('crm::builder.saved_title'), 'icon' => 'reports', 'url' => route('crm.builder.open', $report->id), 'peek' => false, 'opens' => true],
    ];
    if ((int) $report->owner_user_id === (int) auth()->id()) {
        $items[] = ['label' => __('crm::builder.forget'), 'icon' => 'close', 'url' => route('crm.builder.forget', $report->id), 'method' => 'POST', 'tone' => 'danger', 'confirm' => __('crm::builder.forget').'?'];
    }
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
