{{-- ⭐ কর্পোরেট খাতার ⋮ — দেখুন · মাসের হিসাবের কাগজ · চালু/বন্ধ (সীমা যেমন আছে তেমনই রেখে) --}}
@php
    $url = route('beauty.corporate.show', $r['public_id']);
    $limit = $r['limit'] !== null ? bcadd((string) $r['limit'], '0', 2) : '';
    $items = [
        ['head' => $r['company'], 'state' => $r['active'] ? __('beauty::corporate.active') : __('beauty::corporate.closed')],
        ['label' => __('beauty::list.crm.view'), 'url' => $url, 'icon' => 'eye'],
        ['label' => __('beauty::list.crm.statement'), 'url' => $url.'#statement', 'icon' => 'receipt', 'peek' => false],
        ['line' => true],
        $r['active']
            ? ['label' => __('beauty::list.crm.turn_off'), 'url' => route('beauty.corporate.update', $r['public_id']), 'method' => 'post', 'icon' => 'pause', 'tone' => 'danger',
                'confirm' => __('beauty::list.crm.confirm_off'), 'fields' => ['member_monthly_limit' => $limit, 'is_active' => '0']]
            : ['label' => __('beauty::list.crm.turn_on'), 'url' => route('beauty.corporate.update', $r['public_id']), 'method' => 'post', 'icon' => 'play', 'tone' => 'success',
                'fields' => ['member_monthly_limit' => $limit, 'is_active' => '1']],
    ];
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
