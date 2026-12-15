{{-- ⭐ প্ল্যানের ⋮ — সম্পাদনা (দাম, সীমা, চালু/লুকানো), মডিউল (মালিক, ১৬ ডিসেম্বর ২০২৬) --}}
<x-ui.row-actions :items="array_values(array_filter([
    $canEdit ? ['label' => __('platform.act_edit'), 'url' => '#edit-plan-'.$p->id, 'icon' => 'edit', 'peek' => false] : null,
    ['label' => __('platform.act_modules'), 'url' => '#modules-'.$p->id, 'icon' => 'grid', 'peek' => false],
]))" />
