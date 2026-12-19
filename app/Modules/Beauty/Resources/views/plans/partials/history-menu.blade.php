{{-- ⭐ ইতিহাসের সারির ⋮ — পরিকল্পনাটা দেখুন · (চাবি থাকলে) সম্পাদনা --}}
@php
    $manage = (bool) auth()->user()?->can($route === 'beauty.package_plan.' ? 'beauty.package.manage' : 'beauty.membership.manage');
    $items = array_values(array_filter([
        ['head' => $record->name_en, 'state' => $t->created_at?->format('d/m/Y H:i')],
        ['label' => __('beauty::plan.act.view'), 'url' => route($route.'show', $record), 'icon' => 'eye'],
        $manage ? ['label' => __('beauty::plan.act.edit'), 'url' => route($route.'edit', $record), 'icon' => 'edit', 'peek' => false] : null,
    ]));
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
