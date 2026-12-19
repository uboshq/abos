{{-- ⭐ রেজিস্ট্রেশনের সারির ⋮ — অনুমোদন (নোট ছাড়া), পার্টনারের তালিকা; ফেরতের নোট লাগে, তাই সেটা সারির ঘরে; House-Rules তালিকা, CO ২০ ডিসেম্বর ২০২৬ --}}
@php
    $items = [\App\Core\Support\RowMenu::head((string) $r->prospect, __('crm::partners.status.'.$r->status))];
    if ($r->status === \App\Modules\Crm\Models\DealRegistration::PENDING) {
        $items[] = ['label' => __('crm::partners.approve'), 'icon' => 'star', 'url' => route('crm.partners.approve', $r->id), 'method' => 'POST', 'tone' => 'success'];
    }
    $items[] = ['label' => __('crm::partners.title'), 'icon' => 'people', 'url' => route('crm.partners.index'), 'peek' => false];
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
