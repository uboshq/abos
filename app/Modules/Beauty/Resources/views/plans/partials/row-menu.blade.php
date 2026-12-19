{{--
    ⭐ প্যাকেজ/সদস্যপদের "অ্যাকশন ▾" (মালিক, ১৯ ডিসেম্বর ২০২৬: প্রতিটা তালিকায় ডানে অ্যাকশন আর ⋮ মেনু) —
    দেখুন · সম্পাদনা · কপি · চালু/বন্ধ · ইতিহাস। ⓘ $kind = package | membership; বানানোর চাবি না থাকলে কেবল দেখা আর ইতিহাস।
--}}
@php
    $route = $kind === 'package' ? 'beauty.package_plan.' : 'beauty.membership_plan.';
    $manage = (bool) auth()->user()?->can($kind === 'package' ? 'beauty.package.manage' : 'beauty.membership.manage');
    $items = array_values(array_filter([
        ['head' => $plan->name_en, 'state' => $plan->is_active ? __('beauty::plan.active') : __('beauty::plan.inactive')],
        ['label' => __('beauty::plan.act.view'), 'url' => route($route.'show', $plan), 'icon' => 'eye'],
        $manage ? ['label' => __('beauty::plan.act.edit'), 'url' => route($route.'edit', $plan), 'icon' => 'edit', 'peek' => false] : null,
        $manage ? ['label' => __('beauty::plan.act.copy'), 'url' => route($route.'copy', $plan), 'method' => 'post', 'icon' => 'paper'] : null,
        $manage ? ($plan->is_active
            ? ['label' => __('beauty::plan.act.turn_off'), 'url' => route($route.'toggle', $plan), 'method' => 'post', 'icon' => 'pause', 'tone' => 'danger', 'confirm' => __('beauty::plan.act.confirm_off')]
            : ['label' => __('beauty::plan.act.turn_on'), 'url' => route($route.'toggle', $plan), 'method' => 'post', 'icon' => 'play', 'tone' => 'success']) : null,
        ['line' => true],
        ['label' => __('beauty::plan.act.history'), 'url' => route($route.'history', $plan), 'icon' => 'clock'],
    ]));
@endphp
<x-ui.row-actions :items="$items" :label="__('core.table.action_menu')" />
