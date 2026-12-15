{{-- ⓘ ⋮ মেনু — প্রতিটা কাজ [লেখা, ঠিকানা, চিহ্ন, (method), (tone)]; ঠিকানা "#…" হলে একই পাতার প্যানেল, নইলে POST (১৬ ডিসেম্বর ২০২৬) --}}
<x-ui.row-actions :items="array_values(array_map(fn ($i) => array_filter([
    'label' => $i[0], 'url' => $i[1], 'icon' => $i[2] ?? null, 'peek' => false,
    'method' => str_starts_with((string) $i[1], '#') ? null : ($i[3] ?? 'post'),
    'tone' => $i[4] ?? null,
], fn ($v) => $v !== null), array_filter($items)))" />
