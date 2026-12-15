{{-- ⭐ ⋮ অ্যাকশন — দেখা, সম্পাদনা, মডিউল, অবস্থা বদল (মালিক, ১৫ ডিসেম্বর ২০২৬: "3টা ডট দিয়ে অ্যাকশন বাটন … এডিট, আপডেট, ডিলিট").
     ⛔ মোছা নয়, "বন্ধ" — কোম্পানির খাতায় হিসাব থাকে, মুছলে ফেরে না; বন্ধ/স্থগিত কারণসহ বিস্তারিত পাতায় --}}
<x-ui.row-actions :items="array_values(array_filter([
    ['label' => __('platform.act_open'), 'url' => route('platform.company.show', $c), 'icon' => 'eye', 'peek' => false],
    ['label' => __('platform.act_edit'), 'url' => route('platform.company.show', $c).'#limits', 'icon' => 'edit', 'peek' => false],
    ['label' => __('platform.act_modules'), 'url' => route('platform.company.modules', $c), 'icon' => 'grid', 'peek' => false],
    ['line' => true],
    $c->platform_status === 'suspended'
        ? ['label' => __('platform.act_resume'), 'url' => route('platform.company.show', $c).'#lifecycle', 'icon' => 'refresh', 'tone' => 'success', 'peek' => false]
        : ['label' => __('platform.act_suspend'), 'url' => route('platform.company.show', $c).'#lifecycle', 'icon' => 'pause', 'peek' => false],
    $c->platform_status === 'closed' ? null
        : ['label' => __('platform.act_close'), 'url' => route('platform.company.show', $c).'#lifecycle', 'icon' => 'trash', 'tone' => 'danger', 'peek' => false],
]))" />
