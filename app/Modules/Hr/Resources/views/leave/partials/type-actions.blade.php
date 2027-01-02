{{-- ছুটির ধরনের সারির মেনু — শুধরানো, বন্ধ বা চালু (২ জানুয়ারি ২০২৭) --}}
@php
    $items = $canManage ? [
        ['label' => __('core.action.edit'), 'icon' => 'edit', 'url' => route('hr.leave_type.index', ['edit' => $row->id])],
        ['label' => __($row->is_active ? 'core.type_state.close' : 'core.type_state.open'), 'url' => route('hr.leave_type.state', $row->id), 'method' => 'post', 'tone' => $row->is_active ? 'danger' : 'success'],
    ] : [];
@endphp
<x-ui.row-actions :label="__('core.table.action_menu')" :items="\App\Core\Support\RowMenu::dress($items, \App\Core\Support\RowMenu::title($row), \App\Core\Support\RowMenu::activeState($row), null, $row->code, 'hr')" />
