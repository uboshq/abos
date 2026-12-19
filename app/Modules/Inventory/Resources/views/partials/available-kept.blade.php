{{-- ⭐ বিক্রয়যোগ্য, আর কারও জন্য ধরা থাকলে নিচে ছোট করে "ধরা ২" (মালিক, MRG, ২০ ডিসেম্বর ২০২৬) — ধরা মাল বিক্রয়যোগ্যের বাইরে --}}
@include('ui.amount-link', ['value' => $value, 'dashOnZero' => true, 'quantity' => true, 'href' => $href])
@if (bccomp($kept, '0', 4) > 0)
    <span class="block text-2xs text-(--color-ink-muted)" data-kept>{{ __('inventory::stock_price.kept_n', ['n' => rtrim(rtrim($kept, '0'), '.')]) }}</span>
@endif
