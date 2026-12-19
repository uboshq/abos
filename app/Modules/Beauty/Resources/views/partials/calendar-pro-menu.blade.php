{{-- ⭐ সপ্তাহের ক্যালেন্ডারে কর্মীর সারির "অ্যাকশন ▾" (মালিক ১৯ ডিসেম্বর) — দিনের ক্যালেন্ডার, কর্মীর তথ্য --}}
@php
    $mayEdit = auth()->user()?->can('beauty.professional.view') ?? false;
    $items = [
        \App\Core\Support\RowMenu::head((string) $r['name'], ''),
        ['label' => __('beauty::calendar.pro_day'), 'icon' => 'calendar', 'url' => route('beauty.calendar', ['date' => $first->toDateString()]), 'peek' => false],
        ['label' => __('beauty::calendar.pro_edit'), 'icon' => 'person', 'url' => route('beauty.professional.edit', $r['public_id']), 'peek' => false,
            'off' => $mayEdit ? null : __('core.row_menu.why_no_key')],
    ];
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
