{{-- ⓘ পর্দা ২৪–২৫-এর ট্যাব (সংখ্যাসহ) আর কোম্পানির পাতায় ফেরার পথ — $tabs, $tab, $counts, $route, $label, $link --}}
<a href="{{ route('purchase.company_link.index', ['link' => $link->id]) }}" class="text-sm text-(--color-link) hover:underline">
    ← {{ $link->supplier?->name_bn ?: $link->supplier?->name_en }}
</a>
<nav class="flex flex-wrap gap-1" aria-label="{{ $label }}">
    @foreach ($tabs as $t)
        <a href="{{ route($route, ['link' => $link->id, 'tab' => $t]) }}" @if ($tab === $t) aria-current="page" @endif
           class="rounded-(--radius-field) px-3 py-1.5 text-sm {{ $tab === $t ? 'bg-(--color-surface-card) font-bold shadow-sm' : 'text-(--color-ink-muted) hover:bg-(--color-surface-hover) hover:text-(--color-ink)' }}">
            {{ $names[$t] }} · <span class="tabular-nums">{{ $counts[$t] }}</span>
        </a>
    @endforeach
</nav>
