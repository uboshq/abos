{{-- ⭐ ছাঁকনির এক দল — Ryans-এর ধরনে (মালিক, ১৮ ডিসেম্বর ২০২৬: "ফিল্টারটা এরকম হবে"): মাথায় নাম আর +/−, কিছু বাছা থাকলে খোলা;
     প্রতিটা ঘরের পাশে বাক্সে সংখ্যা; সাতটার বেশি হলে বাকিগুলো "আরও দেখুন"-এর ভেতরে।
     ⓘ $key, $title, $name, $type (checkbox|radio), $options = list<array{value, label, n?, class?}>, $selected = list<string>, $open --}}
@php
    $picked = array_map('strval', $selected);
    $on = $type === 'radio' ? (($picked[0] ?? '') !== '' ? 1 : 0) : count($picked);
    $limit = $limit ?? 7;
    $first = array_slice($options, 0, $limit);
    $rest = array_slice($options, $limit);
    $row = 'flex items-center gap-2 rounded px-1.5 py-1 text-sm hover:bg-(--color-surface-hover)';
    $box = 'min-w-8 rounded border border-(--color-border) px-1.5 text-center text-xs tabular-nums text-(--color-ink-muted)';
@endphp
<details @if ($open || $on > 0) open @endif class="group border-b border-(--color-border)" data-catalog-facet="{{ $key }}">
    <summary class="flex cursor-pointer list-none items-center gap-2 px-1 py-2.5 text-sm font-semibold">
        <span>{{ $title }}</span>
        @if ($on > 0)<span class="rounded-full bg-(--color-brand-600) px-1.5 text-[10px] text-white">{{ $on }}</span>@endif
        <span class="ms-auto text-lg leading-none text-(--color-ink-muted) group-open:hidden" aria-hidden="true">+</span>
        <span class="ms-auto hidden text-lg leading-none text-(--color-ink-muted) group-open:inline" aria-hidden="true">−</span>
    </summary>
    <div class="pb-2">
        @foreach ([$first, $rest] as $part => $list)
            @if ($part === 1 && $list !== [])
                <details class="group/more">
                    <summary class="cursor-pointer list-none px-1.5 py-1 text-xs font-semibold uppercase tracking-wide text-(--color-link) group-open/more:hidden">{{ __('inventory::catalog.view_more', ['count' => count($list)]) }}</summary>
            @endif
            @foreach ($list as $o)
                {{-- ⓘ মাথার ধরন (Audio, Watch …) চেনার দাগ — চাপলে তার সব ধরন আসে --}}
                <label class="{{ $row }} {{ $o['class'] ?? '' }}" @isset($o['parent']) data-catalog-parent="{{ $o['parent'] }}" @endisset>
                    <input type="{{ $type }}" form="list-form" name="{{ $name }}" value="{{ $o['value'] }}" data-submit-on-change @checked(in_array((string) $o['value'], $picked, true))>
                    <span class="min-w-0 flex-1">{{ $o['label'] }}</span>
                    @if (isset($o['n']))<span class="{{ $box }}">{{ $o['n'] }}</span>@endif
                </label>
            @endforeach
            @if ($part === 1 && $list !== [])
                </details>
            @endif
        @endforeach
    </div>
</details>
