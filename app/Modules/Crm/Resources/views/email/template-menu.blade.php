{{-- ⭐ মেইলের লেখার সারির ⋮ — বন্ধ করা (manage চাবিতে); House-Rules তালিকা, CO ২০ ডিসেম্বর ২০২৬ --}}
@php
    $items = [\App\Core\Support\RowMenu::head((string) $t->name, $t->owner_user_id === null ? __('crm::email.shared') : __('crm::email.mine'))];
    $items[] = ['label' => __('crm::email.title'), 'icon' => 'mail', 'url' => route('crm.email.index'), 'peek' => false];
    if ($mayShare) {
        $items[] = ['label' => __('crm::email.close_template'), 'icon' => 'close', 'url' => route('crm.email.templates.close', $t->id), 'method' => 'POST', 'tone' => 'danger', 'confirm' => __('crm::email.close_template').'?'];
    }
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
